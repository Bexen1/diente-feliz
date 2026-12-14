<?php

namespace App\Services;

use App\Models\Cita;
use App\Models\Paciente;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SeguimientoPacienteService
{
    public function pendientes(Usuario $usuario): Builder
    {
        return Paciente::query()->where('activo', true)
            ->whereHas('presupuestos', fn ($q) => $q->whereIn('estado', PlanTratamientoService::ESTADOS_CON_PLAN)
                ->whereHas('detalles', fn ($detalles) => $detalles->whereColumn('cantidad_realizada', '<', 'cantidad')))
            ->whereDoesntHave('citas', fn ($q) => $q->whereIn('estado', Cita::ESTADOS_VIGENTES)->where('hora_inicio', '>=', now()))
            ->when(! $usuario->esAdministrador() && $usuario->sucursal_clinica_id, fn ($q, $sucursal) => $q
                ->whereHas('citas.box', fn ($box) => $box->where('sucursal_id', $sucursal)))
            ->with(['seguimiento.responsable', 'seguimiento.contacto']);
    }

    public function actualizar(Paciente $paciente, Usuario $usuario, string $accion): void
    {
        DB::transaction(function () use ($paciente, $usuario, $accion) {
            $paciente = Paciente::lockForUpdate()->findOrFail($paciente->id);
            abort_unless($this->pendientes($usuario)->whereKey($paciente->id)->exists(), 404);
            $seguimiento = $paciente->seguimiento()->firstOrNew();
            $datos = $seguimiento->getRawOriginal();
            $responsable = $seguimiento->responsable()->first();
            $ocupado = $responsable?->activo && $responsable->id !== $usuario->id;

            if ($accion === 'tomar' && $seguimiento->responsable_id === $usuario->id && ! $seguimiento->contactado_en) {
                return;
            }
            if ($accion === 'contactar' && $seguimiento->contactado_por === $usuario->id) {
                return;
            }

            $valida = match ($accion) {
                'tomar' => ! $ocupado && ! $seguimiento->contactado_en,
                'contactar' => ! $ocupado && ! $seguimiento->contactado_en,
                'liberar' => $seguimiento->exists && ! $seguimiento->contactado_en && ($usuario->esAdministrador() || ! $ocupado),
                'reabrir' => $seguimiento->contactado_en && ($usuario->esAdministrador() || $seguimiento->contactado_por === $usuario->id),
            };
            if (! $valida) {
                throw ValidationException::withMessages(['seguimiento' => 'El seguimiento cambió. Revisa su estado antes de continuar.']);
            }

            $seguimiento->fill(match ($accion) {
                'tomar' => ['responsable_id' => $usuario->id],
                'contactar' => ['responsable_id' => $usuario->id, 'contactado_por' => $usuario->id, 'contactado_en' => now()],
                'liberar', 'reabrir' => ['responsable_id' => null, 'contactado_por' => null, 'contactado_en' => null],
            });
            $paciente->seguimiento()->save($seguimiento);
            AuditoriaService::registrar($accion.'_seguimiento', $seguimiento->getTable(), $seguimiento->id,
                array_intersect_key($datos, $seguimiento->getChanges()),
                $seguimiento->only(['paciente_id', 'responsable_id', 'contactado_por', 'contactado_en']));
        });
    }
}
