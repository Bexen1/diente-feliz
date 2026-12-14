<?php

namespace App\Http\Controllers;

use App\Http\Requests\PacienteRequest;
use App\Models\Cita;
use App\Models\Convenio;
use App\Models\FichaClinica;
use App\Models\Paciente;
use App\Services\AuditoriaService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class PacienteController extends Controller
{
    public function index(Request $request)
    {
        $busqueda = $request->validate(['buscar' => Paciente::REGLAS_BUSQUEDA])['buscar'] ?? '';

        $pacientes = Paciente::with('convenio')
            ->coincideCon($busqueda)
            ->orderBy('nombre')
            ->paginate(15)
            ->withQueryString();

        return view('pacientes.index', compact('pacientes', 'busqueda'));
    }

    public function create()
    {
        return view('pacientes.form', ['paciente' => new Paciente, 'convenios' => Convenio::orderBy('institucion')->get()]);
    }

    public function store(PacienteRequest $request)
    {
        $paciente = DB::transaction(function () use ($request) {
            $paciente = Paciente::create($request->validated());
            FichaClinica::create(['paciente_id' => $paciente->id]);
            AuditoriaService::creado($paciente);

            return $paciente;
        });

        return redirect()->route('pacientes.show', $paciente)->with('exito', 'Paciente registrado.');
    }

    public function show(Request $request, Paciente $paciente)
    {
        $filtros = $request->validate([
            'estado' => ['nullable', Rule::in(Cita::ESTADOS)],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
        ]);

        $paciente->load([
            'convenio',
            'presupuestos' => fn ($q) => $q->orderByDesc('created_at'),
        ]);

        $proximaCita = $paciente->citas()->visiblesPara($request->user())
            ->whereIn('estado', Cita::ESTADOS_VIGENTES)
            ->where('hora_inicio', '>=', now())
            ->with(['doctor.usuario', 'box'])
            ->orderBy('hora_inicio')->orderBy('id')->first();

        $inasistencias = $paciente->citas()->where('estado', 'no_asistio')->count();

        $historial = $paciente->citas()->with(['doctor.usuario', 'box'])
            ->when($filtros['estado'] ?? null, fn ($q, $estado) => $q->where('estado', $estado))
            ->when($filtros['desde'] ?? null, fn ($q, $desde) => $q->where('hora_inicio', '>=', Carbon::parse($desde)->startOfDay()))
            ->when($filtros['hasta'] ?? null, fn ($q, $hasta) => $q->where('hora_inicio', '<', Carbon::parse($hasta)->addDay()->startOfDay()))
            ->orderByDesc('hora_inicio')->orderByDesc('id')
            ->paginate(15)->appends($filtros)->fragment('historial-citas');

        if (Gate::allows('antecedentes', $paciente)) {
            AuditoriaService::registrar('ver', 'pacientes', $paciente->id);
        }

        return response()->view('pacientes.show', compact('paciente', 'filtros', 'proximaCita', 'inasistencias', 'historial'))
            ->header('Cache-Control', 'private, no-store');
    }

    public function edit(Paciente $paciente)
    {
        return response()->view('pacientes.form', ['paciente' => $paciente, 'convenios' => Convenio::orderBy('institucion')->get()])
            ->header('Cache-Control', 'private, no-store');
    }

    public function update(PacienteRequest $request, Paciente $paciente)
    {
        $original = $paciente->getOriginal();
        $paciente->update($request->validated());
        AuditoriaService::actualizado($paciente, $original);

        return redirect()->route('pacientes.show', $paciente)->with('exito', 'Datos del paciente actualizados.');
    }
}
