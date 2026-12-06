/**
 * js/carrito_stock.js — Farmacia (v6)
 * Control con fetch (AJAX): avisa, sin recargar la página, si la
 * cantidad escrita en el carrito supera el stock que hay AHORA en la
 * base de datos.
 *
 * Cómo trabaja:
 *   1. Al abrir el carrito consulta cada fila (el stock pudo bajar
 *      desde que se agregó el medicamento).
 *   2. Al escribir una cantidad espera a que se deje de escribir
 *      (ESPERA_MS) y, si el formato es válido, la envía con fetch a
 *      php/carrito_stock_disponible.php y recibe JSON.
 *   3. Muestra "Stock disponible: N" o "Solo hay N disponibles" debajo
 *      del campo y deja la marca data-sin-stock="1"; con esa marca,
 *      js/carrito_validacion.js no deja guardar ni pasar a «Pagar».
 *   4. Antes del auto-envío, js/carrito_validacion.js le pregunta con
 *      verificar(); si la consulta falla (red), no bloquea: el servidor
 *      revisa al guardar.
 *
 * Datos que el formulario le pasa en atributos data-*:
 *   data-url-stock   dirección del servicio
 * Y cada campo de cantidad: name="cantidades[ID]" (de ahí sale el ID).
 */
(function () {
    'use strict';

    const form = document.getElementById('formActualizarCarrito');
    if (!form || !form.dataset.urlStock) return;

    const URL_SERVICIO = form.dataset.urlStock;
    const ESPERA_MS    = 400;
    const FORMATO      = /^[1-9]\d{0,3}$/;   // 1 a 9999, sin ceros a la izquierda

    const inputs = Array.from(form.querySelectorAll('input[name^="cantidades["]'));

    // Estado por campo: temporizador, controlador de cancelación,
    // última cantidad consultada, consulta en curso y línea de estado.
    const estados = new WeakMap();

    function estadoDe(input) {
        if (estados.has(input)) return estados.get(input);
        const linea = document.createElement('div');
        linea.className = 'fd-validacion';
        linea.setAttribute('aria-live', 'polite');
        // Debajo de la línea de formato (si ya existe) o del propio campo
        const ancla = input._fdMensaje || input;
        ancla.insertAdjacentElement('afterend', linea);
        const e = { temporizador: null, controlador: null, ultimo: '', pendiente: null, linea: linea };
        estados.set(input, e);
        return e;
    }

    function idDe(input) {
        const m = /^cantidades\[(\d+u?)\]$/.exec(input.name);   // v10: "5u" = unidad suelta
        return m ? m[1] : '';
    }

    function pintar(input, nivel, texto) {
        const e = estadoDe(input);
        e.linea.className = 'fd-validacion' + (nivel ? ' fd-validacion--' + nivel : '');
        e.linea.textContent = texto || '';
    }

    // Marca (o quita) "sin stock". El rojo del formato lo pone el otro
    // script: aquí solo se quita el rojo que puso esta marca.
    function marcar(input, sinStock) {
        const antes = input.dataset.sinStock === '1';
        input.dataset.sinStock = sinStock ? '1' : '0';
        if (sinStock) {
            input.classList.remove('is-valid', 'fd-campo-aviso');
            input.classList.add('is-invalid');
        } else if (antes) {
            input.classList.remove('is-invalid');
            if (window.FDValidacionCarrito) window.FDValidacionCarrito.actualizar(input);
        }
        // Sin stock, la vista previa vuelve a la cantidad guardada (y al revés)
        if (sinStock !== antes && window.FDValidacionCarrito) window.FDValidacionCarrito.recalcular();
    }

    // Consulta el stock de un campo. Devuelve una promesa que resuelve en:
    //   true  → alcanza (o no se pudo saber: el servidor decide al guardar)
    //   false → no alcanza
    async function consultar(input) {
        const e = estadoDe(input);
        clearTimeout(e.temporizador);
        const cantidad = input.value.trim();
        const id       = idDe(input);

        // El formato lo revisa js/carrito_validacion.js; aquí solo se consulta lo válido
        if (!FORMATO.test(cantidad) || !id) {
            e.ultimo = '';
            marcar(input, false);
            pintar(input, '', '');
            return true;
        }
        if (cantidad === e.ultimo && e.pendiente) return e.pendiente;
        if (cantidad === e.ultimo) return input.dataset.sinStock !== '1';
        e.ultimo = cantidad;

        if (e.controlador) e.controlador.abort();
        e.controlador = new AbortController();
        pintar(input, 'cargando', 'Verificando stock…');

        e.pendiente = (async function () {
            try {
                const params = new URLSearchParams({ id: id, cantidad: cantidad });
                const resp = await fetch(URL_SERVICIO + '?' + params.toString(), {
                    method: 'GET',
                    headers: { 'Accept': 'application/json' },
                    credentials: 'same-origin',
                    signal: e.controlador.signal,
                });

                // Mientras llegaba la respuesta el usuario cambió la cantidad: se descarta
                if (input.value.trim() !== cantidad) return true;

                if (resp.status === 401) {
                    marcar(input, false);
                    pintar(input, 'aviso', 'Tu sesión venció: no se pudo verificar el stock.');
                    return true;
                }
                if (resp.status === 404) {
                    marcar(input, true);
                    pintar(input, 'error', 'Este medicamento ya no existe. Quítalo del carrito.');
                    return false;
                }
                if (!resp.ok) throw new Error('HTTP ' + resp.status);

                const datos = await resp.json();
                if (datos.disponible) {
                    marcar(input, false);
                    let texto = Number(cantidad) === datos.stock
                        ? 'Te llevas todo el stock del estante (' + datos.stock + ').'
                        : 'En el estante: ' + datos.stock + ' disponible' + (datos.stock === 1 ? '' : 's') + '.';
                    if (datos.almacen > 0) {
                        texto += ' En almacén: ' + datos.almacen + ' (sin trasladar: no se venden).';
                    }
                    pintar(input, 'ok', texto);
                    return true;
                }
                marcar(input, true);
                pintar(input, 'error', datos.stock <= 0
                    ? 'Agotado en el estante' + (datos.almacen > 0 ? ' (en almacén hay ' + datos.almacen + ': hay que trasladarlo)' : '') + '. Quítalo del carrito.'
                    : 'Solo hay ' + datos.stock + ' en el estante' + (datos.almacen > 0 ? ' (+' + datos.almacen + ' en almacén sin trasladar)' : '') + '.');
                return false;
            } catch (err) {
                if (err.name === 'AbortError') return true;   // la reemplazó una consulta más nueva
                e.ultimo = '';                                // se reintentará en el próximo cambio
                marcar(input, false);
                pintar(input, 'aviso', 'No se pudo verificar el stock ahora; se revisará al guardar.');
                return true;
            } finally {
                e.pendiente = null;
            }
        })();
        return e.pendiente;
    }

    inputs.forEach(function (input) {
        // Al escribir: se borra el resultado anterior y se espera a que termine
        input.addEventListener('input', function () {
            const e = estadoDe(input);
            clearTimeout(e.temporizador);
            marcar(input, false);
            pintar(input, '', '');
            e.temporizador = setTimeout(function () { consultar(input); }, ESPERA_MS);
        });
        // Al abrir el carrito se verifica cada fila (el stock pudo bajar)
        consultar(input);
    });

    window.FDStockCarrito = {
        // Lo usa js/carrito_validacion.js antes del auto-envío y en «Pagar»
        verificar: consultar,
        sinStock: function (input) { return input.dataset.sinStock === '1'; },
    };
})();
