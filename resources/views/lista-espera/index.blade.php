@extends('layouts.app')

@section('titulo', 'Lista de espera')

@section('contenido')
    <div class="titulo-pagina">
        <div>
            <h1>Lista de espera</h1>
            <p class="text-body-secondary mb-0">Pacientes disponibles para aprovechar un cupo liberado.</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-outline-primary" href="{{ route('citas.index') }}">Ver Agenda</a>
            <a class="btn btn-primary" href="{{ route('lista-espera.create') }}"><i class="bi bi-plus-lg" aria-hidden="true"></i> Agregar paciente</a>
        </div>
    </div>

    <nav class="d-flex flex-wrap gap-2 mb-3" aria-label="Estado de la solicitud">
        @foreach (\App\Models\SolicitudListaEspera::ESTADOS as $clave => $nombre)
            <a href="{{ route('lista-espera.index', ['estado' => $clave, 'buscar' => $buscar !== '' ? $buscar : null]) }}"
               @class(['btn btn-sm', 'btn-primary' => $estado === $clave, 'btn-outline-primary' => $estado !== $clave])
               @if ($estado === $clave) aria-current="page" @endif>{{ $nombre }}</a>
        @endforeach
    </nav>
    <form method="GET" action="{{ route('lista-espera.index') }}" class="panel mb-3 d-flex flex-wrap gap-2 align-items-end">
        <input type="hidden" name="estado" value="{{ $estado }}">
        <div>@include('partials.buscar-paciente', ['id' => 'buscar-lista-espera'])</div>
        <button class="btn btn-outline-primary" type="submit">Buscar</button>
        @if ($buscar !== '')
            <a class="btn btn-outline-secondary" href="{{ route('lista-espera.index', ['estado' => $estado]) }}">Limpiar</a>
        @endif
    </form>

    <div class="panel">
        @forelse ($solicitudes as $solicitud)
            <article @class(['py-2 d-flex flex-wrap justify-content-between align-items-center gap-2', 'border-bottom' => ! $loop->last])>
                <div>
                    <h2 class="h6 mb-1"><a href="{{ route('pacientes.show', $solicitud->paciente) }}">{{ $solicitud->paciente->nombre }}</a>
                        <span class="mono small text-body-secondary">{{ $solicitud->paciente->rut }}</span>
                    </h2>
                    <p class="small mb-1">
                        {{ $solicitud->sucursal?->nombre ?? 'Cualquier sucursal' }} · {{ $solicitud->doctor?->nombre ?? 'Cualquier profesional' }}
                    </p>
                    <p class="small text-body-secondary mb-0">
                        {{ $solicitud->dias ? implode(', ', array_map(fn ($dia) => \App\Models\Horario::DIAS[$dia], $solicitud->dias)) : 'Cualquier día' }}
                        · {{ $solicitud->desde ? substr($solicitud->desde, 0, 5).' a '.substr($solicitud->hasta, 0, 5) : 'Cualquier horario' }}
                        · Inscripción {{ $solicitud->created_at->format('d/m/Y') }}
                        @if ($solicitud->fecha_preferida) · Para el {{ $solicitud->fecha_preferida->format('d/m/Y') }} @endif
                    </p>
                </div>
                @php($usuario = auth()->user())
                @php($cita = $solicitud->cita ?? $solicitud->citaAAdelantar)
                @if ($solicitud->estado === 'reservada' && $cita)
                    <a class="btn btn-sm btn-outline-primary" href="{{ route('citas.show', $cita) }}">Ver cita</a>
                @elseif ($solicitud->estado === 'pendiente' && ($usuario->esAdministrador() || $usuario->sucursal_clinica_id === null || $usuario->sucursal_clinica_id === $solicitud->sucursal_id))
                    <div class="d-flex flex-wrap gap-2">
                        @if ($cita)
                            <a class="btn btn-sm btn-outline-primary" href="{{ route('citas.show', $cita) }}">Cita actual · {{ $cita->hora_inicio->format('d/m H:i') }}</a>
                        @endif
                        <a class="btn btn-sm btn-outline-primary" href="{{ route('lista-espera.edit', $solicitud) }}">Editar preferencias</a>
                        <form method="POST" action="{{ route('lista-espera.destroy', $solicitud) }}">
                            @csrf
                            @method('DELETE')
                            <button class="btn btn-sm btn-outline-secondary" type="submit">Retirar solicitud</button>
                        </form>
                    </div>
                @endif
            </article>
        @empty
            <p class="text-body-secondary mb-0">{{ $buscar !== '' ? 'No hay solicitudes que coincidan con la búsqueda.' : 'No hay solicitudes en este estado.' }}</p>
        @endforelse
        @if ($solicitudes->hasPages())
            <div class="mt-3">{{ $solicitudes->links() }}</div>
        @endif
    </div>
@endsection
