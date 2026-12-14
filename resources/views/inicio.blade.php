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

    <section class="panel inicio-proxima mb-3" aria-labelledby="inicio-proxima-titulo">
        <span class="inicio-proxima-icono"><i class="bi bi-calendar-event" aria-hidden="true"></i></span>
        <div class="inicio-proxima-datos">
            <h2 id="inicio-proxima-titulo">Próxima cita</h2>
            @if ($proximaCita)
                <div class="inicio-proxima-paciente">{{ $proximaCita->paciente->nombre }}</div>
                <div class="small text-body-secondary">
                    <time class="mono" datetime="{{ $proximaCita->hora_inicio->toIso8601String() }}">
                        {{ $proximaCita->hora_inicio->isToday() ? 'Hoy' : $proximaCita->hora_inicio->format('d/m/Y') }}
                        · {{ $proximaCita->hora_inicio->format('H:i') }}
                    </time>
                    · {{ $proximaCita->doctor->nombre }}
                </div>
            @else
                <p class="text-body-secondary mb-0">No hay próximas citas en tu agenda.</p>
            @endif
        </div>
        @if ($proximaCita)
            <a href="{{ route('citas.show', $proximaCita) }}" class="btn btn-sm btn-outline-primary">
                Ver cita <i class="bi bi-arrow-right" aria-hidden="true"></i>
            </a>
        @endif
    </section>

    @php
        $grupos = collect([
            'pendientesCierre' => ['Citas pendientes de cierre', 'bi-hourglass-bottom', 'text-warning-emphasis'],
            'sinConfirmar' => ['Citas de mañana sin confirmar', 'bi-telephone-outbound', 'text-warning-emphasis'],
            'citasHoy' => ['Citas de hoy', 'bi-calendar-check', 'text-primary-emphasis'],
            'saldosPendientes' => ['Presupuestos aceptados con saldo pendiente', 'bi-cash-coin', 'text-danger-emphasis'],
        ])->filter(fn ($grupo, $clave) => isset($alertas[$clave]) && ($clave !== 'pendientesCierre' || $alertas[$clave]->isNotEmpty()))
            ->sortBy(fn ($grupo, $clave) => $alertas[$clave]->isEmpty());
    @endphp

    <div class="alertas-inicio">
        @foreach ($grupos as $clave => [$titulo, $icono, $color])
            @component('partials.alerta-inicio', ['titulo' => $titulo, 'total' => $alertas[$clave]->count(), 'icono' => $icono, 'color' => $color, 'urgente' => $clave === 'pendientesCierre'])
                @switch($clave)
                    @case('pendientesCierre')
                        @foreach ($alertas[$clave] as $cita)
                            <div class="fila-lista flex-wrap">
                                <span>
                                    <span class="mono fw-bold">{{ $cita->hora_inicio->format('d/m H:i') }}</span> · {{ $cita->paciente->nombre }}
                                    <small class="text-body-secondary">· {{ $cita->doctor->nombre }}</small>
                                </span>
                                <a href="{{ route('citas.show', $cita) }}" class="btn btn-sm btn-outline-primary">Gestionar cita</a>
                            </div>
                        @endforeach
                        @break
                    @case('sinConfirmar')
                    @case('citasHoy')
                        @forelse ($alertas[$clave] as $cita)
                            <div class="fila-lista flex-wrap">
                                <a href="{{ route('citas.show', $cita) }}"><span class="mono fw-bold">{{ $cita->hora_inicio->format('H:i') }}</span> · {{ $cita->paciente->nombre }}</a>
                                @if ($clave === 'sinConfirmar')
                                    <small class="mono text-body-secondary"><i class="bi bi-telephone" aria-hidden="true"></i> {{ $cita->paciente->telefono }}</small>
                                @else
                                    <small class="text-body-secondary">{{ $cita->doctor->nombre }} · {{ $cita->box->nombre }}</small>
                                @endif
                            </div>
                        @empty
                            <p class="vacio">{{ $clave === 'sinConfirmar' ? 'No hay citas de mañana pendientes de confirmar.' : 'No hay citas para hoy.' }}</p>
                        @endforelse
                        @break
                    @case('saldosPendientes')
                        @forelse ($alertas[$clave] as $presupuesto)
                            <div class="fila-lista flex-wrap">
                                <a href="{{ route('presupuestos.show', $presupuesto) }}">{{ $presupuesto->paciente->nombre }}</a>
                                <span class="mono fw-bold">Saldo @pesos($presupuesto->total_calculado - $presupuesto->pagado)</span>
                            </div>
                        @empty
                            <p class="vacio">No hay saldos pendientes.</p>
                        @endforelse
                        @break
                @endswitch
            @endcomponent
        @endforeach
    </div>
@endsection
