@extends('layouts.app')

@section('titulo', 'Registrar atención')

@section('contenido')
    <div class="titulo-pagina">
        <div>
            <h1>Registrar atención</h1>
            <small>{{ $cita->paciente->nombre }} · {{ $cita->hora_inicio->format('d/m/Y H:i') }} · {{ $cita->doctor->nombre }}</small>
        </div>
        <a class="btn btn-outline-primary" href="{{ route('citas.show', ['cita' => $cita, 'agenda' => $contextoAgenda]) }}">Volver a la cita</a>
    </div>
    <form action="{{ route('citas.atencion.store', ['cita' => $cita, 'agenda' => $contextoAgenda]) }}" method="POST" class="panel" style="max-width: 52rem;">
        @csrf
        @include('partials.campo', ['nombre' => 'diagnostico', 'etiqueta' => 'Diagnóstico', 'tipo' => 'textarea', 'filas' => 3])
        @include('partials.campo', ['nombre' => 'tratamiento_realizado', 'etiqueta' => 'Tratamiento realizado', 'tipo' => 'textarea', 'filas' => 3])
        @include('citas.sesion-plan', ['campo' => 'sesion-nueva', 'seleccion' => old('evolucion_id') ? null : old('detalle_presupuesto_id')])
        <fieldset class="border rounded p-3 mb-3">
            <legend class="fs-6">Hallazgos de odontograma (opcional)</legend>
            @php
                $hallazgosPrevios = old('hallazgos');
                $hallazgosPrevios = is_array($hallazgosPrevios) && $hallazgosPrevios !== [] ? $hallazgosPrevios : [[]];
            @endphp
            <div id="hallazgos-atencion">
                @foreach (array_values($hallazgosPrevios) as $indice => $hallazgo)
                    @include('citas.hallazgo-atencion', ['indice' => $indice, 'hallazgo' => is_array($hallazgo) ? $hallazgo : []])
                @endforeach
            </div>
            <template id="plantilla-hallazgo">
                @include('citas.hallazgo-atencion', ['indice' => '__indice__', 'hallazgo' => []])
            </template>
            @error('hallazgos') <div class="text-danger small">{{ $message }}</div> @enderror
            <button type="button" class="btn btn-sm btn-outline-primary" id="agregar-hallazgo" hidden>Añadir otra pieza</button>
        </fieldset>
        <button class="btn btn-primary" type="submit">Guardar y cerrar atención</button>
    </form>

    @if ($existentes->isNotEmpty() || $errors->has('evolucion_id'))
        <form action="{{ route('citas.atencion.store', ['cita' => $cita, 'agenda' => $contextoAgenda]) }}" method="POST" class="panel mt-3" style="max-width: 52rem;">
            @csrf
            <h2>Vincular una atención ya registrada</h2>
            <label for="evolucion_id" class="form-label">Atenciones del mismo dentista y día</label>
            <select id="evolucion_id" name="evolucion_id" class="form-select mb-2" required>
                <option value="">Seleccionar atención</option>
                @foreach ($existentes as $existente)
                    <option value="{{ $existente->id }}" @selected(old('evolucion_id') == $existente->id)>
                        {{ $existente->created_at?->format('H:i') ?? 'Hora sin registro' }} · {{ Str::limit($existente->diagnostico, 105) }}
                    </option>
                @endforeach
            </select>
            @error('evolucion_id') <div class="text-danger small mb-2">{{ $message }}</div> @enderror
            @include('citas.sesion-plan', ['campo' => 'sesion-existente', 'seleccion' => old('evolucion_id') ? old('detalle_presupuesto_id') : null])
            <button class="btn btn-outline-primary" type="submit">Vincular y cerrar atención</button>
        </form>
    @endif
@endsection

@push('scripts')
    <script src="{{ asset('js/atencion-cita.js') }}"></script>
@endpush
