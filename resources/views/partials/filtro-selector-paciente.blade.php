<div class="mb-2" data-panel-filtro-paciente hidden>
    <label for="{{ $selector }}-buscar" class="form-label">Nombre o RUT</label>
    <input type="search" class="form-control" id="{{ $selector }}-buscar" maxlength="150"
           data-filtro-paciente="{{ $selector }}" placeholder="Nombre o RUT" autocomplete="off">
    <p class="text-body-secondary small mb-0 mt-1" data-resultados-paciente role="status"></p>
    <div class="list-group mt-1" data-coincidencias-paciente hidden></div>
</div>
@once
    @push('scripts')
        <script src="{{ asset('js/selector-pacientes.js') }}" defer></script>
    @endpush
@endonce
