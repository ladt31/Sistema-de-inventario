/**
 * js/carrito_validacion.js — Farmacia (v6)
 * Validación de FORMATO del módulo carrito en el navegador.
 *
 * El stock NO se revisa aquí: lo consulta a la base de datos, con
 * fetch (AJAX), js/carrito_stock.js. Este script solo mira la FORMA
 * del dato y, antes de guardar o pagar, espera la respuesta de ese
 * script (window.FDStockCarrito.verificar).
 *
 * Cubre dos pantallas (cada parte se activa solo si encuentra su HTML):
 *
 *   A. vistas/carrito.php — <form id="formActualizarCarrito">
 *      Reglas de la cantidad de cada medicamento:
 *        error → no se guarda ni se pasa a «Pagar»
 *          · obligatoria, solo dígitos (sin decimales, signos ni letras)
 *          · sin ceros a la izquierda ("05")
 *          · mínimo 1 (para quitar se usa el botón ✕)
 *          · máximo 9999 (4 dígitos)
 *        aviso → se puede guardar igual
 *          · más de 100 unidades: cantidad inusual, revisa
 *      Mientras se escribe se recalculan subtotales y totales (vista
 *      previa). Al cambiar una cantidad válida se envía el formulario,
 *      igual que antes, después de que el stock responda.
 *
 *   B. vistas/productos.php — formularios que envían a carrito_agregar.php
 *      · Un doble clic en «Agregar» ya no agrega el medicamento dos veces.
 *
 * El servidor (php/carrito_actualizar.php, php/carrito_agregar.php y
 * php/venta_procesar.php) valida igual: este script solo adelanta los
 * avisos. Si no carga, vistas/carrito.php conserva el auto-envío original.
 *
 * Datos que el HTML le pasa en atributos data-*:
 *   form[data-tasa]        tasa de cambio Bs/USD con la que se muestran los montos
 *   input[data-precio]     precio unitario en USD
 *   input[data-nombre]     nombre del medicamento (para los mensajes)
 */
(function () {
    'use strict';

    const ERROR = 'error', AVISO = 'aviso', OK = 'ok';
    const res = (nivel, texto) => ({ nivel: nivel, texto: texto || '' });

    const fmt = (n, loc) => n.toLocaleString(loc, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const usd = n => '$' + fmt(n, 'en-US');
    const bs  = n => 'Bs. ' + fmt(n, 'de-DE');

    // ════════════════════════════════════════════════════════════
    // A. Carrito: formato de las cantidades
    // ════════════════════════════════════════════════════════════
    (function carrito() {
        const form = document.getElementById('formActualizarCarrito');
        if (!form) return;

        // Este script toma el control: se apagan los globos nativos del
        // navegador (min, max, required), que no explican nada.
        form.noValidate = true;

        const TASA         = parseFloat(form.dataset.tasa) || 0;
        const MAX_CANTIDAD = 9999;   // 4 dígitos, igual que el servicio de stock
        const INUSUAL      = 100;    // a partir de aquí solo se avisa

        const inputs   = Array.from(form.querySelectorAll('input[name^="cantidades["]'));
        const resumen  = document.getElementById('carrito-aviso');
        const btnPagar = document.getElementById('btn-pagar');
        const elSubUsd = document.getElementById('subtotal_usd_label');
        const elTotUsd = document.getElementById('total_usd_label');
        const elTotBs  = document.getElementById('total_bs_label');

        let enviando = false;

        // El stock lo marca js/carrito_stock.js tras consultar al servidor
        const stock    = () => window.FDStockCarrito || null;
        const sinStock = input => input.dataset.sinStock === '1';

        // ── Datos de cada campo ──────────────────────────────────
        function datos(input) {
            return {
                nombre:   input.dataset.nombre || 'este medicamento',
                precio:   parseFloat(input.dataset.precio) || 0,
                original: parseInt(input.defaultValue, 10) || 0,
            };
        }

        // ── Reglas de formato de la cantidad ─────────────────────
        function revisar(input) {
            const v = input.value.trim();

            // Un número que el navegador no entiende ("1,5,0") llega vacío
            if (input.validity && input.validity.badInput) return res(ERROR, 'Escribe solo números.');
            if (v === '')            return res(ERROR, 'Escribe la cantidad.');
            if (!/^\d+$/.test(v))    return res(ERROR, 'Solo números enteros, sin decimales ni signos.');
            if (/^0+$/.test(v))      return res(ERROR, 'La cantidad mínima es 1. Para quitarlo usa el botón ✕.');
            if (/^0\d/.test(v))      return res(ERROR, 'Escríbelo sin ceros a la izquierda.');
            if (v.length > 4 || parseInt(v, 10) > MAX_CANTIDAD) {
                return res(ERROR, 'Máximo ' + MAX_CANTIDAD + ' unidades por medicamento.');
            }
            if (parseInt(v, 10) > INUSUAL) return res(AVISO, 'Cantidad inusual: revisa que sea correcta.');
            return res(OK);
        }

        // ── Mostrar el resultado debajo del campo ───────────────
        function mensajeDe(input) {
            if (input._fdMensaje) return input._fdMensaje;
            const msg = document.createElement('div');
            msg.className = 'fd-validacion';
            msg.setAttribute('aria-live', 'polite');
            input.insertAdjacentElement('afterend', msg);
            input._fdMensaje = msg;
            return msg;
        }

        function mostrar(input, r) {
            const msg = mensajeDe(input);
            input.classList.remove('is-invalid', 'is-valid', 'fd-campo-aviso');
            msg.className = 'fd-validacion';
            msg.textContent = '';
            if (!r) return;
            if (r.nivel === ERROR) input.classList.add('is-invalid');
            if (r.nivel === AVISO) input.classList.add('fd-campo-aviso');
            if (r.nivel === OK)    input.classList.add('is-valid');
            // Una cantidad marcada sin stock por js/carrito_stock.js sigue en rojo
            if (sinStock(input)) {
                input.classList.remove('is-valid', 'fd-campo-aviso');
                input.classList.add('is-invalid');
            }
            if (r.texto) {
                msg.classList.add('fd-validacion--' + r.nivel);
                msg.textContent = r.texto;
            }
        }

        // Vuelve a pintar un campo (lo usa js/carrito_stock.js)
        function actualizar(input) {
            mostrar(input, revisar(input));
        }

        // ── Vista previa de subtotales y totales ────────────────
        // Con una cantidad inválida (o sin stock) se usa la que estaba
        // guardada, para que los totales nunca muestren un número sin sentido.
        function cantidadPara(input) {
            const r = revisar(input);
            return r.nivel === ERROR || sinStock(input) ? datos(input).original : parseInt(input.value, 10);
        }

        function recalcular() {
            let totalUsd = 0;
            inputs.forEach(function (input) {
                const d   = datos(input);
                const sub = d.precio * cantidadPara(input);
                totalUsd += sub;
                const fila = input.closest('tr');
                if (!fila) return;
                const celBs  = fila.querySelector('[data-subtotal-bs]');
                const celUsd = fila.querySelector('[data-subtotal-usd]');
                if (celBs  && TASA > 0) celBs.textContent  = bs(sub * TASA);
                if (celUsd)             celUsd.textContent = usd(sub);
            });
            if (elSubUsd) elSubUsd.textContent = usd(totalUsd);
            if (elTotUsd) elTotUsd.textContent = usd(totalUsd);
            if (elTotBs && TASA > 0) elTotBs.textContent = bs(totalUsd * TASA);
        }

        // ── Envío (una sola vez) ────────────────────────────────
        function enviar() {
            if (enviando) return;
            enviando = true;
            // readOnly y no disabled: un campo disabled no viaja en el POST
            inputs.forEach(function (i) { i.readOnly = true; });
            form.submit();
        }

        // ── Revisión completa (Pagar / envío implícito) ─────────
        // Formato de todas las filas + las marcas de stock del otro script.
        function validarTodo() {
            const conError = [];
            inputs.forEach(function (input) {
                const r = revisar(input);
                mostrar(input, r);
                if (r.nivel === ERROR || sinStock(input)) conError.push(input);
            });
            if (!resumen) return conError.length === 0;
            if (!conError.length) {
                resumen.style.display = 'none';
                return true;
            }
            resumen.textContent = conError.length === 1
                ? 'Hay 1 cantidad por corregir antes de continuar.'
                : 'Hay ' + conError.length + ' cantidades por corregir antes de continuar.';
            resumen.style.display = '';
            conError[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
            conError[0].focus({ preventScroll: true });
            return false;
        }

        // Espera la consulta de stock de todas las filas con formato válido.
        // Si el script de stock no cargó, no hay nada que esperar.
        async function esperarStock(lista) {
            const s = stock();
            if (!s) return;
            await Promise.all(lista
                .filter(input => revisar(input).nivel !== ERROR)
                .map(input => s.verificar(input)));
        }

        // ── Eventos ─────────────────────────────────────────────
        inputs.forEach(function (input) {
            input.addEventListener('input', function () {
                mostrar(input, revisar(input));
                recalcular();
            });

            // Igual que antes: al cambiar se guarda, pero solo si el formato
            // es válido y el servidor confirma que hay stock
            input.addEventListener('change', async function () {
                const r = revisar(input);
                mostrar(input, r);
                if (r.nivel === ERROR) {
                    input.focus();
                    return;
                }
                if (parseInt(input.value, 10) === datos(input).original) return;
                await esperarStock([input]);
                recalcular();
                if (sinStock(input)) {
                    input.focus();
                    return;
                }
                // Mientras se consultaba el usuario pudo seguir escribiendo
                if (revisar(input).nivel === ERROR) return;
                enviar();
            });

            // Enter en la cantidad = confirmar el cambio
            input.addEventListener('keydown', function (ev) {
                if (ev.key !== 'Enter') return;
                ev.preventDefault();
                input.dispatchEvent(new Event('change', { bubbles: true }));
            });
        });

        // Envío implícito o por otro script: nada sale con errores
        form.addEventListener('submit', function (ev) {
            if (!validarTodo() || enviando) ev.preventDefault();
        });

        // «Pagar»: no se pasa al cobro con cantidades inválidas o sin stock.
        // Se cancela siempre la navegación, se espera al servidor y, si todo
        // está bien, se navega desde aquí.
        if (btnPagar) {
            btnPagar.addEventListener('click', async function (ev) {
                ev.preventDefault();
                if (btnPagar.dataset.revisando === '1') return;
                if (!validarTodo()) return;
                btnPagar.dataset.revisando = '1';
                btnPagar.classList.add('disabled');
                try {
                    await esperarStock(inputs);
                } finally {
                    btnPagar.dataset.revisando = '0';
                    btnPagar.classList.remove('disabled');
                }
                if (validarTodo()) window.location.href = btnPagar.href;
            });
        }

        // Si se vuelve con "atrás" tras un envío, los campos deben quedar usables
        window.addEventListener('pageshow', function () {
            enviando = false;
            inputs.forEach(function (i) { i.readOnly = false; });
            if (btnPagar) {
                btnPagar.dataset.revisando = '0';
                btnPagar.classList.remove('disabled');
            }
        });

        // Estado inicial: se crea la línea de formato de cada campo (así la de
        // stock queda siempre debajo) y solo se señala lo que ya está mal.
        inputs.forEach(function (input) {
            mensajeDe(input);
            const r = revisar(input);
            if (r.nivel === ERROR) mostrar(input, r);
        });

        window.FDValidacionCarrito = {
            validarTodo: validarTodo,
            revisar: revisar,
            actualizar: actualizar,
            recalcular: recalcular,
        };
    })();

    // ════════════════════════════════════════════════════════════
    // B. Productos: «Agregar al carrito» sin duplicados por doble clic
    // ════════════════════════════════════════════════════════════
    (function agregar() {
        const forms = Array.from(document.querySelectorAll('form[action$="carrito_agregar.php"]'));
        if (!forms.length) return;

        forms.forEach(function (form) {
            const boton = form.querySelector('button');
            const html  = boton ? boton.innerHTML : '';
            // Un botón que llegó deshabilitado (medicamento agotado) se queda así
            const agotado = boton ? boton.disabled : false;

            form.addEventListener('submit', function (ev) {
                // Ya se envió: el segundo clic no cuenta
                if (form.dataset.enviando === '1') {
                    ev.preventDefault();
                    return;
                }
                const id   = parseInt((form.elements['producto_id'] || {}).value, 10);
                const cant = (form.elements['cantidad'] || {}).value;
                if (!(id > 0) || !/^\d+$/.test(String(cant)) || parseInt(cant, 10) < 1) {
                    ev.preventDefault();
                    alert('No se pudo agregar: los datos del medicamento no son válidos. Recarga la página.');
                    return;
                }
                form.dataset.enviando = '1';
                if (boton) {
                    // El botón no tiene name: deshabilitarlo no afecta al POST
                    boton.disabled = true;
                    boton.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Agregando…';
                }
            });

            // Al volver con "atrás" (o si el servidor tardó), el botón se libera
            window.addEventListener('pageshow', function () {
                form.dataset.enviando = '0';
                if (boton && !agotado) {
                    boton.disabled  = false;
                    boton.innerHTML = html;
                }
            });
        });
    })();
})();
