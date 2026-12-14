<details class="panel mb-3" @if ($errors->hasAny(['nombre', 'periodo'])) open @endif>
    <summary class="fw-semibold">Vistas guardadas</summary>
    <div class="mt-3">
        @foreach ($vistas as $vista)
            <div class="d-flex flex-wrap align-items-center gap-2 border-bottom py-2">
                <a href="{{ route('reportes.vistas.show', $vista) }}">{{ $vista->nombre }}</a>
                <span class="small text-body-secondary">{{ \App\Models\VistaReporte::PERIODOS[$vista->periodo] }}</span>
                <form method="POST" action="{{ route('reportes.vistas.destroy', $vista) }}" class="ms-auto">
                    @csrf
                    @method('DELETE')
                    <button class="btn btn-sm btn-outline-secondary" type="submit" aria-label="Eliminar vista {{ $vista->nombre }}">Eliminar</button>
                </form>
            </div>
        @endforeach

        <form method="POST" action="{{ route('reportes.vistas.store') }}" class="row g-2 align-items-end mt-2">
            @csrf
            @foreach ($parametros as $clave => $valor)
                <input type="hidden" name="{{ $clave }}" value="{{ $valor }}">
            @endforeach
            <div class="col-md">
                <label class="form-label" for="vista-nombre">Nombre de la vista</label>
                <input id="vista-nombre" name="nombre" class="form-control" type="text" maxlength="80" value="{{ is_string(old('nombre')) ? old('nombre') : '' }}" required>
                @error('nombre') <div class="text-danger small">{{ $message }}</div> @enderror
            </div>
            <div class="col-md">
                <label class="form-label" for="vista-periodo">Período al abrir</label>
                <select id="vista-periodo" name="periodo" class="form-select">
                    @foreach (\App\Models\VistaReporte::PERIODOS as $periodo => $etiqueta)
                        <option value="{{ $periodo }}" @selected(old('periodo') === $periodo)>{{ $etiqueta }}</option>
                    @endforeach
                </select>
                @error('periodo') <div class="text-danger small">{{ $message }}</div> @enderror
            </div>
            <div class="col-md-auto">
                <button class="btn btn-outline-primary" type="submit">Guardar vista actual</button>
            </div>
            <p class="small text-body-secondary mb-0">Al guardar con un nombre existente, se actualiza esa vista.</p>
        </form>
    </div>
</details>
