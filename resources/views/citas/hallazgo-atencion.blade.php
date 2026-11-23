@php
    $base = 'hallazgos['.$indice.']';
    $campo = 'hallazgos.'.$indice;
@endphp
<div class="border rounded p-2 mb-2" data-hallazgo-atencion>
    <div class="row g-2 mb-2">
        <div class="col-sm-6">
            <label for="pieza-{{ $indice }}" class="form-label">Pieza</label>
            <select id="pieza-{{ $indice }}" name="{{ $base }}[pieza]" class="form-select">
                <option value="">Sin cambio</option>
                @foreach (\App\Services\OdontogramaService::piezas() as $pieza)
                    <option value="{{ $pieza }}" @selected(($hallazgo['pieza'] ?? null) == $pieza)>{{ $pieza }}</option>
                @endforeach
            </select>
            @error($campo.'.pieza') <div class="text-danger small">{{ $message }}</div> @enderror
        </div>
        <div class="col-sm-6">
            <label for="estado-{{ $indice }}" class="form-label">Estado de la pieza</label>
            <select id="estado-{{ $indice }}" name="{{ $base }}[estado]" class="form-select">
                <option value="">Seleccionar estado</option>
                @foreach (\App\Services\OdontogramaService::ESTADOS as $clave => [, $etiqueta])
                    <option value="{{ $clave }}" @selected(($hallazgo['estado'] ?? null) === $clave)>{{ $etiqueta }}</option>
                @endforeach
            </select>
            @error($campo.'.estado') <div class="text-danger small">{{ $message }}</div> @enderror
        </div>
    </div>
    @foreach (\App\Services\OdontogramaService::CARAS as $cara)
        <label class="form-check form-check-inline">
            <input type="checkbox" name="{{ $base }}[caras][]" value="{{ $cara }}" class="form-check-input"
                @checked(in_array($cara, is_array($hallazgo['caras'] ?? null) ? $hallazgo['caras'] : []))> {{ ucfirst($cara) }}
        </label>
    @endforeach
    @error($campo.'.caras.*') <div class="text-danger small">{{ $message }}</div> @enderror
    <button type="button" class="btn btn-sm btn-outline-secondary" data-quitar-hallazgo hidden>Quitar pieza</button>
</div>
