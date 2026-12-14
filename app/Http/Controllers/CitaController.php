<?php

namespace App\Http\Controllers;

use App\Http\Requests\AgendaFiltroRequest;
use App\Http\Requests\CitaRequest;
use App\Http\Requests\EstadoCitaRequest;
use App\Models\Bloqueo;
use App\Models\Box;
use App\Models\Cita;
use App\Models\Doctor;
use App\Models\Paciente;
use App\Models\Sucursal;
use App\Services\CitaService;
use App\Services\ListaEsperaService;
use App\Services\RecordatorioCitaService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class CitaController extends Controller
{
    public function __construct(private CitaService $citas) {}

    public function index(AgendaFiltroRequest $request, ListaEsperaService $lista)
    {
        $usuario = $request->user();
        $fecha = Carbon::parse($request->validated('fecha') ?? today());

        $vista = $request->validated('vista') ?? 'dia';

        $soloPropia = ! $usuario->veTodaLaAgenda();
        $doctorId = $soloPropia ? $usuario->doctor?->id : $request->validated('doctor_id');
        $boxId = $request->validated('box_id');
        $sucursalId = $request->validated('sucursal_id');
        $buscar = $request->validated('buscar') ?? '';

        if ($vista === 'semana') {
            $desde = $fecha->copy()->startOfWeek(Carbon::MONDAY);
            $hasta = $desde->copy()->addDays(4)->endOfDay();
        } else {
            $desde = $fecha->copy()->startOfDay();
            $hasta = $fecha->copy()->endOfDay();
        }

        $boxes = Box::with('sucursal')->where('activo', true)
            ->when($sucursalId, fn ($q) => $q->where('sucursal_id', $sucursalId))
            ->when($boxId, fn ($q) => $q->where('id', $boxId))
            ->orderBy('sucursal_id')->orderBy('nombre')->get();

        $citas = Cita::with(['paciente', 'doctor.usuario', 'box'])
            ->visiblesPara($usuario)
            ->whereBetween('hora_inicio', [$desde, $hasta])
            ->when(! $soloPropia && $doctorId, fn ($q) => $q->where('doctor_id', $doctorId))
            ->when($boxId, fn ($q) => $q->where('box_id', $boxId))
            ->when($sucursalId, fn ($q) => $q->whereHas('box', fn ($b) => $b->where('sucursal_id', $sucursalId)))
            ->when($buscar !== '', fn ($q) => $q->whereHas('paciente', fn ($p) => $p->coincideCon($buscar)))
            ->orderBy('hora_inicio')
            ->get();

        $bloqueos = Bloqueo::with(['doctor.usuario', 'box'])
            ->whereDate('fecha_inicio', '<=', $hasta)
            ->whereDate('fecha_fin', '>=', $desde)
            ->when($doctorId || $boxId, fn ($q) => $q->queAfectan($doctorId, $boxId))
            ->orderBy('fecha_inicio')
            ->get();
        $cuposLiberados = $soloPropia || $buscar !== '' ? collect() : $lista->cuposDisponibles($usuario, $desde, $hasta, [
            'doctor_id' => $doctorId, 'box_id' => $boxId, 'sucursal_id' => $sucursalId,
        ]);

        return view('citas.index', [
            'fecha' => $fecha,
            'vista' => $vista,
            'buscar' => $buscar,
            'desde' => $desde,
            'hasta' => $hasta,
            'boxes' => $boxes,
            'citas' => $citas,
            'bloqueos' => $bloqueos,
            'cuposLiberados' => $cuposLiberados,
            'doctores' => Doctor::with('usuario')->where('activo', true)->get()->sortBy('nombre'),
            'sucursales' => Sucursal::orderBy('nombre')->get(),
            'todosLosBox' => Box::where('activo', true)
                ->when($sucursalId, fn ($q) => $q->where('sucursal_id', $sucursalId))
                ->orderBy('nombre')->get(),
            'pacientes' => Paciente::where('activo', true)->orderBy('nombre')->get(['id', 'nombre', 'rut']),
            'filtroDoctor' => $doctorId,
            'soloPropia' => $soloPropia,
            'filtroBox' => $boxId,
            'filtroSucursal' => $sucursalId,
            'franjas' => $this->franjas(),
        ]);
    }

    public function store(CitaRequest $request)
    {
        Gate::authorize('agendarPara', [Cita::class, (int) $request->validated('doctor_id')]);

        $cita = $this->citas->agendar($request->datos());

        return redirect()->route('citas.index', ['fecha' => $cita->hora_inicio->toDateString()])
            ->with('exito', 'Cita agendada para '.$cita->paciente->nombre.' a las '.$cita->hora_inicio->format('H:i').'.');
    }

    public function edit(Request $request, Cita $cita)
    {
        Gate::authorize('modificar', $cita);
        $contextoAgenda = AgendaFiltroRequest::contextoPara($request);

        return view('citas.edit', [
            'cita' => $cita->load(['paciente', 'doctor.usuario']),
            'doctores' => Doctor::with('usuario')->where('activo', true)->get()->sortBy('nombre'),
            'boxes' => Box::where('activo', true)->orderBy('nombre')->get(),
            'franjas' => $this->franjas(),
            'contextoAgenda' => $contextoAgenda,
            'volverAgenda' => $this->urlAgenda($cita, $contextoAgenda),
        ]);
    }

    public function show(Request $request, Cita $cita, RecordatorioCitaService $recordatorios)
    {
        Gate::authorize('ver', $cita);

        $cita->load(['paciente', 'doctor.usuario', 'box.sucursal', 'atencion']);
        $enPanel = $request->boolean('panel');
        $atencionesDelDia = null;
        $variasCitasAtendidas = false;
        $recordatorio = $cita->recordatorios()->where('version', $cita->version_recordatorio)
            ->where('canal', $cita->paciente->canal_recordatorios)->first();
        $puedeEnviar = $cita->hora_inicio->isFuture() && in_array($cita->estado, RecordatorioCitaService::PENDIENTES, true)
            && $recordatorios->canalActivo($cita->paciente->canal_recordatorios)
            && ($recordatorio === null || $recordatorio->estado === 'fallido');

        $usuario = $request->user();
        $dentroDeSucursal = $usuario->esAdministrador() || $usuario->sucursal_clinica_id === null
            || $usuario->sucursal_clinica_id === $cita->box->sucursal_id;
        if ($cita->estado === 'atendida' && $dentroDeSucursal && Gate::allows('verFicha', $cita->paciente)) {
            $dia = $cita->hora_inicio->toDateString();
            if ($cita->atencion) {
                $atencionesDelDia = collect([$cita->atencion]);
            } else {
                $variasCitasAtendidas = $cita->paciente->citas()->whereKeyNot($cita->id)
                    ->where('doctor_id', $cita->doctor_id)->where('estado', 'atendida')
                    ->whereDate('hora_inicio', $dia)->exists();
                $ficha = $cita->paciente->ficha;
                $atencionesDelDia = $variasCitasAtendidas || $ficha === null ? collect() : $ficha->evoluciones()
                    ->whereNull('cita_id')->where('doctor_id', $cita->doctor_id)->whereDate('fecha', $dia)->orderBy('id')->get();
            }
        }

        $contextoAgenda = AgendaFiltroRequest::contextoPara($request);
        $volverAgenda = $this->urlAgenda($cita, $contextoAgenda);
        $datos = compact('cita', 'enPanel', 'atencionesDelDia', 'variasCitasAtendidas', 'recordatorio', 'puedeEnviar', 'contextoAgenda', 'volverAgenda');

        if ($enPanel) {
            return response()->view('citas.detalle', $datos)->header('Cache-Control', 'private, no-store');
        }

        return response()->view('citas.show', $datos)->header('Cache-Control', 'private, no-store');
    }

    public function update(CitaRequest $request, Cita $cita)
    {
        Gate::authorize('modificar', $cita);
        Gate::authorize('agendarPara', [Cita::class, (int) $request->validated('doctor_id')]);

        $cita = $this->citas->reagendar($cita, $request->datos());

        return redirect()->to($this->urlAgenda($cita, AgendaFiltroRequest::contextoPara($request)))
            ->with('exito', 'Cita reagendada.');
    }

    public function cambiarEstado(EstadoCitaRequest $request, Cita $cita)
    {
        $this->citas->cambiarEstado($cita, $request->validated('estado'), $request->validated('motivo'));

        return redirect()->to($this->urlAgenda($cita, AgendaFiltroRequest::contextoPara($request)))
            ->with('exito', 'Cita marcada como '.$request->validated('estado').'.');
    }

    public function confirmarCancelacion(Request $request, Cita $cita)
    {
        Gate::authorize('modificar', $cita);
        $cita->load(['paciente', 'doctor.usuario', 'box']);
        $contextoAgenda = AgendaFiltroRequest::contextoPara($request);

        return view('confirmar', [
            'titulo' => 'Cancelar cita',
            'mensaje' => 'La cita quedará cancelada y el horario se liberará para otros pacientes.',
            'detalles' => [
                'Paciente' => $cita->paciente->nombre,
                'Fecha y hora' => $cita->hora_inicio->format('d/m/Y H:i').' a '.$cita->hora_fin->format('H:i'),
                'Dentista' => $cita->doctor->nombre,
                'Box' => $cita->box->nombre,
            ],
            'accion' => route('citas.estado', ['cita' => $cita, 'agenda' => $contextoAgenda]),
            'metodo' => 'PATCH',
            'ocultos' => ['estado' => 'cancelada'],
            'boton' => 'Sí, cancelar la cita',
            'volver' => $this->urlAgenda($cita, $contextoAgenda),
        ]);
    }

    private function urlAgenda(Cita $cita, array $contextoAgenda): string
    {
        return route('citas.index', $contextoAgenda + ['fecha' => $cita->hora_inicio->toDateString()]);
    }

    private function franjas(): array
    {
        $franjas = [];
        $hora = Carbon::parse(CitaService::HORA_APERTURA);
        $cierre = Carbon::parse(CitaService::HORA_CIERRE);

        while ($hora < $cierre) {
            $franjas[] = $hora->format('H:i');
            $hora->addMinutes(15);
        }

        return $franjas;
    }
}
