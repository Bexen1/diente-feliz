@extends('layouts.app')

@section('titulo', 'Atención · '.$paciente->nombre)

@section('contenido')
    <div class="titulo-pagina">
        <div>
            <h1>Atención del {{ $evolucion->fecha->format('d/m/Y') }}</h1>
            <small class="text-body-secondary">{{ $paciente->nombre }} · <span class="mono">{{ $paciente->rut }}</span></small>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @php($citaVinculada = $evolucion->cita_id ? $citas->first() : null)
            @if ($contextoAgenda && $citaVinculada)
                @can('ver', $citaVinculada)
                    <a href="{{ route('citas.show', ['cita' => $citaVinculada, 'agenda' => $contextoAgenda]) }}" class="btn btn-outline-primary"><i class="bi bi-calendar3"></i> Volver a la cita</a>
                @endcan
            @endif
            @if ($anterior)
                <a href="{{ route('atenciones.show', $anterior) }}" class="btn btn-outline-secondary"><i class="bi bi-chevron-left"></i> Anterior</a>
            @endif
            @if ($siguiente)
                <a href="{{ route('atenciones.show', $siguiente) }}" class="btn btn-outline-secondary">Siguiente <i class="bi bi-chevron-right"></i></a>
            @endif
            <a href="{{ route('fichas.show', $paciente) }}" class="btn btn-outline-primary"><i class="bi bi-arrow-left"></i> Volver a la ficha</a>
        </div>
    </div>

    @include('fichas.atencion-detalle')
@endsection
