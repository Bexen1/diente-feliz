@extends('layouts.app')

@section('titulo', 'Inicio')

@section('contenido')
    @php
        $usuario = auth()->user();
        $hora = now()->hour;
        $saludo = $hora < 12 ? 'Buenos días' : ($hora < 20 ? 'Buenas tardes' : 'Buenas noches');
    @endphp

    <div class="titulo-pagina">
        <div>
            <h1>{{ $saludo }}, {{ $usuario->nombre }}</h1>
            <small>{{ ucfirst(now()->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY')) }}</small>
        </div>
        @if (Route::has('citas.index'))
            <a href="{{ route('citas.index') }}" class="btn btn-primary"><i class="bi bi-calendar-plus"></i> Ir a la agenda</a>
        @endif
    </div>

    <div class="alertas-inicio">
        @if ($alertas['pendientesCierre']->isNotEmpty())
            @component('partials.alerta-inicio', ['titulo' => 'Citas pendientes de cierre', 'total' => $alertas['pendientesCierre']->count(), 'icono' => 'bi-hourglass-bottom', 'color' => 'text-warning-emphasis'])
                @foreach ($alertas['pendientesCierre']->take(8) as $cita)
                    <div class="fila-lista">
                        <span>
                            <span class="mono fw-bold">{{ $cita->hora_inicio->format('d/m H:i') }}</span> · {{ $cita->paciente->nombre }}
                            <small class="text-body-secondary">· {{ $cita->doctor->nombre }}</small>
                        </span>
                        <a href="{{ route('citas.show', $cita) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-calendar3"></i> Gestionar cita</a>
                    </div>
                @endforeach
            @endcomponent
        @endif

        @component('partials.alerta-inicio', ['titulo' => 'Citas de hoy', 'total' => $alertas['citasHoy']->count(), 'icono' => 'bi-calendar-check', 'color' => 'text-primary-emphasis'])
            @forelse ($alertas['citasHoy'] as $cita)
                <div class="fila-lista">
                    <a href="{{ route('citas.show', $cita) }}"><span class="mono fw-bold">{{ $cita->hora_inicio->format('H:i') }}</span> · {{ $cita->paciente->nombre }}</a>
                    <small class="text-body-secondary">{{ $cita->doctor->nombre }} · {{ $cita->box->nombre }}</small>
                </div>
            @empty
                <p class="vacio"><i class="bi bi-cup-hot"></i> No hay citas para hoy.</p>
            @endforelse
        @endcomponent

        @isset($alertas['sinConfirmar'])
            @component('partials.alerta-inicio', ['titulo' => 'Citas de mañana sin confirmar', 'total' => $alertas['sinConfirmar']->count(), 'icono' => 'bi-telephone-outbound', 'color' => 'text-warning-emphasis'])
                @forelse ($alertas['sinConfirmar'] as $cita)
                    <div class="fila-lista">
                        <a href="{{ route('citas.show', $cita) }}"><span class="mono fw-bold">{{ $cita->hora_inicio->format('H:i') }}</span> · {{ $cita->paciente->nombre }}</a>
                        <small class="mono text-body-secondary"><i class="bi bi-telephone"></i> {{ $cita->paciente->telefono }}</small>
                    </div>
                @empty
                    <p class="vacio"><i class="bi bi-check-circle"></i> Todas las citas de mañana están confirmadas.</p>
                @endforelse
            @endcomponent
        @endisset

        @isset($alertas['saldosPendientes'])
            @component('partials.alerta-inicio', ['titulo' => 'Presupuestos aceptados con saldo pendiente', 'total' => $alertas['saldosPendientes']->count(), 'icono' => 'bi-cash-coin', 'color' => 'text-danger-emphasis'])
                @forelse ($alertas['saldosPendientes'] as $presupuesto)
                    <div class="fila-lista">
                        <a href="{{ route('presupuestos.show', $presupuesto) }}">{{ $presupuesto->paciente->nombre }}</a>
                        <span class="mono fw-bold">Saldo ${{ number_format($presupuesto->total_calculado - $presupuesto->pagado, 0, ',', '.') }}</span>
                    </div>
                @empty
                    <p class="vacio"><i class="bi bi-check-circle"></i> No hay saldos pendientes.</p>
                @endforelse
            @endcomponent
        @endisset
    </div>
@endsection
