<aside id="{{ $panelId }}" class="panel" data-panel-detalle aria-labelledby="{{ $panelId }}-titulo" hidden>
    <div class="d-flex justify-content-between align-items-center gap-2 mb-3">
        <h2 id="{{ $panelId }}-titulo" class="mb-0" tabindex="-1">{{ $panelTitulo }}</h2>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-cerrar-detalle><i class="bi bi-x-lg"></i> Cerrar</button>
    </div>
    <div data-estado-detalle role="status"></div>
    <div data-contenido-detalle></div>
</aside>
