@extends('layouts.app')

@section('titulo', 'Detalle de cita')

@section('contenido')
    <div class="titulo-pagina">
        <h1>Detalle de cita</h1>
        <div class="d-flex flex-wrap gap-2">
            @php($usuario = auth()->user())
            @if ($usuario->veTodaLaAgenda() && in_array($cita->estado, \App\Models\Cita::ESTADOS_VIGENTES, true) && $cita->hora_inicio->gt(today()->endOfDay())
                && ($usuario->esAdministrador() || $usuario->sucursal_clinica_id === null || $usuario->sucursal_clinica_id === $cita->box->sucursal_id))
                <a href="{{ route('lista-espera.create', ['cita_a_adelantar_id' => $cita->id]) }}" class="btn btn-outline-primary">Buscar cupo anterior</a>
            @endif
            <a href="{{ $volverAgenda }}" class="btn btn-outline-primary">
                <i class="bi bi-arrow-left"></i> Volver a la agenda
            </a>
        </div>
    </div>

    <div class="panel">
        @include('citas.detalle')
    </div>
@endsection
