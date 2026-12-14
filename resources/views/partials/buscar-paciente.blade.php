<label for="{{ $id }}" class="{{ $claseEtiqueta ?? 'form-label' }}">Nombre o RUT</label>
<input type="search" name="buscar" id="{{ $id }}" value="{{ $buscar }}"
       class="{{ $claseCampo ?? 'form-control' }}" maxlength="150"
       placeholder="Nombre o RUT" autocomplete="off">
@error('buscar') <div class="text-danger small">{{ $message }}</div> @enderror
