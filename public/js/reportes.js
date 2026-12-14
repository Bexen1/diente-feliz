const formularioReportes = document.getElementById('form-reportes');

if (formularioReportes) {
    const tipo = formularioReportes.elements.namedItem('tipo');
    const grupos = formularioReportes.querySelectorAll('fieldset[data-reporte]');

    function mostrarFiltrosDelReporte() {
        for (const grupo of grupos) {
            const activo = grupo.dataset.reporte.split(' ').includes(tipo.value);
            grupo.hidden = !activo;
            grupo.disabled = !activo;
        }
    }

    tipo.addEventListener('change', mostrarFiltrosDelReporte);
    mostrarFiltrosDelReporte();
}
