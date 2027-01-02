// Reemplaza el desplegable nativo de los <select class="form-input"> por un
// panel con el estilo del sistema. El <select> real sigue en el DOM (sr-only)
// como fuente de verdad: conserva wire:model, name, validación y Livewire.
// El panel se monta en <body> con position:fixed para que ningún contenedor
// con overflow lo recorte.

const CHEVRON = '<svg class="size-4 shrink-0 text-tinta-suave" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="M6 8l4 4 4-4" stroke-linecap="round" stroke-linejoin="round"/></svg>';

let panelAbierto = null;

function cerrarPanel() {
    if (!panelAbierto) {
        return;
    }

    panelAbierto.panel.hidden = true;
    panelAbierto.boton.setAttribute('aria-expanded', 'false');
    panelAbierto = null;
}

function posicionar(panel, boton) {
    const caja = boton.getBoundingClientRect();
    panel.style.minWidth = caja.width + 'px';
    panel.style.left = caja.left + 'px';
    panel.style.top = (caja.bottom + 4) + 'px';

    const alto = panel.getBoundingClientRect().height;
    if (caja.bottom + 4 + alto > window.innerHeight - 8) {
        panel.style.top = Math.max(8, caja.top - alto - 4) + 'px';
    }
}

function construirPanel(estado) {
    const panel = document.createElement('div');
    panel.className = 'select-mejorado-panel';
    panel.setAttribute('role', 'listbox');
    panel.hidden = true;

    const lista = document.createElement('div');
    lista.className = 'select-mejorado-lista';
    panel.appendChild(lista);

    panel.addEventListener('keydown', (evento) => {
        const opciones = [...lista.querySelectorAll('.select-mejorado-opcion:not(:disabled)')];
        const actual = opciones.indexOf(document.activeElement);

        if (evento.key === 'Escape') {
            evento.preventDefault();
            cerrarPanel();
            estado.boton.focus();
        } else if (evento.key === 'ArrowDown') {
            evento.preventDefault();
            opciones[Math.min(opciones.length - 1, actual + 1)]?.focus();
        } else if (evento.key === 'ArrowUp') {
            evento.preventDefault();
            opciones[Math.max(0, actual - 1)]?.focus();
        } else if (evento.key === 'Tab') {
            cerrarPanel();
        }
    });

    document.body.appendChild(panel);
    estado.panel = panel;
    estado.lista = lista;

    return panel;
}

function llenarPanel(estado) {
    const { lista, select } = estado;
    lista.innerHTML = '';

    [...select.options].forEach((opcion) => {
        if (opcion.hidden) {
            return;
        }

        const elemento = document.createElement('button');
        elemento.type = 'button';
        elemento.className = 'select-mejorado-opcion';
        elemento.setAttribute('role', 'option');
        elemento.setAttribute('aria-selected', opcion.selected ? 'true' : 'false');
        elemento.disabled = opcion.disabled;
        elemento.textContent = opcion.textContent.trim();

        elemento.addEventListener('click', () => elegir(estado, opcion.value));

        lista.appendChild(elemento);
    });
}

function elegir(estado, valor) {
    const { select } = estado;

    select.value = valor;
    select.dispatchEvent(new Event('input', { bubbles: true }));
    select.dispatchEvent(new Event('change', { bubbles: true }));

    cerrarPanel();
    sincronizar(estado);
    estado.boton.focus();
}

function abrirPanel(estado) {
    if (estado.boton.disabled) {
        return;
    }

    if (panelAbierto) {
        cerrarPanel();
    }

    llenarPanel(estado);
    estado.panel.hidden = false;
    estado.boton.setAttribute('aria-expanded', 'true');
    posicionar(estado.panel, estado.boton);
    panelAbierto = estado;

    estado.lista.querySelector('.select-mejorado-opcion[aria-selected="true"]')?.focus();
}

function sincronizar(estado) {
    const { select, boton, etiqueta } = estado;

    const texto = textoDe(select);
    etiqueta.textContent = texto === '' ? (select.dataset.placeholder || 'Seleccione...') : texto;
    etiqueta.classList.toggle('text-arena-oscura', esVacio(select));
    etiqueta.classList.toggle('text-tinta', !esVacio(select));

    boton.disabled = select.disabled;
}

function textoDe(select) {
    const opcion = select.options[select.selectedIndex];

    return opcion ? opcion.textContent.trim() : '';
}

function esVacio(select) {
    const opcion = select.options[select.selectedIndex];

    return !opcion || opcion.value === '';
}

function mejorar(select) {
    if (select.multiple || select.dataset.selectMejorado === '1') {
        return;
    }

    if (select.parentElement?.dataset.selectMejorado === '1') {
        return;
    }

    const clases = [...select.classList];
    const deError = (clase) => /tierra/.test(clase);

    // El select original es w-full por .form-input; si el markup le puso un
    // ancho propio (w-auto, w-32...) se respeta; si no, el contenedor lo hereda.
    const anchoPropio = clases.some((clase) => /^w-(?!full$)/.test(clase));

    const contenedor = document.createElement('div');
    contenedor.dataset.selectMejorado = '1';
    contenedor.className = [
        'relative',
        anchoPropio ? '' : 'w-full',
        ...clases.filter((c) => c !== 'form-input' && !deError(c)),
    ].join(' ');

    select.parentNode.insertBefore(contenedor, select);
    contenedor.appendChild(select);

    select.dataset.selectMejorado = '1';
    select.classList.add('sr-only');

    const boton = document.createElement('button');
    boton.type = 'button';
    boton.className = ['form-input flex w-full items-center justify-between gap-2 text-left', ...clases.filter(deError)].join(' ');
    boton.setAttribute('aria-haspopup', 'listbox');
    boton.setAttribute('aria-expanded', 'false');

    const etiqueta = document.createElement('span');
    etiqueta.className = 'truncate';
    boton.appendChild(etiqueta);
    boton.insertAdjacentHTML('beforeend', CHEVRON);
    contenedor.appendChild(boton);

    const estado = { select, boton, etiqueta, panel: null, lista: null };
    construirPanel(estado);
    sincronizar(estado);

    boton.addEventListener('click', () => {
        if (panelAbierto === estado) {
            cerrarPanel();
        } else {
            abrirPanel(estado);
        }
    });

    boton.addEventListener('keydown', (evento) => {
        if (['ArrowDown', 'ArrowUp', 'Enter', ' '].includes(evento.key)) {
            evento.preventDefault();
            abrirPanel(estado);
        }
    });

    select.addEventListener('focus', () => boton.focus());
    select.addEventListener('change', () => sincronizar(estado));

    new MutationObserver(() => sincronizar(estado)).observe(select, {
        attributes: true,
        attributeFilter: ['class', 'disabled'],
        childList: true,
        subtree: true,
    });
}

let pendiente = false;

function escanear() {
    pendiente = false;

    document.querySelectorAll('select.form-input:not([data-select-mejorado])').forEach(mejorar);

    if (panelAbierto && !document.contains(panelAbierto.select)) {
        cerrarPanel();
    }
}

function programarEscaneo() {
    if (pendiente) {
        return;
    }

    pendiente = true;
    requestAnimationFrame(escanear);
}

document.addEventListener('DOMContentLoaded', programarEscaneo);
document.addEventListener('click', (evento) => {
    if (!panelAbierto) {
        return;
    }

    if (evento.target.closest('.select-mejorado-panel') || panelAbierto.boton.contains(evento.target)) {
        return;
    }

    cerrarPanel();
});
window.addEventListener('scroll', cerrarPanel, true);
window.addEventListener('resize', cerrarPanel);

new MutationObserver(programarEscaneo).observe(document.documentElement, {
    childList: true,
    subtree: true,
});

programarEscaneo();
