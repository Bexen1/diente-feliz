@extends('layouts.app')

@section('titulo', $paciente->nombre)

@section('contenido')
    @php($usuario = auth()->user())

    <div class="titulo-pagina">
        <div>
            <h1>{{ $paciente->nombre }}</h1>
            <small class="text-body-secondary mono">{{ $paciente->rut }}</small>
            @unless ($paciente->activo) <span class="badge text-bg-secondary ms-2">Inactivo</span> @endunless
            @if ($inasistencias >= 2)
                <span class="badge bg-warning-subtle text-warning-emphasis ms-2"><i class="bi bi-person-x"></i> {{ $inasistencias }} inasistencias</span>
            @endif
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @can('verFicha', $paciente)
                <a href="{{ route('fichas.show', $paciente) }}" class="btn btn-primary"><i class="bi bi-clipboard2-pulse"></i> Ficha clínica</a>
                <a href="{{ route('fichas.show', $paciente) }}#historial-ficha" class="btn btn-outline-primary"><i class="bi bi-clock-history"></i> Historial de ficha</a>
            @endcan
            @if ($usuario->puede('presupuestos.gestionar'))
                <a href="{{ route('presupuestos.create', ['paciente_id' => $paciente->id]) }}" class="btn btn-outline-primary"><i class="bi bi-receipt"></i> Nuevo presupuesto</a>
            @endif
            @if ($paciente->activo)
                <a href="{{ route('citas.index', ['rut' => $paciente->rut]) }}#form-cita" class="btn btn-outline-primary"><i class="bi bi-calendar-plus"></i> Agendar cita</a>
                @if ($usuario->veTodaLaAgenda())
                    <a href="{{ route('lista-espera.create', ['paciente_id' => $paciente->id]) }}" class="btn btn-outline-primary">Agregar a lista de espera</a>
                @endif
            @endif
            <a href="{{ route('pacientes.edit', $paciente) }}" class="btn btn-outline-primary"><i class="bi bi-pencil"></i> Editar</a>
        </div>
    </div>

    <section class="panel d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3" aria-labelledby="paciente-proxima">
        <div>
            <h2 id="paciente-proxima" class="panel-titulo mb-1"><i class="bi bi-calendar-event"></i> Próxima cita</h2>
            @if ($proximaCita)
                <span class="mono">{{ $proximaCita->hora_inicio->format('d/m/Y H:i') }}</span>
                <span class="text-body-secondary">· {{ $proximaCita->doctor->nombre }} · {{ $proximaCita->box->nombre }}</span>
                @include('partials.estado-cita', ['estado' => $proximaCita->estado])
            @else
                <p class="text-body-secondary mb-0">Sin próximas citas.</p>
            @endif
        </div>
        @if ($proximaCita)
            <a href="{{ route('citas.show', $proximaCita) }}" class="btn btn-sm btn-outline-primary">Ver próxima cita</a>
        @endif
    </section>

    <div class="row g-3">
        <div class="col-lg-6">
            <div class="panel h-100">
                <h2><i class="bi bi-person-vcard"></i> Datos</h2>
                <dl class="row mb-0">
                    <dt class="col-sm-5">Fecha de nacimiento</dt>
                    <dd class="col-sm-7">{{ $paciente->fecha_nacimiento?->format('d/m/Y') ?? '—' }}
                        @if ($paciente->fecha_nacimiento) ({{ $paciente->fecha_nacimiento->age }} años) @endif</dd>
                    <dt class="col-sm-5">Teléfono</dt><dd class="col-sm-7 mono">{{ $paciente->telefono }}</dd>
                    <dt class="col-sm-5">Correo</dt><dd class="col-sm-7">{{ $paciente->email ?? '—' }}</dd>
                    <dt class="col-sm-5">Dirección</dt><dd class="col-sm-7">{{ $paciente->direccion ?? '—' }}</dd>
                    <dt class="col-sm-5">Contacto de emergencia</dt>
                    <dd class="col-sm-7">{{ $paciente->contacto_emergencia_nombre ?? '—' }}
                        <span class="mono">{{ $paciente->contacto_emergencia_telefono }}</span></dd>
                    <dt class="col-sm-5">Convenio</dt>
                    <dd class="col-sm-7">{{ $paciente->convenio?->institucion ?? 'Particular' }}</dd>
                </dl>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="panel h-100">
                <h2><i class="bi bi-heart-pulse"></i> Antecedentes de salud</h2>
                @can('antecedentes', $paciente)
                    <dl class="row mb-0">
                        <dt class="col-sm-4">Alergias</dt><dd class="col-sm-8">{{ $paciente->alergias ?: 'Sin registro' }}</dd>
                        <dt class="col-sm-4">Patologías base</dt><dd class="col-sm-8">{{ $paciente->patologias ?: 'Sin registro' }}</dd>
                        <dt class="col-sm-4">Medicamentos</dt><dd class="col-sm-8">{{ $paciente->medicamentos ?: 'Sin registro' }}</dd>
                    </dl>
                @else
                    <p class="text-body-secondary mb-0">Información restringida al personal clínico.</p>
                @endcan
            </div>
        </div>

        <div class="col-lg-7 historial-con-detalle historial-citas-paciente" data-historial-detalle>
            <div id="historial-citas" class="panel tabla-contenedor" data-lista-detalle>
                <h2><i class="bi bi-clock-history"></i> Historial de citas</h2>
                <form method="GET" action="{{ route('pacientes.show', $paciente) }}#historial-citas" class="row g-2 align-items-end mb-3">
                    <div class="col-12 col-sm">
                        <label for="historial-estado" class="form-label">Estado</label>
                        <select name="estado" id="historial-estado" class="form-select form-select-sm">
                            <option value="">Todos</option>
                            @foreach (\App\Models\Cita::ETIQUETAS as $estado => $etiqueta)
                                <option value="{{ $estado }}" @selected(($filtros['estado'] ?? null) === $estado)>{{ $etiqueta }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6 col-sm">
                        <label for="historial-desde" class="form-label">Desde</label>
                        <input type="date" id="historial-desde" name="desde" value="{{ old('desde', $filtros['desde'] ?? '') }}" class="form-control form-control-sm">
                    </div>
                    <div class="col-6 col-sm">
                        <label for="historial-hasta" class="form-label">Hasta</label>
                        <input type="date" id="historial-hasta" name="hasta" value="{{ old('hasta', $filtros['hasta'] ?? '') }}" class="form-control form-control-sm">
                    </div>
                    <div class="col-12 d-flex gap-2">
                        <button type="submit" class="btn btn-sm btn-outline-primary">Filtrar</button>
                        @if (array_filter($filtros))
                            <a href="{{ route('pacientes.show', $paciente) }}#historial-citas" class="btn btn-sm btn-outline-secondary">Limpiar</a>
                        @endif
                    </div>
                    @foreach (['estado', 'desde', 'hasta'] as $campo)
                        @error($campo) <div class="col-12 text-danger small">{{ $message }}</div> @enderror
                    @endforeach
                </form>
                <table class="table table-sm align-middle mb-0">
                    <thead><tr><th>Fecha</th><th>Doctor</th><th>Box</th><th>Estado</th></tr></thead>
                    <tbody>
                    @forelse ($historial as $cita)
                        <tr @can('ver', $cita) data-detalle-fila @endcan>
                            <td class="mono">
                                @can('ver', $cita)
                                    <a href="{{ route('citas.show', $cita) }}" data-abrir-detalle aria-controls="panel-cita">
                                        {{ $cita->hora_inicio->format('d/m/Y H:i') }}
                                    </a>
                                @else
                                    {{ $cita->hora_inicio->format('d/m/Y H:i') }}
                                @endcan
                            </td>
                            <td>{{ $cita->doctor->nombre }}</td>
                            <td>{{ $cita->box->nombre }}</td>
                            <td>@include('partials.estado-cita', ['estado' => $cita->estado])</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-body-secondary">{{ array_filter($filtros) ? 'No hay citas que coincidan con los filtros.' : 'Sin citas registradas.' }}</td></tr>
                    @endforelse
                    </tbody>
                </table>
                @if ($historial->hasPages())
                    <div class="mt-3">{{ $historial->links() }}</div>
                @endif
            </div>
            @include('partials.panel-detalle', ['panelId' => 'panel-cita', 'panelTitulo' => 'Detalle de cita'])
        </div>

        @if ($usuario->puede('presupuestos.ver', 'presupuestos.gestionar', 'pagos.registrar'))
            <div class="col-lg-5">
                <div class="panel tabla-contenedor">
                    <h2><i class="bi bi-receipt"></i> Presupuestos</h2>
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr><th>Fecha</th><th>Estado</th><th class="text-end">Total</th></tr></thead>
                        <tbody>
                        @forelse ($paciente->presupuestos as $presupuesto)
                            <tr>
                                <td>
                                    @if (Route::has('presupuestos.show'))
                                        <a href="{{ route('presupuestos.show', $presupuesto) }}">{{ $presupuesto->created_at->format('d/m/Y') }}</a>
                                    @else
                                        {{ $presupuesto->created_at->format('d/m/Y') }}
                                    @endif
                                </td>
                                <td>{{ ucfirst($presupuesto->estado) }}</td>
                                <td class="text-end mono">@pesos($presupuesto->total_calculado)</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="text-body-secondary">Sin presupuestos.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/panel-detalle.js') }}"></script>
@endpush
