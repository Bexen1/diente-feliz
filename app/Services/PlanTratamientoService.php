<?php

namespace App\Services;

use App\Models\DetallePresupuesto;
use App\Models\Evolucion;
use App\Models\Paciente;
use App\Models\Presupuesto;
use App\Models\Usuario;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PlanTratamientoService
{
    public const ESTADOS_CON_PLAN = ['aceptado', 'pagado'];

    public function planDelPaciente(Paciente $paciente): Collection
    {
        return $paciente->presupuestos()
            ->with(['doctor.usuario', 'detalles.tratamiento'])
            ->whereIn('estado', self::ESTADOS_CON_PLAN)
            ->orderBy('created_at')
            ->get()
            ->map(function ($presupuesto) {
                $total = $presupuesto->detalles->sum('cantidad');
                $hechos = $presupuesto->detalles->sum('cantidad_realizada');

                return [
                    'presupuesto' => $presupuesto,
                    'total' => $total,
                    'realizados' => $hechos,
                    'avance' => $total > 0 ? (int) round($hechos / $total * 100) : 0,
                ];
            });
    }

    public function registrarRealizado(DetallePresupuesto $detalle, Usuario $usuario, ?Evolucion $atencion = null): Evolucion
    {
        return DB::transaction(function () use ($detalle, $usuario, $atencion) {
            $campo = $atencion ? 'detalle_presupuesto_id' : 'detalle';
            $presupuesto = Presupuesto::lockForUpdate()->findOrFail($detalle->presupuesto_id);
            $detalle = $presupuesto->detalles()->with('tratamiento')->lockForUpdate()->find($detalle->id);
            if (! $detalle) {
                throw ValidationException::withMessages([$campo => 'El tratamiento ya no está disponible.']);
            }

            if ($atencion && $atencion->detalle_presupuesto_id !== null) {
                if ($atencion->detalle_presupuesto_id === $detalle->id) {
                    return $atencion;
                }

                throw ValidationException::withMessages([$campo => 'La atención ya está asociada a otro tratamiento del plan.']);
            }

            if (! in_array($presupuesto->estado, self::ESTADOS_CON_PLAN, true)) {
                throw ValidationException::withMessages([$campo => 'Solo se registran tratamientos de presupuestos aceptados o pagados.']);
            }

            if ($detalle->pendientes() === 0) {
                throw ValidationException::withMessages([$campo => 'Este tratamiento ya está completo.']);
            }

            $antes = $detalle->cantidad_realizada;
            $detalle->update(['cantidad_realizada' => $antes + 1]);

            $evolucion = $atencion ?? Evolucion::create([
                'ficha_id' => $presupuesto->paciente->ficha->id,
                'doctor_id' => $usuario->doctor?->id ?? $presupuesto->doctor_id,
                'detalle_presupuesto_id' => $detalle->id,
                'fecha' => today(),
                'diagnostico' => 'Plan de tratamiento del presupuesto N.° '.$presupuesto->id,
                'tratamiento_realizado' => $detalle->tratamiento->nombre.' ('.$detalle->cantidad_realizada.' de '.$detalle->cantidad.')',
            ]);
            if ($atencion) {
                $atencion->update(['detalle_presupuesto_id' => $detalle->id]);
            }

            AuditoriaService::registrar('registrar_realizado', 'detalle_presupuestos', $detalle->id,
                ['cantidad_realizada' => $antes], ['cantidad_realizada' => $detalle->cantidad_realizada, 'evolucion_id' => $evolucion->id]);

            return $evolucion;
        });
    }
}
