<?php

namespace App\Http\Controllers;

use App\Http\Requests\AgendaFiltroRequest;
use App\Models\Cita;
use App\Models\DetallePresupuesto;
use App\Models\FichaClinica;
use App\Services\AuditoriaService;
use App\Services\CitaService;
use App\Services\OdontogramaService;
use App\Services\PlanTratamientoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AtencionCitaController extends Controller
{
    public function create(Request $request, Cita $cita)
    {
        Gate::authorize('registrarAtencion', $cita);
        abort_unless($this->puedeCerrar($cita), 403);

        $cita->load('paciente', 'doctor.usuario');
        $ficha = $cita->paciente->ficha()->firstOrFail();
        $existentes = $this->atencionesDisponibles($ficha, $cita)->orderBy('id')->get();

        $contextoAgenda = AgendaFiltroRequest::contextoPara($request);
        $pendientes = Gate::allows('registrarPlan', $cita->paciente)
            ? $this->detallesDelPaciente($cita)
                ->whereHas('presupuesto', fn ($q) => $q->whereIn('estado', PlanTratamientoService::ESTADOS_CON_PLAN))
                ->whereColumn('cantidad_realizada', '<', 'cantidad')->with('tratamiento')->orderBy('presupuesto_id')->orderBy('id')->get()
            : collect();

        return response()->view('citas.registrar-atencion', compact('cita', 'existentes', 'contextoAgenda', 'pendientes'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, Cita $cita, CitaService $agenda, OdontogramaService $odontograma, PlanTratamientoService $plan)
    {
        Gate::authorize('registrarAtencion', $cita);
        $datos = $request->validate([
            'evolucion_id' => ['nullable', 'integer', 'prohibits:diagnostico,tratamiento_realizado,hallazgos'],
            'diagnostico' => ['required_without:evolucion_id', 'nullable', 'string', 'max:2000'],
            'tratamiento_realizado' => ['nullable', 'string', 'max:2000'],
            'detalle_presupuesto_id' => ['nullable', 'integer', 'min:1'],
            'hallazgos' => ['nullable', 'array', 'max:52'],
            'hallazgos.*' => ['array:pieza,estado,caras'],
            'hallazgos.*.pieza' => ['required_with:hallazgos.*.estado,hallazgos.*.caras', 'nullable', 'integer', 'distinct', Rule::in(OdontogramaService::piezas())],
            'hallazgos.*.estado' => ['required_with:hallazgos.*.pieza', 'nullable', Rule::in(array_keys(OdontogramaService::ESTADOS))],
            'hallazgos.*.caras' => ['nullable', 'array'],
            'hallazgos.*.caras.*' => [Rule::in(OdontogramaService::CARAS)],
        ]);

        $atencion = DB::transaction(function () use ($cita, $datos, $agenda, $odontograma, $plan, $request) {
            $cita = Cita::lockForUpdate()->findOrFail($cita->id);
            Gate::authorize('registrarAtencion', $cita);
            if (! $this->puedeCerrar($cita)) {
                throw ValidationException::withMessages(['diagnostico' => 'La cita ya tiene atención registrada o no se puede cerrar.']);
            }

            $ficha = $cita->paciente->ficha()->firstOrFail();
            if (isset($datos['evolucion_id'])) {
                $atencion = $this->atencionesDisponibles($ficha, $cita)->lockForUpdate()->find($datos['evolucion_id']);
                if ($atencion === null) {
                    throw ValidationException::withMessages(['evolucion_id' => 'Seleccione un registro disponible de este dentista y fecha.']);
                }
                $original = $atencion->getRawOriginal();
                $atencion->update(['cita_id' => $cita->id]);
                AuditoriaService::actualizado($atencion, $original, 'vincular_cita');
            } else {
                $atencion = $ficha->evoluciones()->create([
                    'cita_id' => $cita->id, 'doctor_id' => $cita->doctor_id,
                    'fecha' => $cita->hora_inicio->toDateString(),
                    'diagnostico' => $datos['diagnostico'],
                    'tratamiento_realizado' => $datos['tratamiento_realizado'] ?? null,
                ]);
                AuditoriaService::creado($atencion);
            }

            if (isset($datos['detalle_presupuesto_id'])) {
                Gate::authorize('registrarPlan', $cita->paciente);
                $detalle = $this->detallesDelPaciente($cita)->find($datos['detalle_presupuesto_id']);
                if (! $detalle) {
                    throw ValidationException::withMessages(['detalle_presupuesto_id' => 'Seleccione un tratamiento del plan de este paciente.']);
                }
                $plan->registrarRealizado($detalle, $request->user(), $atencion);
            }

            foreach ($datos['hallazgos'] ?? [] as $hallazgo) {
                if (isset($hallazgo['pieza'])) {
                    $odontograma->registrarHallazgo($ficha, (int) $hallazgo['pieza'], $hallazgo['estado'], $hallazgo['caras'] ?? [], $cita);
                }
            }
            if ($cita->estado !== 'atendida') {
                $agenda->cambiarEstado($cita, 'atendida');
            }

            return $atencion;
        });

        return redirect()->route('atenciones.show', ['evolucion' => $atencion, 'agenda' => AgendaFiltroRequest::contextoPara($request)])
            ->with('exito', 'Atención vinculada a la cita.');
    }

    private function detallesDelPaciente(Cita $cita)
    {
        return DetallePresupuesto::whereHas('presupuesto', fn ($q) => $q->where('paciente_id', $cita->paciente_id));
    }

    private function atencionesDisponibles(FichaClinica $ficha, Cita $cita)
    {
        return $ficha->evoluciones()->whereNull('cita_id')->where('doctor_id', $cita->doctor_id)
            ->whereDate('fecha', $cita->hora_inicio->toDateString());
    }

    private function puedeCerrar(Cita $cita): bool
    {
        return $cita->hora_inicio->lte(now())
            && ! in_array($cita->estado, Cita::ESTADOS_LIBERAN_HORARIO, true)
            && ! $cita->atencion()->exists();
    }
}
