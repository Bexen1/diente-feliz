<?php

namespace App\Services;

use App\Models\Box;
use App\Models\Cita;
use App\Models\DetallePresupuesto;
use App\Models\Doctor;
use App\Models\Paciente;
use App\Models\Pago;
use App\Models\Presupuesto;
use App\Models\Sucursal;
use App\Models\Usuario;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ReporteService
{
    public const TIPOS = [
        'citas' => 'Detalle de citas',
        'saldos' => 'Saldos por cobrar',
        'tratamientos' => 'Seguimiento de tratamientos',
        'caja' => 'Cierre de caja',
        'comparacion' => 'Comparación de períodos',
        'doctores' => 'Citas por doctor',
        'box' => 'Ocupación por box',
        'sucursales' => 'Actividad por sucursal',
        'pacientes' => 'Pacientes (clientes)',
        'ventas' => 'Historial de ventas (pagos)',
    ];

    public const TRAMOS_SALDO = [
        'hasta-30' => '0 a 30 días',
        '31-60' => '31 a 60 días',
        '61-90' => '61 a 90 días',
        '91-o-mas' => '91 días o más',
    ];

    public const FILTROS_SALDO = self::TRAMOS_SALDO + ['mas-de-30' => 'Más de 30 días'];

    public const TIPOS_CON_PACIENTE = ['citas', 'saldos', 'tratamientos', 'pacientes', 'ventas'];

    public function primeraEmision(string $tipo, Carbon $hasta, Usuario $usuario): ?Carbon
    {
        if ($tipo === 'saldos') {
            return Presupuesto::conSaldoPendiente()->whereDate('created_at', '<=', $hasta)
                ->oldest()->first(['created_at'])?->created_at;
        }
        if ($tipo === 'tratamientos') {
            $permiso = Gate::forUser($usuario);

            return Presupuesto::with('paciente')->whereIn('estado', PlanTratamientoService::ESTADOS_CON_PLAN)
                ->whereDate('created_at', '<=', $hasta)->oldest()->orderBy('id')->lazy(50)
                ->first(fn (Presupuesto $p) => $permiso->allows('verFicha', $p->paciente))?->created_at;
        }

        return null;
    }

    public function generar(string $tipo, Carbon $desde, Carbon $hasta, Usuario $usuario, array $filtros = []): array
    {
        $hasta = $hasta->copy()->endOfDay();

        $buscar = $filtros['buscar'] ?? '';
        $datos = match ($tipo) {
            'citas' => $this->citas($desde, $hasta, $usuario, $filtros),
            'saldos' => $this->saldos($desde, $hasta, $usuario, $filtros['antiguedad'] ?? null, $buscar),
            'tratamientos' => $this->tratamientos($desde, $hasta, $usuario, $filtros['sin_proxima_cita'] ?? false, $buscar),
            'caja' => $this->caja($desde, $hasta),
            'comparacion' => $this->comparacion($desde, $hasta, $usuario),
            'doctores' => $this->porDoctor($desde, $hasta),
            'box' => $this->porBox($desde, $hasta),
            'sucursales' => $this->porSucursal($desde, $hasta),
            'pacientes' => $this->pacientes($desde, $hasta, $buscar),
            'ventas' => $this->ventas($desde, $hasta, $filtros['solo_vigentes'] ?? false, $buscar),
        };

        [$columnas, $filas] = $datos;
        $detalle = $datos[2] ?? [];
        if ($buscar !== '' && in_array($tipo, self::TIPOS_CON_PACIENTE, true)) {
            $detalle['criterios']['Nombre o RUT'] = $buscar;
        }

        return ['titulo' => self::TIPOS[$tipo], 'columnas' => $columnas, 'filas' => $filas] + $detalle;
    }

    private function citas(Carbon $desde, Carbon $hasta, Usuario $usuario, array $filtros): array
    {
        $citas = Cita::with(['paciente', 'doctor.usuario', 'box.sucursal'])
            ->visiblesPara($usuario)
            ->whereBetween('hora_inicio', [$desde, $hasta])
            ->when($filtros['estado_cita'] ?? null, fn ($q, $estado) => $q->where('estado', $estado))
            ->when($filtros['doctor_id'] ?? null, fn ($q, $doctorId) => $q->where('doctor_id', $doctorId))
            ->when($filtros['box_id'] ?? null, fn ($q, $boxId) => $q->where('box_id', $boxId))
            ->when($filtros['sucursal_id'] ?? null, fn ($q, $sucursalId) => $q->whereHas('box', fn ($box) => $box->where('sucursal_id', $sucursalId)))
            ->when(isset($filtros['buscar']), fn ($q) => $q->whereHas('paciente', fn ($p) => $p->coincideCon($filtros['buscar'])))
            ->orderBy('hora_inicio')->orderBy('id')->get();

        $estados = $citas->countBy('estado');
        $criterios = array_filter([
            'Estado' => Cita::ETIQUETAS[$filtros['estado_cita'] ?? ''] ?? null,
            'Sucursal' => isset($filtros['sucursal_id']) ? Sucursal::find($filtros['sucursal_id'])?->nombre : null,
            'Profesional' => isset($filtros['doctor_id']) ? Doctor::with('usuario')->find($filtros['doctor_id'])?->nombre : null,
            'Box' => isset($filtros['box_id']) ? Box::find($filtros['box_id'])?->nombre : null,
        ]);

        return [
            ['Fecha y hora', 'Paciente', 'Doctor', 'Sucursal', 'Box', 'Estado', 'RUT'],
            $citas->map(fn (Cita $cita) => [
                $cita->hora_inicio->format('d/m/Y H:i'),
                $cita->paciente->nombre,
                $cita->doctor->nombre,
                $cita->box->sucursal->nombre,
                $cita->box->nombre,
                $cita->etiqueta_estado,
                $cita->paciente->rut,
            ])->all(),
            [
                'criterios' => $criterios,
                'resumen' => [
                    'Citas' => $citas->count(),
                    'Atendidas' => $estados->get('atendida', 0),
                    'Inasistencias' => $estados->get('no_asistio', 0),
                    'Canceladas' => $estados->get('cancelada', 0),
                ],
            ],
        ];
    }

    private function saldos(Carbon $desde, Carbon $hasta, Usuario $usuario, ?string $antiguedad, string $buscar): array
    {
        $hoy = today();
        $presupuestos = Presupuesto::conSaldoPendiente()
            ->with('paciente')
            ->withSum(['pagos as pagado' => fn ($q) => $q->where('estado', 'vigente')], 'monto')
            ->whereBetween('created_at', [$desde, $hasta])
            ->when($buscar !== '', fn ($q) => $q->whereHas('paciente', fn ($p) => $p->coincideCon($buscar)))
            ->orderBy('created_at')->orderBy('id')
            ->get();
        $verPresupuesto = $usuario->puede('presupuestos.ver', 'presupuestos.gestionar', 'pagos.registrar');
        $filas = [];
        $enlaces = [];
        $totales = array_fill_keys(self::TRAMOS_SALDO, 0.0);

        foreach ($presupuestos as $presupuesto) {
            $dias = max(0, (int) $presupuesto->created_at->copy()->startOfDay()->diffInDays($hoy));
            $tramo = match (true) {
                $dias <= 30 => 'hasta-30',
                $dias <= 60 => '31-60',
                $dias <= 90 => '61-90',
                default => '91-o-mas',
            };
            if ($antiguedad === 'mas-de-30' ? $dias <= 30 : ($antiguedad && $tramo !== $antiguedad)) {
                continue;
            }
            $saldo = round((float) $presupuesto->total_calculado - (float) $presupuesto->pagado, 2);
            $totales[self::TRAMOS_SALDO[$tramo]] += $saldo;
            if ($verPresupuesto) {
                $enlaces[count($filas)][1] = route('presupuestos.show', $presupuesto);
            }
            $filas[] = [
                $presupuesto->paciente->nombre, $presupuesto->id, $presupuesto->created_at->format('d/m/Y'),
                $dias, self::TRAMOS_SALDO[$tramo], (float) $presupuesto->total_calculado, (float) $presupuesto->pagado, $saldo,
                $presupuesto->paciente->rut,
            ];
        }
        $totales = $antiguedad ? [] : array_reverse($totales, true);

        return [
            ['Paciente', 'Presupuesto N.°', 'Emisión', 'Días', 'Antigüedad', 'Total', 'Abonos vigentes', 'Saldo', 'RUT'],
            $filas,
            [
                'criterios' => $antiguedad ? ['Antigüedad' => self::FILTROS_SALDO[$antiguedad]] : [],
                'nota' => 'Período de emisión. Saldos vigentes al '.$hoy->format('d/m/Y').'.',
                'resumen' => ['Presupuestos con saldo' => count($filas), 'Saldo por cobrar' => array_sum(array_column($filas, 7))] + $totales,
                'moneda_resumen' => ['Saldo por cobrar', ...array_keys($totales)],
                'moneda' => [5, 6, 7],
                'enlaces' => $enlaces,
            ],
        ];
    }

    private function tratamientos(Carbon $desde, Carbon $hasta, Usuario $usuario, bool $sinProximaCita, string $buscar): array
    {
        $ahora = now();
        $proximas = fn ($q) => $q->visiblesPara($usuario)
            ->whereIn('estado', Cita::ESTADOS_VIGENTES)->where('hora_inicio', '>=', $ahora);
        $detalles = DetallePresupuesto::with([
            'tratamiento', 'presupuesto.doctor.usuario',
            'presupuesto.paciente' => fn ($q) => $q->withMin(['citas as proxima_cita' => $proximas], 'hora_inicio'),
        ])
            ->whereHas('presupuesto', fn ($q) => $q->whereIn('estado', PlanTratamientoService::ESTADOS_CON_PLAN)
                ->whereBetween('created_at', [$desde, $hasta]))
            ->when($buscar !== '', fn ($q) => $q->whereHas('presupuesto.paciente', fn ($p) => $p->coincideCon($buscar)))
            ->when($sinProximaCita, fn ($q) => $q->whereColumn('cantidad_realizada', '<', 'cantidad')
                ->whereDoesntHave('presupuesto.paciente.citas', $proximas))
            ->orderBy('presupuesto_id')->orderBy('id')->get();

        $puedeVerFicha = Gate::forUser($usuario);
        $accesos = [];
        $filas = [];
        $sinCita = [];
        $pacientesPendientes = [];
        foreach ($detalles as $detalle) {
            $presupuesto = $detalle->presupuesto;
            $paciente = $presupuesto->paciente;
            $accesos[$paciente->id] ??= $puedeVerFicha->allows('verFicha', $paciente);
            if (! $accesos[$paciente->id]) {
                continue;
            }
            if ($detalle->pendientes() > 0 && ! $paciente->proxima_cita) {
                $sinCita[$paciente->id] = true;
                $pacientesPendientes[count($filas)] = $paciente->id;
            }
            $filas[] = [
                $paciente->nombre, $presupuesto->id, $presupuesto->doctor->nombre, $detalle->tratamiento->nombre,
                $detalle->cantidad, $detalle->cantidad_realizada, $detalle->pendientes(),
                $paciente->proxima_cita ? Carbon::parse($paciente->proxima_cita)->format('d/m/Y H:i') : 'Sin próxima cita',
                $paciente->rut,
            ];
        }

        return [
            ['Paciente', 'Presupuesto N.°', 'Profesional', 'Tratamiento', 'Planificadas', 'Realizadas', 'Pendientes', 'Próxima cita', 'RUT'],
            $filas,
            [
                'criterios' => $sinProximaCita ? ['Seguimiento' => 'Tratamientos pendientes sin próxima cita'] : [],
                'nota' => 'Período de emisión de presupuestos aceptados o pagados. Incluye el avance registrado y la próxima cita visible en la agenda.',
                'resumen' => [
                    'Sesiones planificadas' => array_sum(array_column($filas, 4)),
                    'Sesiones realizadas' => array_sum(array_column($filas, 5)),
                    'Sesiones pendientes' => array_sum(array_column($filas, 6)),
                    'Pacientes con pendientes sin cita' => count($sinCita),
                ],
                'pacientes_seguimiento' => $pacientesPendientes,
            ],
        ];
    }

    private function caja(Carbon $desde, Carbon $hasta): array
    {
        $pagos = Pago::whereBetween('fecha', [$desde->toDateString(), $hasta->toDateString()])
            ->selectRaw('metodo, estado, COUNT(*) AS cantidad, SUM(monto) AS total')
            ->groupBy('metodo', 'estado')->get()->groupBy('metodo');
        $metodos = Pago::METODOS;
        foreach ($pagos->keys() as $metodo) {
            $metodos[$metodo] ??= $metodo ?: 'Sin método';
        }
        $filas = [];
        foreach ($metodos as $metodo => $nombre) {
            $estados = $pagos->get($metodo, collect())->keyBy('estado');
            $vigentes = $estados->get('vigente');
            $anulados = $estados->get('anulado');
            $filas[] = [$nombre, (int) ($vigentes?->cantidad ?? 0), (float) ($vigentes?->total ?? 0),
                (int) ($anulados?->cantidad ?? 0), (float) ($anulados?->total ?? 0)];
        }

        return [
            ['Método', 'Pagos vigentes', 'Monto vigente', 'Pagos anulados', 'Monto anulado'],
            $filas,
            [
                'nota' => 'Período según la fecha del pago. El total de caja suma los pagos vigentes.',
                'resumen' => [
                    'Pagos vigentes' => array_sum(array_column($filas, 1)),
                    'Total de caja' => array_sum(array_column($filas, 2)),
                    'Pagos anulados' => array_sum(array_column($filas, 3)),
                    'Monto anulado' => array_sum(array_column($filas, 4)),
                ],
                'moneda_resumen' => ['Total de caja', 'Monto anulado'],
                'moneda' => [2, 4],
            ],
        ];
    }

    private function comparacion(Carbon $desde, Carbon $hasta, Usuario $usuario): array
    {
        $dias = (int) $desde->copy()->startOfDay()->diffInDays($hasta->copy()->startOfDay()) + 1;
        $inicioAnterior = $desde->copy()->subDays($dias);
        $finAnterior = $desde->copy()->subDay()->endOfDay();
        $actual = $this->metricasPeriodo($desde, $hasta, $usuario);
        $anterior = $this->metricasPeriodo($inicioAnterior, $finAnterior, $usuario);
        $filas = [];
        foreach ($actual as $indicador => $valor) {
            $filas[] = [$indicador, $valor, $anterior[$indicador], round($valor - $anterior[$indicador], 2)];
        }

        return [
            ['Indicador', 'Actual '.$desde->format('d/m/Y').' al '.$hasta->format('d/m/Y'),
                'Anterior '.$inicioAnterior->format('d/m/Y').' al '.$finAnterior->format('d/m/Y'), 'Diferencia'],
            $filas,
            ['nota' => 'El período anterior comprende el mismo número de días. La ocupación se expresa en horas de box reservadas y los ingresos corresponden a pagos vigentes.'],
        ];
    }

    private function metricasPeriodo(Carbon $desde, Carbon $hasta, Usuario $usuario): array
    {
        $citas = Cita::visiblesPara($usuario)->whereBetween('hora_inicio', [$desde, $hasta])
            ->selectRaw("COUNT(*) FILTER (WHERE estado = 'atendida') AS atendidas,
                COUNT(*) FILTER (WHERE estado = 'no_asistio') AS inasistencias,
                COALESCE(SUM(EXTRACT(EPOCH FROM (hora_fin - hora_inicio))) FILTER (WHERE estado NOT IN (?, ?)), 0) AS segundos",
                Cita::ESTADOS_LIBERAN_HORARIO)
            ->first();
        $ingresos = Pago::where('estado', 'vigente')->whereBetween('fecha', [$desde->toDateString(), $hasta->toDateString()])->sum('monto');

        return [
            'Citas atendidas' => (int) $citas->atendidas,
            'Inasistencias' => (int) $citas->inasistencias,
            'Horas ocupadas' => round((float) $citas->segundos / 3600, 2),
            'Ingresos (CLP)' => (float) $ingresos,
        ];
    }

    private function porDoctor(Carbon $desde, Carbon $hasta): array
    {
        $filas = DB::table('doctores')
            ->join('usuarios', 'usuarios.id', '=', 'doctores.usuario_id')
            ->leftJoin('citas', function ($join) use ($desde, $hasta) {
                $join->on('citas.doctor_id', '=', 'doctores.id')->whereBetween('citas.hora_inicio', [$desde, $hasta]);
            })
            ->groupBy('usuarios.nombre', 'doctores.especialidad')
            ->orderBy('usuarios.nombre')
            ->selectRaw("usuarios.nombre, doctores.especialidad, COUNT(citas.id) AS total,
                SUM(CASE WHEN citas.estado = 'atendida' THEN 1 ELSE 0 END) AS atendidas,
                SUM(CASE WHEN citas.estado = 'cancelada' THEN 1 ELSE 0 END) AS canceladas,
                SUM(CASE WHEN citas.estado = 'no_asistio' THEN 1 ELSE 0 END) AS inasistencias")
            ->get()
            ->map(fn ($f) => [$f->nombre, $f->especialidad, (int) $f->total, (int) $f->atendidas, (int) $f->canceladas, (int) $f->inasistencias])
            ->all();

        return [['Doctor', 'Especialidad', 'Citas', 'Atendidas', 'Canceladas', 'Inasistencias'], $filas];
    }

    private function porBox(Carbon $desde, Carbon $hasta): array
    {
        $filas = DB::table('box')
            ->join('sucursales', 'sucursales.id', '=', 'box.sucursal_id')
            ->leftJoin('citas', function ($join) use ($desde, $hasta) {
                $join->on('citas.box_id', '=', 'box.id')
                    ->whereNotIn('citas.estado', Cita::ESTADOS_LIBERAN_HORARIO)
                    ->whereBetween('citas.hora_inicio', [$desde, $hasta]);
            })
            ->groupBy('sucursales.nombre', 'box.nombre')
            ->orderBy('sucursales.nombre')->orderBy('box.nombre')
            ->selectRaw('sucursales.nombre AS sucursal, box.nombre AS box, COUNT(citas.id) AS citas,
                COALESCE(SUM(EXTRACT(EPOCH FROM (citas.hora_fin - citas.hora_inicio)) / 3600), 0) AS horas')
            ->get()
            ->map(fn ($f) => [$f->sucursal, $f->box, (int) $f->citas, round((float) $f->horas, 1)])
            ->all();

        return [['Sucursal', 'Box', 'Citas (sin canceladas)', 'Horas ocupadas'], $filas];
    }

    private function porSucursal(Carbon $desde, Carbon $hasta): array
    {
        $citas = DB::table('citas')
            ->join('box', 'box.id', '=', 'citas.box_id')
            ->whereNotIn('citas.estado', Cita::ESTADOS_LIBERAN_HORARIO)
            ->whereBetween('citas.hora_inicio', [$desde, $hasta])
            ->groupBy('box.sucursal_id')
            ->selectRaw('box.sucursal_id, COUNT(*) AS citas, COUNT(DISTINCT citas.paciente_id) AS pacientes')
            ->get()->keyBy('sucursal_id');

        $filas = DB::table('sucursales')->orderBy('nombre')->get()
            ->map(fn ($s) => [
                $s->nombre,
                $s->direccion,
                (int) ($citas[$s->id]->citas ?? 0),
                (int) ($citas[$s->id]->pacientes ?? 0),
            ])->all();

        return [['Sucursal', 'Dirección', 'Citas', 'Pacientes atendidos'], $filas];
    }

    private function pacientes(Carbon $desde, Carbon $hasta, string $buscar): array
    {
        $citas = DB::table('citas')->whereBetween('hora_inicio', [$desde, $hasta])
            ->groupBy('paciente_id')->selectRaw('paciente_id, COUNT(*) AS total')->pluck('total', 'paciente_id');

        $pagado = DB::table('pagos')
            ->join('presupuestos', 'presupuestos.id', '=', 'pagos.presupuesto_id')
            ->where('pagos.estado', 'vigente')
            ->whereBetween('pagos.fecha', [$desde->toDateString(), $hasta->toDateString()])
            ->groupBy('presupuestos.paciente_id')
            ->selectRaw('presupuestos.paciente_id, SUM(pagos.monto) AS total')
            ->pluck('total', 'paciente_id');

        $filas = DB::table('pacientes')
            ->leftJoin('convenios', 'convenios.id', '=', 'pacientes.convenio_id')
            ->when($buscar !== '', fn ($q) => $q->whereIn('pacientes.id', Paciente::coincideCon($buscar)->select('id')))
            ->orderBy('pacientes.nombre')
            ->get(['pacientes.id', 'pacientes.rut', 'pacientes.nombre', 'pacientes.telefono', 'convenios.institucion'])
            ->map(fn ($p) => [
                $p->rut, $p->nombre, $p->telefono, $p->institucion ?? 'Particular',
                (int) ($citas[$p->id] ?? 0), (float) ($pagado[$p->id] ?? 0),
            ])->all();

        return [['RUT', 'Nombre', 'Teléfono', 'Convenio', 'Citas en el período', 'Pagado en el período'], $filas];
    }

    private function ventas(Carbon $desde, Carbon $hasta, bool $soloVigentes, string $buscar): array
    {
        $filas = DB::table('pagos')
            ->join('presupuestos', 'presupuestos.id', '=', 'pagos.presupuesto_id')
            ->join('pacientes', 'pacientes.id', '=', 'presupuestos.paciente_id')
            ->join('doctores', 'doctores.id', '=', 'presupuestos.doctor_id')
            ->join('usuarios', 'usuarios.id', '=', 'doctores.usuario_id')
            ->whereBetween('pagos.fecha', [$desde->toDateString(), $hasta->toDateString()])
            ->when($soloVigentes, fn ($q) => $q->where('pagos.estado', 'vigente'))
            ->when($buscar !== '', fn ($q) => $q->whereIn('pacientes.id', Paciente::coincideCon($buscar)->select('id')))
            ->orderBy('pagos.fecha')->orderBy('pagos.id')
            ->get(['pagos.fecha', 'presupuestos.id AS presupuesto', 'pacientes.rut', 'pacientes.nombre AS paciente',
                'usuarios.nombre AS doctor', 'pagos.monto', 'pagos.metodo', 'pagos.estado'])
            ->map(fn ($v) => [
                Carbon::parse($v->fecha)->format('d/m/Y'), $v->presupuesto, $v->rut, $v->paciente,
                $v->doctor, (float) $v->monto, Pago::METODOS[$v->metodo] ?? $v->metodo, ucfirst($v->estado),
            ])->all();

        return [['Fecha', 'Presupuesto N.°', 'RUT', 'Paciente', 'Doctor', 'Monto', 'Método', 'Estado'], $filas];
    }
}
