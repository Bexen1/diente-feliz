<?php

namespace App\Http\Controllers;

use App\Http\Requests\ListaEsperaRequest;
use App\Models\Cita;
use App\Models\Doctor;
use App\Models\Paciente;
use App\Models\SolicitudListaEspera;
use App\Models\Sucursal;
use App\Models\Usuario;
use App\Services\AuditoriaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ListaEsperaController extends Controller
{
    public function index(Request $request)
    {
        $filtros = $request->validate([
            'estado' => ['nullable', Rule::in(array_keys(SolicitudListaEspera::ESTADOS))],
            'buscar' => Paciente::REGLAS_BUSQUEDA,
        ]);
        $estado = $filtros['estado'] ?? 'pendiente';
        $buscar = $filtros['buscar'] ?? '';
        $solicitudes = SolicitudListaEspera::visiblesPara($request->user())
            ->with(['paciente', 'sucursal', 'doctor.usuario', 'cita', 'citaAAdelantar'])->where('estado', $estado)
            ->when($buscar !== '', fn ($q) => $q->whereHas('paciente', fn ($p) => $p->coincideCon($buscar)))
            ->orderBy('created_at')->orderBy('id')->paginate(20)->appends(['estado' => $estado, 'buscar' => $filtros['buscar'] ?? null]);

        return response()->view('lista-espera.index', compact('solicitudes', 'estado', 'buscar'))->header('Cache-Control', 'private, no-store');
    }

    public function create(Request $request)
    {
        $datos = $request->validate(['paciente_id' => ['nullable', 'integer'], 'cita_a_adelantar_id' => ['nullable', 'integer']]);
        if (isset($datos['cita_a_adelantar_id'])) {
            $cita = Cita::adelantablesPara($request->user())->findOrFail($datos['cita_a_adelantar_id']);
            $pendiente = SolicitudListaEspera::visiblesPara($request->user())->where('paciente_id', $cita->paciente_id)
                ->where('estado', 'pendiente')->first();
            if ($pendiente) {
                $this->autorizarGestion($pendiente, $request->user());

                return redirect()->route('lista-espera.edit', ['solicitud' => $pendiente, 'cita_a_adelantar_id' => $cita->id]);
            }

            $solicitud = new SolicitudListaEspera([
                'paciente_id' => $cita->paciente_id, 'cita_a_adelantar_id' => $cita->id,
                'sucursal_id' => $cita->box->sucursal_id, 'doctor_id' => $cita->doctor_id,
            ]);

            return $this->formulario($solicitud, $request->user());
        }
        $solicitud = new SolicitudListaEspera(['paciente_id' => $datos['paciente_id'] ?? null]);

        return $this->formulario($solicitud, $request->user());
    }

    public function store(ListaEsperaRequest $request)
    {
        DB::transaction(function () use ($request) {
            $paciente = Paciente::where('activo', true)->lockForUpdate()->findOrFail($request->validated('paciente_id'));
            if (SolicitudListaEspera::where('paciente_id', $paciente->id)->where('estado', 'pendiente')->exists()) {
                throw ValidationException::withMessages(['paciente_id' => 'El paciente ya tiene una solicitud pendiente en la lista de espera.']);
            }

            AuditoriaService::creado(SolicitudListaEspera::create(
                ['paciente_id' => $paciente->id, 'estado' => 'pendiente'] + $this->preferencias($request, $paciente->id)
            ));
        });

        return redirect()->route('lista-espera.index')->with('exito', 'Paciente agregado a la lista de espera.');
    }

    public function edit(Request $request, SolicitudListaEspera $solicitud)
    {
        $this->autorizarGestion($solicitud, $request->user());
        $datos = $request->validate(['cita_a_adelantar_id' => ['nullable', 'integer']]);
        if (isset($datos['cita_a_adelantar_id'])) {
            $cita = Cita::adelantablesPara($request->user())->where('paciente_id', $solicitud->paciente_id)
                ->findOrFail($datos['cita_a_adelantar_id']);
            $solicitud->cita_a_adelantar_id = $cita->id;
        }

        return $this->formulario($solicitud, $request->user());
    }

    public function update(ListaEsperaRequest $request, SolicitudListaEspera $solicitud)
    {
        DB::transaction(function () use ($request, $solicitud) {
            $solicitud = SolicitudListaEspera::lockForUpdate()->findOrFail($solicitud->id);
            $this->autorizarGestion($solicitud, $request->user());
            $antes = $solicitud->getRawOriginal();
            $solicitud->update($this->preferencias($request, $solicitud->paciente_id, $solicitud->cita_a_adelantar_id));
            AuditoriaService::actualizado($solicitud, $antes);
        });

        return redirect()->route('lista-espera.index')->with('exito', 'Preferencias actualizadas.');
    }

    public function destroy(Request $request, SolicitudListaEspera $solicitud)
    {
        DB::transaction(function () use ($request, $solicitud) {
            $solicitud = SolicitudListaEspera::lockForUpdate()->findOrFail($solicitud->id);
            $this->autorizarGestion($solicitud, $request->user());
            $antes = $solicitud->getRawOriginal();
            $solicitud->update(['estado' => 'retirada']);
            AuditoriaService::actualizado($solicitud, $antes, 'retirar_lista_espera');
        });

        return redirect()->route('lista-espera.index')->with('exito', 'Solicitud retirada.');
    }

    private function formulario(SolicitudListaEspera $solicitud, Usuario $usuario)
    {
        $sucursalFija = $usuario->esAdministrador() ? null : $usuario->sucursal_clinica_id;
        $sucursales = Sucursal::when($sucursalFija, fn ($q) => $q->whereKey($sucursalFija))->orderBy('nombre')->get();
        $doctores = Doctor::with('usuario')->where('activo', true)->get()->sortBy('nombre');
        $pacientes = $solicitud->exists ? collect() : Paciente::where('activo', true)->orderBy('nombre')->get(['id', 'nombre', 'rut']);

        return response()->view('lista-espera.form', compact('solicitud', 'sucursalFija', 'sucursales', 'doctores', 'pacientes'))
            ->header('Cache-Control', 'private, no-store');
    }

    private function preferencias(ListaEsperaRequest $request, int $paciente, ?int $idActual = null): array
    {
        $preferencias = $request->preferencias();
        $citaId = $request->validated('cita_a_adelantar_id') ?? $idActual;
        if ($citaId !== null) {
            $cita = Cita::adelantablesPara($request->user())->where('paciente_id', $paciente)->find($citaId);
            if (! $cita) {
                throw ValidationException::withMessages(['cita_a_adelantar_id' => 'Selecciona una cita futura vigente de este paciente.']);
            }
            if ($preferencias['fecha_preferida'] && $preferencias['fecha_preferida'] >= $cita->hora_inicio->toDateString()) {
                throw ValidationException::withMessages(['fecha_preferida' => 'La fecha debe ser anterior al día de la cita agendada.']);
            }
        }

        return $preferencias + ['cita_a_adelantar_id' => $citaId];
    }

    private function autorizarGestion(SolicitudListaEspera $solicitud, Usuario $usuario): void
    {
        abort_unless($usuario->esAdministrador() || $usuario->sucursal_clinica_id === null
            || $usuario->sucursal_clinica_id === $solicitud->sucursal_id, 403);
        abort_unless($solicitud->estado === 'pendiente', 409);
    }
}
