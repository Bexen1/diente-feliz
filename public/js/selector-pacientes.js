(() => {
    const normalizarNombre = (valor) => valor.toLowerCase().normalize('NFD').replace(/[\u0301\u0308]/g, '').normalize('NFC');
    const normalizarRut = (valor) => valor.toUpperCase().replace(/[. -]/g, '');

    for (const campo of document.querySelectorAll('[data-filtro-paciente]')) {
        const selector = document.getElementById(campo.dataset.filtroPaciente);
        if (!(selector instanceof HTMLSelectElement)) continue;

        const panel = campo.closest('[data-panel-filtro-paciente]');
        const estado = panel.querySelector('[data-resultados-paciente]');
        const resultados = panel.querySelector('[data-coincidencias-paciente]');
        const opcionVacia = selector.options[0];
        const pacientes = Array.from(selector.options).slice(1);
        panel.hidden = false;

        campo.addEventListener('input', () => {
            const texto = campo.value.trim();
            const nombre = normalizarNombre(texto);
            const rut = normalizarRut(texto);
            const esRut = /^\d+K?$/.test(rut);
            const anterior = selector.value;
            const coincidencias = pacientes.filter((opcion) =>
                normalizarNombre(opcion.dataset.nombrePaciente).includes(nombre)
                || (esRut && normalizarRut(opcion.dataset.rutPaciente).includes(rut))
            );

            selector.replaceChildren(opcionVacia, ...coincidencias);
            selector.value = coincidencias.some((opcion) => opcion.value === anterior) ? anterior : '';
            estado.textContent = texto
                ? (coincidencias.length === 1 ? '1 paciente encontrado' : `${coincidencias.length} pacientes encontrados`)
                : '';

            resultados.replaceChildren();
            resultados.hidden = !texto || coincidencias.length === 0;
            if (resultados.hidden) return;

            for (const opcion of coincidencias.slice(0, 5)) {
                const boton = document.createElement('button');
                boton.type = 'button';
                boton.className = 'list-group-item list-group-item-action small';
                boton.textContent = opcion.textContent.trim().replace(/\s+/g, ' ');
                boton.addEventListener('click', () => {
                    selector.value = opcion.value;
                    selector.dispatchEvent(new Event('change', { bubbles: true }));
                    selector.focus();
                });
                resultados.append(boton);
            }
        });

        selector.addEventListener('change', () => { resultados.hidden = true; });
        campo.addEventListener('keydown', (evento) => {
            if (evento.key === 'Enter') {
                evento.preventDefault();
                selector.focus();
            } else if (evento.key === 'Escape') {
                resultados.hidden = true;
            }
        });
    }
})();
