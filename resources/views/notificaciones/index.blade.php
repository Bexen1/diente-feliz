@extends('layouts.app')

@section('titulo', 'Notificaciones')

@section('contenido')
    <div class="titulo-pagina"><h1>Notificaciones</h1></div>
    <div class="panel">
        @forelse ($notificaciones as $evento)
            @php($titulo = match ($evento->accion) {
                'cancelar' => 'Cita cancelada',
                'reagendar' => 'Cita reagendada',
                default => 'Cita confirmada',
            })
            <form method="POST" action="{{ route('notificaciones.abrir', $evento) }}" class="mb-0">
                @csrf
                <button type="submit" @class(['fila-lista w-100 text-start btn', 'bg-primary-subtle' => ! $evento->leida_en])>
                    <span>
                        <strong>{{ $titulo }}</strong> · {{ $evento->cita?->paciente?->nombre }}
                        <small class="d-block text-body-secondary">{{ $evento->created_at?->format('d/m/Y H:i') }}</small>
                    </span>
                    <span @class(['badge', 'bg-secondary-subtle text-secondary-emphasis' => $evento->leida_en, 'text-bg-primary' => ! $evento->leida_en])>
                        {{ $evento->leida_en ? 'Leída' : 'Pendiente' }}
                    </span>
                </button>
            </form>
        @empty
            <p class="text-body-secondary mb-0">No hay notificaciones de citas.</p>
        @endforelse
    </div>
    <div class="mt-3">{{ $notificaciones->links() }}</div>
@endsection
