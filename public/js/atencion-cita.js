(function () {
    const lista = document.getElementById('hallazgos-atencion');
    const agregar = document.getElementById('agregar-hallazgo');
    const plantilla = document.getElementById('plantilla-hallazgo');
    if (!lista || !agregar || !plantilla) return;

    let indice = lista.children.length;
    const actualizar = () => {
        agregar.disabled = lista.children.length >= 52;
        lista.querySelectorAll('[data-quitar-hallazgo]').forEach(boton => {
            boton.hidden = lista.children.length === 1;
        });
    };

    agregar.hidden = false;
    agregar.addEventListener('click', function () {
        lista.insertAdjacentHTML('beforeend', plantilla.innerHTML.replaceAll('__indice__', indice++));
        actualizar();
        lista.lastElementChild.querySelector('select').focus();
    });
    lista.addEventListener('click', function (evento) {
        const boton = evento.target.closest('[data-quitar-hallazgo]');
        if (!boton) return;
        boton.closest('[data-hallazgo-atencion]').remove();
        actualizar();
        agregar.focus();
    });
    actualizar();
})();
