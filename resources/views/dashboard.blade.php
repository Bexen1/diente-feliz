@extends('layouts.app')

@section('titulo', 'Dashboard')

@section('contenido')
    @php
        $metodos = $datos['porMetodo'];
        $totalMetodos = array_sum(array_column($metodos, 'total')) ?: 1;
        $especialistas = $datos['porEspecialista'];
        $maxEspecialista = max(array_column($especialistas, 'total') ?: [1]);
        $estados = $datos['citasPorEstado'];
        $totalCitas = array_sum($estados);
        $estadosGrafico = $totalCitas > 0 ? array_replace(array_fill_keys(array_keys(\App\Models\Cita::ETIQUETAS), 0), $estados) : [];
        $tendencia = $datos['ingresosMensuales'];
        $maxTendencia = $tendencia['maximo'] > 0 ? $tendencia['maximo'] : 1;
        $convenios = $datos['pacientesPorConvenio'];
        $totalPacientes = array_sum(array_column($convenios, 'total')) ?: 1;
        $tratamientos = $datos['tratamientos'];
        $maxTratamiento = max(array_column($tratamientos, 'cantidad') ?: [1]);
        $demanda = $datos['demanda'];
        $usuario = auth()->user();
        $verReportes = $usuario->puede('reportes.ver');
        $verCitas = $verReportes && $usuario->veTodaLaAgenda();
        $verSaldos = $usuario->puede('pagos.registrar');
        $verPresupuestos = $usuario->puede('presupuestos.ver', 'presupuestos.gestionar', 'pagos.registrar');
        $periodo = ['desde' => $mes->copy()->startOfMonth()->toDateString(), 'hasta' => $mes->copy()->endOfMonth()->toDateString()];
        $abreviar = function (float $monto): string {
            if ($monto >= 1000000) {
                return '$'.number_format($monto / 1000000, 1, ',', '.').'M';
            }
            if ($monto >= 1000) {
                return '$'.number_format($monto / 1000, 0, ',', '.').' mil';
            }

            return '$'.number_format($monto, 0, ',', '.');
        };
    @endphp

    <div class="titulo-pagina">
        <div>
            <h1>Dashboard</h1>
            <small class="text-body-secondary">
                {{ ucfirst($mes->locale('es')->isoFormat('MMMM [de] YYYY')) }}
                · Actualizado a las {{ $datos['actualizado']->format('H:i') }}
            </small>
        </div>
        <form method="GET" class="d-flex gap-2">
            <input type="month" name="mes" value="{{ $mes->format('Y-m') }}" class="form-control" aria-label="Mes">
            <button type="submit" class="btn btn-outline-primary"><i class="bi bi-arrow-clockwise"></i> Ver</button>
        </form>
    </div>

    <div class="row g-3 mb-3 dashboard-resumen">
        <div class="col-sm-4">
            <div class="panel indicador h-100">
                <span class="indicador-icono"><i class="bi bi-calendar-check"></i></span>
                <div>
                    <div class="indicador-etiqueta">Citas del mes</div>
                    <div class="indicador-valor mono">{{ $totalCitas }}</div>
                    <div class="small text-body-secondary">{{ $estados['atendida'] ?? 0 }} atendidas</div>
                    @if ($verCitas)
                        <a class="small" href="{{ route('reportes.index', ['tipo' => 'citas'] + $periodo) }}">Ver citas del mes</a>
                    @endif
                </div>
            </div>
        </div>
        <div class="col-sm-4">
            <div class="panel indicador h-100">
                <span class="indicador-icono"><i class="bi bi-cash-stack"></i></span>
                <div>
                    <div class="indicador-etiqueta">Caja: ingresos del mes</div>
                    <div class="indicador-valor mono">@pesos($datos['caja']['mes'])</div>
                    <div class="small text-body-secondary">
                        Hoy: @pesos($datos['caja']['hoy'])
                        @if ($tendencia['variacion'] !== null)
                            · <span @class(['text-success' => $tendencia['variacion'] >= 0, 'text-danger' => $tendencia['variacion'] < 0])>
                                <i class="bi {{ $tendencia['variacion'] >= 0 ? 'bi-arrow-up-short' : 'bi-arrow-down-short' }}"></i>{{ abs($tendencia['variacion']) }} % vs {{ $tendencia['comparacion'] }}
                            </span>
                        @endif
                    </div>
                    @if ($verReportes)
                        <a class="small" href="{{ route('reportes.index', ['tipo' => 'ventas', 'solo_vigentes' => 1] + $periodo) }}">Ver pagos del mes</a>
                    @endif
                </div>
            </div>
        </div>
        <div class="col-sm-4">
            <div @class(['panel indicador h-100', 'indicador-aviso' => $datos['caja']['porCobrar'] > 0])>
                <span class="indicador-icono"><i class="bi bi-hourglass-split"></i></span>
                <div>
                    <div class="indicador-etiqueta">Saldo por cobrar</div>
                    <div class="indicador-valor mono">@pesos($datos['caja']['porCobrar'])</div>
                    <div class="small text-body-secondary">Presupuestos aceptados con saldo</div>
                    @if ($verSaldos)
                        <div class="d-flex flex-wrap gap-2">
                            <a class="small" href="{{ route('presupuestos.index', ['saldo' => 'pendiente']) }}">Ver todos los saldos</a>
                            <a class="small" href="{{ route('presupuestos.index', ['saldo' => 'pendiente'] + $periodo) }}">Emitidos en el mes</a>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <section class="panel dashboard-tendencia mb-3" aria-labelledby="titulo-ingresos">
        <h2 id="titulo-ingresos" class="panel-titulo"><i class="bi bi-graph-up-arrow"></i> Ingresos de los últimos 6 meses</h2>
        <ol class="tendencia-mensual">
            @foreach ($tendencia['meses'] as $mesIngreso)
                <li @class(['tendencia-mes', 'tendencia-mes-activo' => $loop->last])>
                    <div class="tendencia-columna" style="--altura: {{ $mesIngreso['total'] / $maxTendencia * 100 }}%"
                         title="{{ $mesIngreso['etiqueta'] }} · {{ number_format($mesIngreso['total'], 0, ',', '.') }} pesos">
                        <span aria-hidden="true" class="tendencia-monto mono">{{ $abreviar($mesIngreso['total']) }}</span>
                        <span class="visually-hidden">{{ number_format($mesIngreso['total'], 0, ',', '.') }} pesos</span>
                        <span class="tendencia-barra" aria-hidden="true"></span>
                    </div>
                    @if ($verReportes)
                        <a class="tendencia-etiqueta tendencia-enlace stretched-link" href="{{ route('reportes.index', ['tipo' => 'ventas', 'solo_vigentes' => 1, 'desde' => $mesIngreso['desde'], 'hasta' => $mesIngreso['hasta']]) }}">
                            <span class="visually-hidden">Ver pagos de </span>{{ $mesIngreso['etiqueta'] }}
                        </a>
                    @else
                        <span class="tendencia-etiqueta">{{ $mesIngreso['etiqueta'] }}</span>
                    @endif
                </li>
            @endforeach
        </ol>
    </section>

    <section class="dashboard-seccion" aria-labelledby="dashboard-agenda">
        <h2 id="dashboard-agenda" class="dashboard-titulo">Agenda y ocupación</h2>
        <div class="row g-3">
            <div class="col-lg-6">
                <div class="panel h-100">
                    <h3 class="panel-titulo"><i class="bi bi-calendar3"></i> Citas del mes por estado</h3>
                    <p class="small text-body-secondary">Tasa de cancelación <strong class="mono">{{ number_format($datos['cancelacion']['tasa'], 1, ',', '.') }} %</strong>
                        · {{ $datos['cancelacion']['inasistencias'] }} inasistencias</p>
                    @forelse ($estadosGrafico as $estado => $cantidad)
                        <div class="mb-2">
                            <div class="d-flex justify-content-between small">
                                @if ($verCitas && $cantidad > 0)
                                    <a href="{{ route('reportes.index', ['tipo' => 'citas', 'estado_cita' => $estado] + $periodo) }}">{{ \App\Models\Cita::ETIQUETAS[$estado] }}</a>
                                @else
                                    <span>{{ \App\Models\Cita::ETIQUETAS[$estado] ?? ucfirst($estado) }}</span>
                                @endif
                                <span class="mono">{{ $cantidad }}</span>
                            </div>
                            <div @class(['barra', 'barra-aviso' => $estado === 'no_asistio', 'barra-critica' => $estado === 'cancelada']) role="img" aria-label="{{ \App\Models\Cita::ETIQUETAS[$estado] ?? ucfirst($estado) }}: {{ $cantidad }} citas">
                                <div style="width: {{ round($cantidad / $totalCitas * 100) }}%;"></div>
                            </div>
                        </div>
                    @empty
                        <p class="text-body-secondary mb-0">Sin citas en el mes.</p>
                    @endforelse
                </div>
            </div>
            <div class="col-lg-6">
                <div class="panel h-100">
                    <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2 mb-2">
                        <h3 class="panel-titulo mb-0"><i class="bi bi-door-open"></i> Ocupación por box (mes)</h3>
                        @if ($verReportes)
                            <a class="small" href="{{ route('reportes.index', ['tipo' => 'box'] + $periodo) }}">Ver reporte por box</a>
                        @endif
                    </div>
                    <p class="small text-body-secondary"><strong class="mono">{{ $datos['sillones']['ocupadosAhora'] }} / {{ $datos['sillones']['activos'] }}</strong> sillones ocupados ahora · Ocupación de hoy {{ $datos['sillones']['ocupacionDia'] }} %</p>
                    @forelse ($datos['ocupacionBox'] as $fila)
                        <div class="mb-2">
                            <div class="d-flex justify-content-between small">
                                <span>{{ $fila['box'] }} <span class="text-body-secondary">· {{ $fila['sucursal'] }}</span></span>
                                <span class="mono">{{ $fila['porcentaje'] }} % · {{ number_format($fila['horas'], 1, ',', '.') }} h</span>
                            </div>
                            <div class="barra" role="img" aria-label="{{ $fila['box'] }}: {{ $fila['porcentaje'] }} por ciento">
                                <div style="width: {{ min(100, $fila['porcentaje']) }}%;"></div>
                            </div>
                        </div>
                    @empty
                        <p class="text-body-secondary mb-0">No hay box habilitados.</p>
                    @endforelse
                </div>
            </div>
        </div>
        <div class="row g-3">
            <div class="col-12 mt-3">
                <div class="panel h-100 tabla-contenedor">
                    <h3 class="panel-titulo"><i class="bi bi-grid-3x3"></i> Días y horas de mayor demanda</h3>
                    <p class="small text-body-secondary mb-2">Citas desde el {{ $demanda['desde']->format('d/m/Y') }}</p>
                    <table class="mapa-calor">
                        <thead>
                        <tr>
                            <th></th>
                            @foreach ($demanda['horas'] as $hora)
                                <th class="mono">{{ str_pad($hora, 2, '0', STR_PAD_LEFT) }}</th>
                            @endforeach
                        </tr>
                        </thead>
                        <tbody>
                        @foreach ($demanda['dias'] as $dia => $nombreDia)
                            <tr>
                                <th>{{ mb_substr($nombreDia, 0, 3) }}</th>
                                @foreach ($demanda['horas'] as $hora)
                                    @php
                                        $cantidad = $demanda['matriz'][$dia][$hora];
                                        $intensidad = $cantidad > 0 ? 0.12 + $cantidad / $demanda['maximo'] * 0.88 : 0;
                                    @endphp
                                    <td title="{{ $nombreDia }} {{ str_pad($hora, 2, '0', STR_PAD_LEFT) }}:00 · {{ $cantidad }} citas"
                                        style="background: rgba(15, 118, 110, {{ round($intensidad, 2) }}); color: {{ $intensidad > 0.55 ? '#fff' : 'var(--texto)' }};">
                                        {{ $cantidad > 0 ? $cantidad : '' }}
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </section>

    <div class="dashboard-seccion">
        <div class="row g-3">
            <div class="col-12">
                <div class="panel h-100">
                    <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2 mb-2">
                        <h2 class="panel-titulo mb-0"><i class="bi bi-exclamation-diamond"></i> Saldos pendientes más antiguos</h2>
                        @if ($verSaldos)
                            <a class="small" href="{{ route('presupuestos.index', ['saldo' => 'antiguo']) }}">Ver saldos antiguos</a>
                        @endif
                    </div>
                    @if ($datos['saldosAntiguos']['cantidad'] > 0)
                        <p class="small text-body-secondary">{{ $datos['saldosAntiguos']['cantidad'] }} presupuestos con saldo de más de {{ \App\Models\Presupuesto::DIAS_SALDO_ANTIGUO }} días · @pesos($datos['saldosAntiguos']['monto']) por cobrar</p>
                    @endif
                    @forelse ($datos['saldosAntiguos']['lista'] as $fila)
                        <div class="fila-lista">
                            <span>
                                @if ($verPresupuestos)
                                    <a href="{{ route('presupuestos.show', $fila['id']) }}">{{ $fila['paciente'] }}</a>
                                @else
                                    {{ $fila['paciente'] }}
                                @endif
                                <span class="small text-body-secondary">· hace {{ $fila['dias'] }} días</span>
                            </span>
                            <span class="mono fw-bold">@pesos($fila['saldo'])</span>
                        </div>
                    @empty
                        <p class="text-body-secondary mb-0">No hay saldos de más de {{ \App\Models\Presupuesto::DIAS_SALDO_ANTIGUO }} días.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <details class="panel dashboard-informes">
        <summary><i class="bi bi-chevron-right" aria-hidden="true"></i> Más datos de finanzas</summary>
        <div class="pt-3 d-grid gap-4">
            <div class="row g-3">
                <div class="col-lg-6">
                    <div class="informe-bloque h-100">
                        <h3 class="panel-titulo"><i class="bi bi-person-badge"></i> Ingresos por especialista (mes)</h3>
                        @forelse ($especialistas as $fila)
                            <div class="mb-2">
                                <div class="d-flex justify-content-between small">
                                    <span>{{ $fila['nombre'] }} <span class="text-body-secondary">· {{ $fila['especialidad'] }}</span></span>
                                    <span class="mono">@pesos($fila['total'])</span>
                                </div>
                                <div class="barra" role="img" aria-label="{{ $fila['nombre'] }}: {{ number_format($fila['total'], 0, ',', '.') }} pesos">
                                    <div style="width: {{ round($fila['total'] / $maxEspecialista * 100) }}%;"></div>
                                </div>
                            </div>
                        @empty
                            <p class="text-body-secondary mb-0">Sin pagos registrados en el mes.</p>
                        @endforelse
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="informe-bloque h-100">
                        <h3 class="panel-titulo"><i class="bi bi-patch-check"></i> Descuentos por convenio (mes)</h3>
                        @forelse ($datos['descuentos'] as $fila)
                            <div class="fila-lista">
                                <span>{{ $fila['institucion'] }} <span class="small text-body-secondary">· {{ $fila['presupuestos'] }} presupuestos</span></span>
                                <span class="mono fw-bold">@pesos($fila['descuento'])</span>
                            </div>
                        @empty
                            <p class="text-body-secondary mb-0">Sin descuentos aplicados en el mes.</p>
                        @endforelse
                        @if ($datos['descuentos'] !== [])
                            <div class="d-flex justify-content-between border-top pt-2 mt-1">
                                <span class="fw-semibold">Total</span>
                                <span class="mono fw-bold">@pesos(array_sum(array_column($datos['descuentos'], 'descuento')))</span>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
            <div class="row g-3">
                <div class="col-12">
                    <div class="informe-bloque">
                        <h3 class="panel-titulo"><i class="bi bi-wallet2"></i> Ingresos por método de pago (mes)</h3>
                        <div class="row g-3">
                            @foreach ($metodos as $fila)
                                <div class="col-sm-6 col-xl-3">
                                    <div class="d-flex justify-content-between small">
                                        <span>{{ $fila['metodo'] }}</span>
                                        <span class="mono">{{ round($fila['total'] / $totalMetodos * 100) }} %</span>
                                    </div>
                                    <div class="fs-5 fw-bold mono">@pesos($fila['total'])</div>
                                    <div class="barra mb-1" role="img" aria-label="{{ $fila['metodo'] }}: {{ number_format($fila['total'], 0, ',', '.') }} pesos">
                                        <div style="width: {{ round($fila['total'] / $totalMetodos * 100) }}%;"></div>
                                    </div>
                                    <div class="small text-body-secondary">{{ $fila['pagos'] }} pagos</div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </details>

    <details class="panel dashboard-informes">
        <summary><i class="bi bi-chevron-right" aria-hidden="true"></i> Sucursales, pacientes y tratamientos</summary>
        <div class="pt-3 d-grid gap-4">
            <div class="row g-3">
                <div class="col-lg-6">
                    <div class="informe-bloque h-100">
                        <h3 class="panel-titulo"><i class="bi bi-people"></i> Pacientes por convenio</h3>
                        <p class="small text-body-secondary">{{ $datos['pacientesMes']['nuevos'] }} nuevos · {{ $datos['pacientesMes']['atendidos'] }} atendidos en el mes · {{ $datos['pacientesMes']['activos'] }} activos</p>
                        @forelse ($convenios as $fila)
                            <div class="mb-2">
                                <div class="d-flex justify-content-between small">
                                    <span>{{ $fila['categoria'] }}</span>
                                    <span class="mono">{{ $fila['total'] }} · {{ round($fila['total'] / $totalPacientes * 100) }} %</span>
                                </div>
                                <div class="barra" role="img" aria-label="{{ $fila['categoria'] }}: {{ $fila['total'] }} pacientes">
                                    <div style="width: {{ round($fila['total'] / $totalPacientes * 100) }}%;"></div>
                                </div>
                            </div>
                        @empty
                            <p class="text-body-secondary mb-0">Sin pacientes registrados.</p>
                        @endforelse
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="informe-bloque h-100 tabla-contenedor">
                        <h3 class="panel-titulo"><i class="bi bi-clipboard2-pulse"></i> Tratamientos más solicitados (mes)</h3>
                        <p class="small text-body-secondary">Tasa de aceptación <strong class="mono">{{ $datos['aceptacion']['tasa'] }} %</strong>
                            · {{ $datos['aceptacion']['aceptados'] }} de {{ $datos['aceptacion']['emitidos'] }} presupuestos emitidos
                            · Promedio @pesos($datos['aceptacion']['promedio'])<br>
                            {{ $datos['presupuestos']['cantidad'] }} aceptados por @pesos($datos['presupuestos']['monto']) · {{ $datos['presupuestos']['borradores'] }} en borrador</p>
                        @if ($tratamientos === [])
                            <p class="text-body-secondary mb-0">Sin presupuestos aceptados en el mes.</p>
                        @else
                            <table class="table table-sm align-middle mb-0">
                                <thead><tr><th>Tratamiento</th><th style="width: 35%;"></th><th class="text-end">Cantidad</th><th class="text-end">Monto</th></tr></thead>
                                <tbody>
                                @foreach ($tratamientos as $fila)
                                    <tr>
                                        <td>{{ $fila['nombre'] }}</td>
                                        <td>
                                            <div class="barra" role="img" aria-label="{{ $fila['nombre'] }}: {{ $fila['cantidad'] }}">
                                                <div style="width: {{ round($fila['cantidad'] / $maxTratamiento * 100) }}%;"></div>
                                            </div>
                                        </td>
                                        <td class="text-end mono">{{ $fila['cantidad'] }}</td>
                                        <td class="text-end mono">@pesos($fila['monto'])</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        @endif
                    </div>
                </div>
            </div>
            <div class="row g-3">
                <div class="col-12">
                    <div class="informe-bloque h-100 tabla-contenedor">
                        <h3 class="panel-titulo"><i class="bi bi-building"></i> Actividad por sucursal (mes)</h3>
                        <table class="table table-sm align-middle mb-0">
                            <thead><tr><th>Sucursal</th><th class="text-end">Box</th><th class="text-end">Citas</th><th class="text-end">Pacientes</th><th class="text-end">Horas</th></tr></thead>
                            <tbody>
                            @foreach ($datos['sucursales'] as $fila)
                                <tr>
                                    <td>{{ $fila['nombre'] }}</td>
                                    <td class="text-end mono">{{ $fila['boxes'] }}</td>
                                    <td class="text-end mono">{{ $fila['citas'] }}</td>
                                    <td class="text-end mono">{{ $fila['pacientes'] }}</td>
                                    <td class="text-end mono">{{ number_format($fila['horas'], 1, ',', '.') }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </details>
@endsection
