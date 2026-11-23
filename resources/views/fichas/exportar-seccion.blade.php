@can('exportarFicha', $paciente)
    @php($parametros = ['paciente' => $paciente, 'seccion' => $seccion, 'pieza' => $seccion === 'historial-odontograma' ? $piezaFiltro : null])
    <details class="exportar-seccion no-imprimir">
        <summary class="btn btn-sm btn-outline-secondary" aria-label="Exportar {{ $etiqueta }}">
            <i class="bi bi-box-arrow-down" aria-hidden="true"></i> Exportar sección <i class="bi bi-chevron-down" aria-hidden="true"></i>
        </summary>
        <div class="exportar-opciones">
            <a href="{{ route('fichas.exportar.seccion', $parametros + ['formato' => 'pdf']) }}"
               aria-label="Descargar {{ $etiqueta }} en PDF"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> Descargar PDF</a>
            <a href="{{ route('fichas.exportar.seccion', $parametros + ['formato' => 'imprimir']) }}"
               aria-label="Imprimir {{ $etiqueta }}" target="_blank" rel="noopener"><i class="bi bi-printer" aria-hidden="true"></i> Imprimir</a>
        </div>
    </details>
@endcan
