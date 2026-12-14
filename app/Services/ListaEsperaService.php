<?php

namespace App\Services;

use App\Models\Cita;
use App\Models\CupoLiberado;
use App\Models\SolicitudListaEspera;
use App\Models\Usuario;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ListaEsperaService
{
    public function __construct(private CitaService $agenda) {}

    public function cuposDisponibles(Usuario $usuario, Carbon $desde, Carbon $hasta, array $filtros): Collection
    {
        return CupoLiberado::visiblesPara($usuario)->with(['doctor.usuario', 'box.sucursal'])
            ->whereBetween('inicio', [$desde, $hasta])->where('inicio', '>', now())
            ->when($filtros['doctor_id'], fn ($q, $id) => $q->where('doctor_id', $id))
            ->when($filtros['box_id'], fn ($q, $id) => $q->where('box_id', $id))
            ->when($filtros['sucursal_id'], fn ($q, $id) => $q->whereHas('box', fn ($box) => $box->where('sucursal_id', $id)))
            ->orderBy('inicio')->orderBy('id')->get()
            ->filter(fn (CupoLiberado $cupo) => $this->problemaDeDisponibilidad($cupo) === null);
    }

    public function problemaDeDisponibilidad(CupoLiberado $cupo): ?string
    {
        try {
            $this->agenda->verificarCupo($cupo);
        } catch (ValidationException $e) {
            return $e->getMessage();
        }

        return null;
    }

    public function coincidencias(CupoLiberado $cupo, Usuario $usuario): Builder
    {
        $finPropuesto = 'COALESCE(
            CAST(? AS timestamp) + (SELECT hora_fin - hora_inicio FROM citas AS cita_original
                WHERE cita_original.id = lista_espera.cita_a_adelantar_id),
            CAST(? AS timestamp))';
        $horasCupo = [$cupo->inicio, $cupo->fin];

        return SolicitudListaEspera::visiblesPara($usuario)->where('estado', 'pendiente')
            ->where(fn ($q) => $q->whereNull('sucursal_id')->orWhere('sucursal_id', $cupo->box->sucursal_id))
            ->where(fn ($q) => $q->whereNull('doctor_id')->orWhere('doctor_id', $cupo->doctor_id))
            ->where(fn ($q) => $q->whereJsonLength('dias', 0)->orWhereJsonContains('dias', $cupo->inicio->dayOfWeekIso))
            ->where(fn ($q) => $q->whereNull('desde')->orWhere('desde', '<=', $cupo->inicio->format('H:i:s')))
            ->where(fn ($q) => $q->whereNull('hasta')->orWhereRaw("hasta >= ($finPropuesto)::time", $horasCupo))
            ->where(fn ($q) => $q->whereNull('fecha_preferida')->orWhere('fecha_preferida', $cupo->inicio->toDateString()))
            ->where(fn ($q) => $q->whereNull('cita_a_adelantar_id')->orWhereHas('citaAAdelantar', fn ($cita) => $cita
                ->adelantablesPara($usuario)->whereColumn('citas.paciente_id', 'lista_espera.paciente_id')
                ->whereDate('hora_inicio', '>', $cupo->inicio->toDateString())
                ->whereRaw("hora_fin - hora_inicio <= (? * interval '1 minute')", [(int) $cupo->inicio->diffInMinutes($cupo->fin)])))
            ->whereHas('paciente', fn ($q) => $q->where('activo', true))
            ->whereDoesntHave('paciente.citas', fn ($q) => $q->whereNotIn('estado', Cita::ESTADOS_LIBERAN_HORARIO)
                ->where('hora_fin', '>', $cupo->inicio)
                ->whereRaw("hora_inicio < $finPropuesto", $horasCupo))
            ->with(['paciente', 'citaAAdelantar'])->orderBy('created_at')->orderBy('id');
    }

    public function gestionar(CupoLiberado $cupo, Usuario $usuario, string $accion, int $solicitudId): ?Cita
    {
        return DB::transaction(function () use ($cupo, $usuario, $accion, $solicitudId) {
            $cupo = CupoLiberado::visiblesPara($usuario)->lockForUpdate()->findOrFail($cupo->id);
            $antes = $cupo->only(['solicitud_ofrecida_id', 'ofrecida_por_id', 'ofrecida_en']);

            if ($accion === 'liberar') {
                if ($cupo->solicitud_ofrecida_id !== null) {
                    if ($cupo->solicitud_ofrecida_id !== $solicitudId) {
                        throw ValidationException::withMessages(['lista_espera' => 'La oferta cambió. Revisa a quién está ofrecido el cupo.']);
                    }

                    $cupo->update(['solicitud_ofrecida_id' => null, 'ofrecida_por_id' => null, 'ofrecida_en' => null]);
                    AuditoriaService::registrar('liberar_oferta', $cupo->getTable(), $cupo->id, $antes);
                }

                return null;
            }

            $solicitud = SolicitudListaEspera::visiblesPara($usuario)->lockForUpdate()->findOrFail($solicitudId);
            if ($accion === 'reservar' && $solicitud->estado === 'reservada') {
                $reserva = $solicitud->cita ?? $solicitud->citaAAdelantar;
                if ($reserva && in_array($reserva->estado, Cita::ESTADOS_VIGENTES, true)
                    && $reserva->doctor_id === $cupo->doctor_id && $reserva->box_id === $cupo->box_id
                    && $reserva->hora_inicio->eq($cupo->inicio) && $reserva->hora_fin->lte($cupo->fin)) {
                    return $reserva;
                }
            }

            $original = null;
            if ($accion === 'reservar' && $solicitud->cita_a_adelantar_id !== null) {
                $original = Cita::adelantablesPara($usuario)->where('paciente_id', $solicitud->paciente_id)
                    ->lockForUpdate()->find($solicitud->cita_a_adelantar_id);
                if (! $original) {
                    throw ValidationException::withMessages(['lista_espera' => 'La cita original ya no está vigente o disponible para adelantar.']);
                }
            }

            $this->agenda->verificarCupo($cupo);
            if (! $this->coincidencias($cupo, $usuario)->whereKey($solicitud->id)->exists()) {
                throw ValidationException::withMessages(['lista_espera' => 'La solicitud ya no está pendiente o dejó de ser compatible con este horario.']);
            }

            $ofrecida = $cupo->solicitudOfrecida;
            if ($ofrecida?->estado === 'pendiente' && $ofrecida->id !== $solicitud->id) {
                throw ValidationException::withMessages(['lista_espera' => 'El cupo está ofrecido a otro paciente. Libera esa oferta para continuar.']);
            }

            if ($accion === 'ofrecer') {
                if ($cupo->solicitud_ofrecida_id !== $solicitud->id) {
                    $cupo->update(['solicitud_ofrecida_id' => $solicitud->id, 'ofrecida_por_id' => $usuario->id, 'ofrecida_en' => now()]);
                    AuditoriaService::registrar('ofrecer_cupo', $cupo->getTable(), $cupo->id, $antes, $cupo->getChanges());
                }

                return null;
            }

            $datos = [
                'paciente_id' => $solicitud->paciente_id,
                'doctor_id' => $cupo->doctor_id,
                'box_id' => $cupo->box_id,
                'fecha' => $cupo->inicio->toDateString(),
                'hora' => $cupo->inicio->format('H:i:s'),
                'duracion' => $original?->duracion ?? (int) $cupo->inicio->diffInMinutes($cupo->fin),
            ];
            $cita = $original ? $this->agenda->reagendar($original, $datos) : $this->agenda->agendar($datos);
            $solicitud->update(['estado' => 'reservada', 'cita_id' => $original ? null : $cita->id]);
            $cupo->update(['solicitud_ofrecida_id' => null, 'ofrecida_por_id' => null, 'ofrecida_en' => null]);
            AuditoriaService::registrar('reservar_cupo', $cupo->getTable(), $cupo->id, $antes, ['solicitud_id' => $solicitud->id, 'cita_id' => $cita->id]);

            return $cita;
        }, 3);
    }
}
