@if ($pendientes->isNotEmpty())
    <div class="mb-3">
        <label for="{{ $campo }}" class="form-label">Sesión del plan de tratamiento</label>
        <select id="{{ $campo }}" name="detalle_presupuesto_id" class="form-select">
            <option value="">Sin registrar una sesión adicional</option>
            @foreach ($pendientes as $detalle)
                <option value="{{ $detalle->id }}" @selected(is_scalar($seleccion) && (string) $detalle->id === (string) $seleccion)>
                    {{ $detalle->tratamiento->nombre }} · Presupuesto N.° {{ $detalle->presupuesto_id }} · {{ $detalle->pendientes() }} pendientes
                </option>
            @endforeach
        </select>
    </div>
@endif
@if (($campo === 'sesion-existente') === (bool) old('evolucion_id'))
    @error('detalle_presupuesto_id') <p class="text-danger small">{{ $message }}</p> @enderror
@endif
