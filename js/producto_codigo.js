/**
 * js/producto_codigo.js — Farmacia (v6)
 * Control con fetch: avisa, sin recargar la página, si el código de
 * barras que se escribe ya lo usa otro medicamento.
 *
 * Cómo trabaja:
 *   1. Espera a que se deje de escribir (ESPERA_MS) o a que el lector
 *      de código de barras pulse Enter.
 *   2. Si el código tiene formato válido (1 a 13 dígitos), lo envía con
 *      fetch a php/producto_codigo_disponible.php y recibe JSON.
 *   3. Muestra "Código disponible" o "Ya lo usa ..." debajo del campo y
 *      deja la marca data-repetido="1" en el campo; con esa marca,
 *      js/producto_validacion.js no deja guardar.
 *   4. Si la consulta falla, no bloquea: el servidor revisa al guardar.
 *
 * Datos que el formulario le pasa en atributos data-*:
 *   data-url-codigo   dirección del servicio
 *   data-producto-id  medicamento que se edita (0 al crear)
 */
(function () {
    'use strict';

    const form  = document.getElementById('formProducto');
    const input = document.getElementById('producto_codigo');
    if (!form || !input || input.disabled || !form.dataset.urlCodigo) return;

    const URL_SERVICIO = form.dataset.urlCodigo;
    const PRODUCTO_ID  = form.dataset.productoId || '0';
    const ESPERA_MS    = 500;

    let temporizador = null;   // espera tras la última tecla
    let controlador  = null;   // permite cancelar una consulta vieja
    let ultimo       = '';     // último código consultado

    // Línea de estado propia, debajo del campo (la de formato es aparte)
    const estado = document.createElement('div');
    estado.className = 'fd-validacion';
    estado.setAttribute('aria-live', 'polite');
    (input.closest('.input-group') || input).insertAdjacentElement('afterend', estado);

    function pintar(nivel, texto, enlace) {
        estado.className = 'fd-validacion' + (nivel ? ' fd-validacion--' + nivel : '');
        estado.textContent = texto || '';
        if (enlace) {
            const a = document.createElement('a');
            a.href = enlace.href;
            a.target = '_blank';
            a.rel = 'noopener';
            a.className = 'ms-1';
            a.textContent = enlace.texto;
            estado.appendChild(a);
        }
    }

    // Marca (o quita) "código repetido". El rojo del formato lo pone el otro
    // script: aquí solo se quita el rojo que puso esta marca.
    function marcar(repetido) {
        const antes = input.dataset.repetido === '1';
        input.dataset.repetido = repetido ? '1' : '0';
        if (repetido) {
            input.classList.remove('is-valid', 'fd-campo-aviso');
            input.classList.add('is-invalid');
        } else if (antes) {
            input.classList.remove('is-invalid');
            if (window.FDValidacionProducto) window.FDValidacionProducto.actualizar(input);
        }
    }

    async function consultar() {
        clearTimeout(temporizador);
        const codigo = input.value.trim();

        // El formato lo revisa js/producto_validacion.js; aquí solo se consulta lo válido
        if (!/^\d{1,13}$/.test(codigo)) {
            ultimo = '';
            marcar(false);
            pintar('', '');
            return;
        }
        if (codigo === ultimo) return;
        ultimo = codigo;

        if (controlador) controlador.abort();
        controlador = new AbortController();
        pintar('cargando', 'Verificando el código…');

        try {
            const params = new URLSearchParams({ codigo: codigo, id: PRODUCTO_ID });
            const resp = await fetch(URL_SERVICIO + '?' + params.toString(), {
                method: 'GET',
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin',
                signal: controlador.signal,
            });

            // Mientras llegaba la respuesta el usuario cambió el código: se descarta
            if (input.value.trim() !== codigo) return;

            if (resp.status === 401) {
                marcar(false);
                pintar('aviso', 'Tu sesión venció: no se pudo verificar el código.');
                return;
            }
            if (!resp.ok) throw new Error('HTTP ' + resp.status);

            const datos = await resp.json();
            if (datos.disponible) {
                marcar(false);
                pintar('ok', 'Código disponible.');
            } else {
                marcar(true);
                pintar('error', 'Este código ya lo usa «' + datos.producto.nombre + '».', {
                    href: 'index.php?vista=producto_form&id=' + encodeURIComponent(datos.producto.id),
                    texto: 'Abrir ese medicamento',
                });
            }
        } catch (e) {
            if (e.name === 'AbortError') return;   // la reemplazó una consulta más nueva
            ultimo = '';                           // se reintentará en el próximo cambio
            marcar(false);
            pintar('aviso', 'No se pudo verificar el código ahora; se revisará al guardar.');
        }
    }

    // Al escribir: se borra el resultado anterior y se espera a que termine
    input.addEventListener('input', function () {
        clearTimeout(temporizador);
        marcar(false);
        pintar('', '');
        temporizador = setTimeout(consultar, ESPERA_MS);
    });

    // El lector de código de barras escribe el código y pulsa Enter solo:
    // ese Enter no debe enviar el formulario a medio llenar
    input.addEventListener('keydown', function (ev) {
        if (ev.key !== 'Enter') return;
        ev.preventDefault();
        consultar();
        const nombre = document.getElementById('producto_nombre');
        if (nombre) nombre.focus();
    });

    // Al crear con un código ya escrito (por ejemplo, tras un error), se verifica de una vez
    if (PRODUCTO_ID === '0' && input.value.trim() !== '') consultar();

    window.FDCodigoProducto = { consultar: consultar };
})();
