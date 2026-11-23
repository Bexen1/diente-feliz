(function () {
    const historial = document.querySelector('[data-historial-detalle]');
    if (!historial || !window.fetch) return;

    const lista = historial.querySelector('[data-lista-detalle]');
    const panel = historial.querySelector('[data-panel-detalle]');
    const titulo = panel.querySelector('h2');
    const contenido = panel.querySelector('[data-contenido-detalle]');
    const estado = panel.querySelector('[data-estado-detalle]');
    let seleccion;
    let solicitud;

    function cerrar() {
        solicitud?.abort();
        panel.hidden = true;
        contenido.replaceChildren();
        seleccion?.removeAttribute('aria-current');
        seleccion?.focus();
        seleccion = null;
    }

    async function mostrar(enlace) {
        solicitud?.abort();
        const actual = new AbortController();
        solicitud = actual;
        if (lista.contains(enlace)) {
            seleccion?.removeAttribute('aria-current');
            seleccion = enlace;
            seleccion.setAttribute('aria-current', 'true');
        }

        panel.hidden = false;
        estado.textContent = 'Cargando detalles…';
        contenido.replaceChildren();
        titulo.focus();

        const url = new URL(enlace.href);
        url.searchParams.set('panel', '1');
        try {
            const respuesta = await fetch(url, { signal: actual.signal });
            if (actual.signal.aborted) return;
            if (respuesta.redirected) {
                window.location.assign(enlace.href);
                return;
            }
            if (!respuesta.ok) throw new Error('Detalle no disponible');

            const html = await respuesta.text();
            if (actual.signal.aborted) return;
            const documento = new DOMParser().parseFromString(html, 'text/html');
            const detalle = documento.querySelector('[data-detalle-fragmento]');
            if (!detalle) throw new Error('Detalle no disponible');

            contenido.replaceChildren(detalle);
            estado.textContent = '';
        } catch (error) {
            if (!actual.signal.aborted) {
                estado.textContent = 'No se pudieron cargar los detalles. Selecciona el registro para reintentar.';
            }
        }
    }

    historial.addEventListener('click', function (evento) {
        if (evento.button !== 0 || evento.ctrlKey || evento.metaKey || evento.shiftKey || evento.altKey) return;

        let enlace = evento.target.closest('a[data-abrir-detalle]');
        if (!evento.target.closest('a, button, input, select, textarea, label')) {
            enlace = evento.target.closest('[data-detalle-fila]')?.querySelector('a[data-abrir-detalle]');
        }
        if (!enlace) return;

        evento.preventDefault();
        mostrar(enlace);
    });
    panel.querySelector('[data-cerrar-detalle]').addEventListener('click', cerrar);
    historial.addEventListener('keydown', function (evento) {
        if (evento.key === 'Escape' && !panel.hidden) cerrar();
    });
})();
