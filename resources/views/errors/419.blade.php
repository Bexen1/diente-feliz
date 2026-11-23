@extends('errors.plantilla')
@section('codigo', '419')
@section('titulo', 'La sesión expiró')
@section('mensaje', 'El formulario caducó o no tiene un token válido. Vuelva a cargar la página e inténtelo de nuevo.')
@guest
    @section('accion')
        <a href="{{ route('login') }}" class="btn btn-primary"><i class="bi bi-box-arrow-in-right"></i> Iniciar sesión</a>
    @endsection
@endguest
