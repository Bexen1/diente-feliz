@extends('layouts.app')

@section('titulo', 'Seguimiento de pacientes')

@section('contenido')
    <div class="titulo-pagina">
        <div>
            <h1>Seguimiento de pacientes</h1>
            <p class="text-body-secondary mb-0">Pacientes con sesiones pendientes y sin próxima cita.</p>
        </div>
        <a href="{{ route('pacientes.index') }}" class="btn btn-outline-primary">Pacientes</a>
    </div>
    <nav class="d-flex flex-wrap gap-2 mb-3" aria-label="Estado de seguimiento">
        @foreach (['pendientes' => 'Por contactar', 'mis-seguimientos' => 'Mis seguimientos', 'contactados' => 'Contactados', 'todos' => 'Todos'] as $clave => $etiqueta)
            <a href="{{ route('seguimiento.index', ['estado' => $clave, 'buscar' => $buscar !== '' ? $buscar : null]) }}" class="btn btn-sm {{ $estado === $clave ? 'btn-primary' : 'btn-outline-primary' }}"
               @if ($estado === $clave) aria-current="page" @endif>{{ $etiqueta }}</a>
        @endforeach
    </nav>
    <form method="GET" action="{{ route('seguimiento.index') }}" class="panel mb-3 d-flex flex-wrap gap-2 align-items-end">
        <input type="hidden" name="estado" value="{{ $estado }}">
        <div>@include('partials.buscar-paciente', ['id' => 'buscar-seguimiento'])</div>
        <button class="btn btn-outline-primary" type="submit">Buscar</button>
        @if ($buscar !== '')
            <a class="btn btn-outline-secondary" href="{{ route('seguimiento.index', ['estado' => $estado]) }}">Limpiar</a>
        @endif
    </form>
    @error('seguimiento') <p class="alert alert-warning" role="alert">{{ $message }}</p> @enderror
    <div class="panel">
        @forelse ($pacientes as $paciente)
            <section class="py-2 @unless ($loop->last) border-bottom @endunless">
                <h2 class="h6 mb-1">{{ $paciente->nombre }} <span class="mono small text-body-secondary">{{ $paciente->rut }}</span></h2>
                @include('reportes.acciones-seguimiento')
            </section>
        @empty
            <p class="mb-0 text-body-secondary">{{ $buscar !== '' ? 'No hay pacientes que coincidan con la búsqueda.' : 'No hay pacientes en este estado de seguimiento.' }}</p>
        @endforelse
        @if ($pacientes->hasPages())
            <div class="mt-3">{{ $pacientes->links() }}</div>
        @endif
    </div>
@endsection
