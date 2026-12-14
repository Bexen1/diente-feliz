@extends('layouts.app')

@use('Carbon\Carbon')

@section('titulo', 'Notificaciones')

@section('contenido')
    <div class="titulo-pagina">
        <h1>Notificaciones</h1>
        @if ($hayNoLeidas)
            <form method="POST" action="{{ route('notificaciones.marcar-leidas', $filtros) }}">
                @csrf
                <button class="btn btn-sm btn-outline-primary" type="submit"><i class="bi bi-check2-all" aria-hidden="true"></i> Marcar todas como leídas</button>
            </form>
        @endif
    </div>

    <div class="d-flex flex-wrap gap-2 justify-content-between align-items-center mb-3">
        <nav class="btn-group" aria-label="Filtrar por lectura">
            <a href="{{ route('notificaciones.index', ['tipo' => $tipo, 'buscar' => $filtros['buscar'] ?? null]) }}" @class(['btn btn-sm', 'btn-primary' => ! $soloNoLeidas, 'btn-outline-primary' => $soloNoLeidas])
               @if (! $soloNoLeidas) aria-current="page" @endif>Todas</a>
            <a href="{{ route('notificaciones.index', ['filtro' => 'no-leidas', 'tipo' => $tipo, 'buscar' => $filtros['buscar'] ?? null]) }}" @class(['btn btn-sm', 'btn-primary' => $soloNoLeidas, 'btn-outline-primary' => ! $soloNoLeidas])
               @if ($soloNoLeidas) aria-current="page" @endif>No leídas</a>
        </nav>
        <form method="GET" action="{{ route('notificaciones.index') }}" class="d-flex flex-wrap align-items-center gap-2">
            @if ($soloNoLeidas)
                <input type="hidden" name="filtro" value="no-leidas">
            @endif
            <div class="d-flex align-items-center gap-2 flex-wrap">
                @include('partials.buscar-paciente', ['id' => 'buscar-notificacion', 'claseEtiqueta' => 'small', 'claseCampo' => 'form-control form-control-sm w-auto'])
            </div>
            <label for="tipo-notificacion" class="small">Tipo</label>
            <select name="tipo" id="tipo-notificacion" class="form-select form-select-sm w-auto">
                <option value="">Todos los tipos</option>
                @foreach ($tipos as $accion => $etiqueta)
                    <option value="{{ $accion }}" @selected($tipo === $accion)>{{ $etiqueta }}</option>
                @endforeach
            </select>
            <button class="btn btn-sm btn-outline-primary" type="submit">Filtrar</button>
            @if ($buscar !== '')
                <a class="btn btn-sm btn-outline-secondary" href="{{ route('notificaciones.index', \Illuminate\Support\Arr::except($filtros, 'buscar')) }}">Limpiar búsqueda</a>
            @endif
        </form>
    </div>

    @forelse ($grupos as $fecha => $eventos)
        @php
            $tituloFecha = match ($fecha) {
                today()->toDateString() => 'Hoy',
                today()->subDay()->toDateString() => 'Ayer',
                '' => 'Fecha sin registro',
                default => ucfirst(Carbon::parse($fecha)->locale('es')->isoFormat('D [de] MMMM [de] YYYY')),
            };
        @endphp
        <section class="notificaciones-grupo" aria-labelledby="notificaciones-grupo-{{ $loop->index }}">
            <h2 id="notificaciones-grupo-{{ $loop->index }}">{{ $tituloFecha }}</h2>
            <div class="panel notificaciones-lista">
                @foreach ($eventos as $evento)
                    @php
                        [$titulo, $icono, $tono] = match ($evento->accion) {
                            'cancelar' => ['Cita cancelada', 'bi-calendar-x', 'bg-danger-subtle text-danger-emphasis'],
                            'reagendar' => ['Cita reagendada', 'bi-arrow-repeat', 'bg-warning-subtle text-warning-emphasis'],
                            default => ['Cita confirmada', 'bi-calendar-check', 'bg-success-subtle text-success-emphasis'],
                        };
                        $antes = data_get($evento->payload_cambios_json, 'antes.hora_inicio');
                        $despues = data_get($evento->payload_cambios_json, 'despues.hora_inicio');
                        $cambio = $evento->accion === 'reagendar' && is_string($antes) && is_string($despues) && $antes !== $despues
                            && Carbon::canBeCreatedFromFormat($antes, 'Y-m-d H:i')
                            && Carbon::canBeCreatedFromFormat($despues, 'Y-m-d H:i');
                        if ($cambio) {
                            $inicioAnterior = Carbon::createFromFormat('Y-m-d H:i', $antes);
                            $inicioNuevo = Carbon::createFromFormat('Y-m-d H:i', $despues);
                            $formato = $inicioAnterior->isSameDay($inicioNuevo) ? 'H:i' : 'd/m H:i';
                        }
                    @endphp
                    <form method="POST" action="{{ route('notificaciones.abrir', $evento) }}" class="notificacion-form">
                        @csrf
                        <button type="submit" @class(['notificacion-fila', 'notificacion-no-leida' => ! $evento->leida_en])>
                            <span @class(['notificacion-icono', $tono]) aria-hidden="true"><i class="bi {{ $icono }}"></i></span>
                            <span class="notificacion-contenido">
                                <strong>{{ $titulo }}</strong>
                                <span class="notificacion-secundario">
                                    {{ $evento->cita?->paciente?->nombre }}@if ($buscar !== '') · {{ $evento->cita?->paciente?->rut }} @endif
                                </span>
                                @if ($cambio)
                                    <span class="notificacion-horario mono">
                                        <span class="visually-hidden">Horario anterior </span>{{ $inicioAnterior->format($formato) }}
                                        <span aria-hidden="true">→</span>
                                        <span class="visually-hidden">Horario nuevo </span>{{ $inicioNuevo->format($formato) }}
                                    </span>
                                @endif
                            </span>
                            <span class="notificacion-meta">
                                @if ($evento->created_at)
                                    <time class="mono" datetime="{{ $evento->created_at->toIso8601String() }}">{{ $evento->created_at->format('H:i') }}</time>
                                @endif
                                @if ($evento->leida_en)
                                    <span>Leída</span>
                                @else
                                    <span class="notificacion-estado-nuevo"><span class="notificacion-punto" aria-hidden="true"></span>No leída</span>
                                @endif
                            </span>
                        </button>
                    </form>
                @endforeach
            </div>
        </section>
    @empty
        <div class="panel">
            <p class="vacio">
                <i class="bi bi-bell" aria-hidden="true"></i>
                @if ($tipo)
                    {{ $soloNoLeidas ? 'No hay notificaciones sin leer de este tipo.' : 'No hay notificaciones de este tipo.' }}
                @else
                    {{ $soloNoLeidas ? 'No hay notificaciones sin leer.' : 'No hay notificaciones de citas.' }}
                @endif
            </p>
        </div>
    @endforelse
    <div class="mt-3">{{ $notificaciones->links() }}</div>
@endsection
