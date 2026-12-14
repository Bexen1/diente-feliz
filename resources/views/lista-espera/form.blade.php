@extends('layouts.app')

@section('titulo', $solicitud->exists ? 'Editar preferencias' : 'Agregar a lista de espera')

@section('contenido')
    <div class="titulo-pagina">
        <h1>{{ $solicitud->exists ? 'Editar preferencias' : 'Agregar a lista de espera' }}</h1>
        <a class="btn btn-outline-primary" href="{{ route('lista-espera.index') }}">Volver a la lista</a>
    </div>
    <form method="POST" class="panel" action="{{ $solicitud->exists ? route('lista-espera.update', $solicitud) : route('lista-espera.store') }}">
        @csrf
        @if ($solicitud->citaAAdelantar)
            <input type="hidden" name="cita_a_adelantar_id" value="{{ $solicitud->cita_a_adelantar_id }}">
            <p class="mb-2">Cita actual: <strong>{{ $solicitud->citaAAdelantar->hora_inicio->format('d/m/Y H:i') }}</strong>. Se conserva hasta reservar un cupo anterior.</p>
        @endif
        @error('cita_a_adelantar_id') <p class="text-danger small">{{ $message }}</p> @enderror
        @if ($solicitud->exists)
            @method('PUT')
            <p><strong>{{ $solicitud->paciente->nombre }}</strong></p>
        @elseif ($solicitud->citaAAdelantar)
            <input type="hidden" name="paciente_id" value="{{ $solicitud->paciente_id }}">
            <p><strong>{{ $solicitud->paciente->nombre }}</strong></p>
            @error('paciente_id') <p class="text-danger small">{{ $message }}</p> @enderror
        @else
            <div class="mb-3">
                @include('partials.filtro-selector-paciente', ['selector' => 'paciente_id'])
                <label for="paciente_id" class="form-label">Paciente</label>
                <select id="paciente_id" name="paciente_id" class="form-select" required>
                    <option value="">Seleccionar paciente</option>
                    @foreach ($pacientes as $paciente)
                        <option value="{{ $paciente->id }}" data-nombre-paciente="{{ $paciente->nombre }}" data-rut-paciente="{{ $paciente->rut }}"
                                @selected(old('paciente_id', $solicitud->paciente_id) == $paciente->id)>
                            {{ $paciente->nombre }} · {{ $paciente->rut }}
                        </option>
                    @endforeach
                </select>
                @error('paciente_id') <p class="text-danger small mb-0">{{ $message }}</p> @enderror
            </div>
        @endif

        <div class="row g-2 mb-3">
            <div class="col-md-6">
                <label for="sucursal_id" class="form-label">Sucursal</label>
                <select id="sucursal_id" name="sucursal_id" class="form-select">
                    @unless ($sucursalFija) <option value="">Cualquier sucursal</option> @endunless
                    @foreach ($sucursales as $sucursal)
                        <option value="{{ $sucursal->id }}" @selected(old('sucursal_id', $solicitud->sucursal_id ?? $sucursalFija) == $sucursal->id)>
                            {{ $sucursal->nombre }}
                        </option>
                    @endforeach
                </select>
                @error('sucursal_id') <p class="text-danger small mb-0">{{ $message }}</p> @enderror
            </div>
            <div class="col-md-6">
                <label for="doctor_id" class="form-label">Profesional</label>
                <select id="doctor_id" name="doctor_id" class="form-select">
                    <option value="">Cualquier profesional</option>
                    @foreach ($doctores as $doctor)
                        <option value="{{ $doctor->id }}" @selected(old('doctor_id', $solicitud->doctor_id) == $doctor->id)>{{ $doctor->nombre }}</option>
                    @endforeach
                </select>
                @error('doctor_id') <p class="text-danger small mb-0">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="mb-3">
            <label for="fecha_preferida" class="form-label">Fecha preferida (opcional)</label>
            <input type="date" class="form-control w-auto" id="fecha_preferida" name="fecha_preferida"
                   min="{{ today()->toDateString() }}" value="{{ is_string(old('fecha_preferida')) ? old('fecha_preferida') : $solicitud->fecha_preferida?->toDateString() }}"
                   @if ($solicitud->citaAAdelantar) max="{{ $solicitud->citaAAdelantar->hora_inicio->copy()->subDay()->toDateString() }}" @endif>
            @error('fecha_preferida') <p class="text-danger small mb-0">{{ $message }}</p> @enderror
        </div>

        <fieldset class="mb-3">
            <legend class="h6">Días disponibles</legend>
            <p class="small text-body-secondary mb-2">Deja todos los días sin marcar para aceptar cualquier día.</p>
            <div class="d-flex flex-wrap gap-3">
                @foreach (\App\Models\Horario::DIAS as $numero => $dia)
                    <label class="form-check mb-0">
                        <input type="checkbox" class="form-check-input" name="dias[]" value="{{ $numero }}" @checked(in_array($numero, (array) old('dias', $solicitud->dias ?? [])))>
                        {{ $dia }}
                    </label>
                @endforeach
            </div>
            @error('dias') <p class="text-danger small mb-0">{{ $message }}</p> @enderror
            @error('dias.*') <p class="text-danger small mb-0">{{ $message }}</p> @enderror
        </fieldset>

        <fieldset class="mb-3">
            <legend class="h6">Rango horario</legend>
            <p class="small text-body-secondary mb-2">Deja ambos campos vacíos para aceptar cualquier horario.</p>
            <div class="row g-2">
                @foreach (['desde' => 'Desde', 'hasta' => 'Hasta'] as $campo => $etiqueta)
                    <div class="col-6 col-md-3">
                        <label for="{{ $campo }}" class="form-label">{{ $etiqueta }}</label>
                        <input type="time" id="{{ $campo }}" name="{{ $campo }}" class="form-control"
                               value="{{ substr(is_string(old($campo)) ? old($campo) : ($solicitud->$campo ?? ''), 0, 5) }}">
                        @error($campo) <p class="text-danger small mb-0">{{ $message }}</p> @enderror
                    </div>
                @endforeach
            </div>
        </fieldset>

        <button class="btn btn-primary" type="submit">{{ $solicitud->exists ? 'Guardar preferencias' : 'Agregar a la lista' }}</button>
    </form>
@endsection
