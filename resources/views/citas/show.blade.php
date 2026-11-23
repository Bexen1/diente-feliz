@extends('layouts.app')

@section('titulo', 'Detalle de cita')

@section('contenido')
    <div class="titulo-pagina">
        <h1>Detalle de cita</h1>
        <a href="{{ route('citas.index', ['fecha' => $cita->hora_inicio->toDateString()]) }}" class="btn btn-outline-primary">
            <i class="bi bi-arrow-left"></i> Volver a la agenda
        </a>
    </div>

    <div class="panel">
        @include('citas.detalle')
    </div>
@endsection
