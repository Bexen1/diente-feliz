@extends('layouts.app')

@section('titulo', 'Mi perfil')

@section('contenido')
    <div class="titulo-pagina">
        <h1>Mi perfil</h1>
    </div>

    @if (auth()->user()->debe_cambiar_password && ! session('error'))
        <div class="alert alert-warning align-items-center" style="max-width: 640px;">
            <i class="bi bi-key-fill"></i><span>Su contraseña fue asignada por el Administrador. Cámbiela para continuar.</span>
        </div>
    @endif

    <form method="POST" action="{{ route('perfil.update') }}" class="panel" style="max-width: 640px;">
        @csrf
        @method('PUT')

        <p class="mb-1"><strong>{{ auth()->user()->nombre }}</strong> · {{ auth()->user()->email }}</p>
        <p class="text-body-secondary small">Rol: {{ auth()->user()->rol->nombre }}</p>

        <h2 class="h5 mt-3">Cambiar contraseña</h2>
        @include('partials.campo', ['nombre' => 'password_actual', 'etiqueta' => 'Contraseña actual', 'tipo' => 'password'])
        @include('partials.campo', ['nombre' => 'password', 'etiqueta' => 'Nueva contraseña', 'tipo' => 'password'])
        @include('partials.campo', ['nombre' => 'password_confirmation', 'etiqueta' => 'Repetir nueva contraseña', 'tipo' => 'password'])

        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> Guardar</button>
    </form>

    <form method="POST" action="{{ route('perfil.tema') }}" class="panel mt-3" style="max-width: 640px;">
        @csrf
        @method('PUT')

        <h2>Apariencia</h2>
        <label for="tema" class="form-label">Tema</label>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <select name="tema" id="tema" class="form-select w-auto">
                @foreach (\App\Models\Usuario::TEMAS as $valor => $etiqueta)
                    <option value="{{ $valor }}" @selected(auth()->user()->tema === $valor)>{{ $etiqueta }}</option>
                @endforeach
            </select>
            <button type="submit" class="btn btn-outline-primary">Guardar tema</button>
        </div>
        @error('tema') <div class="text-danger small mt-1">{{ $message }}</div> @enderror
    </form>
@endsection
