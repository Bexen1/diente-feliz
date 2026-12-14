@extends('layouts.app')

@section('titulo', 'Reportes')

@section('contenido')
    <div class="titulo-pagina">
        <h1>Reportes</h1>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('reportes.index', $parametros + ['formato' => 'xlsx']) }}" class="btn btn-outline-primary"><i class="bi bi-file-earmark-spreadsheet"></i> Excel (.xlsx)</a>
            <a href="{{ route('reportes.index', $parametros + ['formato' => 'csv']) }}" class="btn btn-outline-primary">CSV</a>
            <a href="{{ route('reportes.index', $parametros + ['formato' => 'pdf']) }}" class="btn btn-outline-primary"><i class="bi bi-file-earmark-pdf"></i> Descargar PDF</a>
            <a href="{{ route('reportes.index', $parametros + ['formato' => 'imprimir']) }}" class="btn btn-outline-primary" target="_blank" rel="noopener"><i class="bi bi-printer"></i> Imprimir</a>
        </div>
    </div>

    <nav class="d-flex flex-wrap gap-2 mb-3" aria-label="Accesos de reportes">
        @foreach ($accesos as $etiqueta => $consulta)
            <a href="{{ route('reportes.index', $consulta) }}" class="btn btn-sm btn-outline-primary">{{ $etiqueta }}</a>
        @endforeach
        @if (auth()->user()->veTodaLaAgenda())
            <a href="{{ route('seguimiento.index') }}" class="btn btn-sm btn-outline-primary">Seguimiento de pacientes</a>
        @endif
    </nav>

    @include('reportes.vistas')

    <form method="GET" id="form-reportes" class="panel mb-3">
        <div class="row g-2 align-items-end">
            <div class="col-md-6 col-xl-4">
                <label for="tipo" class="form-label">Reporte</label>
                <select id="tipo" name="tipo" class="form-select">
                    @foreach ($tipos as $clave => $nombre)
                        <option value="{{ $clave }}" @selected($tipo === $clave)>{{ $nombre }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-3 col-xl-2">
                <label for="desde" class="form-label">Desde</label>
                <input type="date" id="desde" name="desde" value="{{ $desde->toDateString() }}" @class(['form-control', 'is-invalid' => $errors->has('desde')])>
                @error('desde') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
            <div class="col-6 col-md-3 col-xl-2">
                <label for="hasta" class="form-label">Hasta</label>
                <input type="date" id="hasta" name="hasta" value="{{ $hasta->toDateString() }}" @class(['form-control', 'is-invalid' => $errors->has('hasta')])>
                @error('hasta') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </div>
        </div>
        <fieldset class="mt-3" data-reporte="{{ implode(' ', \App\Services\ReporteService::TIPOS_CON_PACIENTE) }}"
                  @if (! in_array($tipo, \App\Services\ReporteService::TIPOS_CON_PACIENTE, true)) hidden disabled @endif>
            <div class="col-md-6 col-xl-4">
                @include('partials.buscar-paciente', ['id' => 'buscar-reporte', 'buscar' => $filtros['buscar'] ?? ''])
            </div>
        </fieldset>
        <fieldset class="mt-3" data-reporte="citas" @if ($tipo !== 'citas') hidden disabled @endif>
            <div class="row g-2">
                <div class="col-6 col-xl-3">
                    <label for="estado-cita" class="form-label">Estado de cita</label>
                    <select id="estado-cita" name="estado_cita" class="form-select">
                        <option value="">Todos</option>
                        @foreach (\App\Models\Cita::ETIQUETAS as $estado => $etiqueta)
                            <option value="{{ $estado }}" @selected(($filtros['estado_cita'] ?? null) === $estado)>{{ $etiqueta }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-xl-3">
                    <label for="sucursal-reporte" class="form-label">Sucursal</label>
                    <select id="sucursal-reporte" name="sucursal_id" class="form-select">
                        <option value="">Todas</option>
                        @foreach ($sucursales as $sucursal)
                            <option value="{{ $sucursal->id }}" @selected((int) ($filtros['sucursal_id'] ?? 0) === $sucursal->id)>{{ $sucursal->nombre }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-xl-3">
                    <label for="doctor-reporte" class="form-label">Profesional</label>
                    <select id="doctor-reporte" name="doctor_id" class="form-select">
                        <option value="">Todos</option>
                        @foreach ($doctores as $doctor)
                            <option value="{{ $doctor->id }}" @selected((int) ($filtros['doctor_id'] ?? 0) === $doctor->id)>{{ $doctor->nombre }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-xl-3">
                    <label for="box-reporte" class="form-label">Box</label>
                    <select id="box-reporte" name="box_id" class="form-select">
                        <option value="">Todos</option>
                        @foreach ($boxes as $box)
                            <option value="{{ $box->id }}" @selected((int) ($filtros['box_id'] ?? 0) === $box->id)>{{ $box->nombre }} · {{ $box->sucursal->nombre }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
        </fieldset>
        <fieldset class="mt-3" data-reporte="saldos" @if ($tipo !== 'saldos') hidden disabled @endif>
            <div class="d-flex flex-wrap align-items-end gap-2">
                <div>
                    <label for="antiguedad" class="form-label">Antigüedad del saldo</label>
                    <select id="antiguedad" name="antiguedad" class="form-select">
                        <option value="">Todos los tramos</option>
                        @foreach (\App\Services\ReporteService::FILTROS_SALDO as $tramo => $etiqueta)
                            <option value="{{ $tramo }}" @selected(($filtros['antiguedad'] ?? null) === $tramo)>{{ $etiqueta }}</option>
                        @endforeach
                    </select>
                </div>
                <a href="{{ route('reportes.index', ['tipo' => 'saldos']) }}" class="btn btn-outline-secondary">Todos los saldos</a>
            </div>
        </fieldset>
        @if (isset($tipos['tratamientos']))
            <fieldset class="mt-3" data-reporte="tratamientos" @if ($tipo !== 'tratamientos') hidden disabled @endif>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <div class="form-check">
                        <input type="checkbox" class="form-check-input" name="sin_proxima_cita" value="1" id="sin-proxima-cita" @checked(isset($filtros['sin_proxima_cita']))>
                        <label for="sin-proxima-cita" class="form-check-label">Solo tratamientos pendientes sin próxima cita</label>
                    </div>
                    <a href="{{ route('reportes.index', ['tipo' => 'tratamientos', 'sin_proxima_cita' => $filtros['sin_proxima_cita'] ?? null]) }}" class="btn btn-outline-secondary">Todo el historial</a>
                </div>
            </fieldset>
        @endif
        <fieldset class="mt-3" data-reporte="ventas" @if ($tipo !== 'ventas') hidden disabled @endif>
            <div class="form-check">
                <input type="checkbox" class="form-check-input" name="solo_vigentes" value="1" id="solo-vigentes" @checked(isset($filtros['solo_vigentes']))>
                <label for="solo-vigentes" class="form-check-label">Solo pagos vigentes</label>
            </div>
        </fieldset>
        <div class="mt-3">
            <button type="submit" class="btn btn-primary"><i class="bi bi-play-fill"></i> Generar</button>
        </div>
        @foreach (['tipo', 'estado_cita', 'sucursal_id', 'doctor_id', 'box_id', 'antiguedad', 'sin_proxima_cita', 'solo_vigentes'] as $campo)
            @error($campo) <div class="small text-danger mt-2">{{ $message }}</div> @enderror
        @endforeach
    </form>

    <div class="panel" id="resultado-reporte">
        <h2><i class="bi bi-table"></i> {{ $reporte['titulo'] }} · {{ $desde->format('d/m/Y') }} al {{ $hasta->format('d/m/Y') }}</h2>
        @error('seguimiento') <p class="alert alert-warning" role="alert">{{ $message }}</p> @enderror
        @include('reportes.resumen')
        <div class="tabla-contenedor">
            @include('reportes.tabla', ['enlacesActivos' => true, 'filas' => $filasPagina])
        </div>
        @if ($filasPagina->hasPages())
            <div class="mt-3">{{ $filasPagina->links() }}</div>
        @endif
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/reportes.js') }}" defer></script>
@endpush
