/**
 * js/producto_validacion.js — Farmacia (v6)
 * Validación de FORMATO del formulario de medicamento
 * (vistas/producto_form.php, <form id="formProducto">).
 *
 * Cada campo tiene una regla que devuelve uno de tres niveles:
 *   error → el campo se pone rojo y el formulario NO se envía
 *   aviso → el campo se pone ámbar, pero se puede guardar igual
 *   ok    → el campo se pone verde
 *
 * Se revisa un campo al salir de él y, desde entonces, mientras se
 * escribe. Al pulsar Guardar se revisan todos (función validar() del
 * formulario). El servidor, php/producto_guardar.php, valida igual:
 * este script solo adelanta los avisos.
 *
 * Datos que el formulario le pasa en atributos data-*:
 *   data-hoy          fecha de hoy del servidor (AAAA-MM-DD)
 *   data-max-foto-kb  peso máximo de la foto (UPLOAD_MAX_KB)
 */
(function () {
    'use strict';

    const form = document.getElementById('formProducto');
    if (!form) return;

    // Este script toma el control: se apagan los globos nativos del navegador
    // (required, min, pattern), que bloqueaban el envío antes de llegar a
    // validar() y casi no se notaban. Si el script no carga, siguen activos.
    form.noValidate = true;

    const HOY         = form.dataset.hoy || new Date().toISOString().slice(0, 10);
    const MAX_FOTO_KB = parseInt(form.dataset.maxFotoKb, 10) || 3072;
    const MAX_DESC    = 2000;

    const ERROR = 'error', AVISO = 'aviso', OK = 'ok', INFO = 'info';
    const res = (nivel, texto) => ({ nivel: nivel, texto: texto || '' });

    // Dígito verificador EAN-13: los 12 primeros dígitos se multiplican
    // alternando 1 y 3; el dígito 13 es lo que falta para la siguiente decena.
    function digitoEan13(codigo) {
        let suma = 0;
        for (let i = 0; i < 12; i++) suma += Number(codigo[i]) * (i % 2 === 0 ? 1 : 3);
        return (10 - (suma % 10)) % 10;
    }

    // Número entero de 0 en adelante (stock)
    function entero(valor, obligatorio, nombre) {
        if (valor === '') return obligatorio ? res(ERROR, 'Escribe el ' + nombre + '.') : null;
        if (!/^\d+$/.test(valor)) return res(ERROR, 'Debe ser un número entero sin decimales, 0 o más.');
        return res(OK);
    }

    // Precio con hasta 2 decimales (mismo patrón que el servidor)
    function precio(valor) {
        return /^\d{1,10}(\.\d{1,2})?$/.test(valor);
    }

    // ── Reglas por nombre de campo ───────────────────────────
    // Cada una recibe (valor, input) y devuelve res(...) o null (nada que decir).
    const REGLAS = {
        producto_codigo: function (v) {
            if (v === '') return res(ERROR, 'Escribe el código de barras.');
            if (!/^\d+$/.test(v)) return res(ERROR, 'Solo números, sin espacios, guiones ni letras.');
            if (v.length > 13) return res(ERROR, 'Máximo 13 dígitos.');
            if (v.length === 13 && digitoEan13(v) !== Number(v[12])) {
                return res(AVISO, 'El último dígito no cuadra con un código EAN-13. Si lo escribiste a mano, revisa que no haya un número mal tecleado.');
            }
            return res(OK);
        },

        producto_nombre: function (v) {
            if (v === '') return res(ERROR, 'Escribe el nombre del medicamento.');
            if (v.length < 3) return res(ERROR, 'El nombre debe tener al menos 3 caracteres.');
            if (v.length > 120) return res(ERROR, 'Máximo 120 caracteres.');
            const raros = v.replace(/[A-Za-z0-9À-ÿ().,$#\-\/ ]/g, '');
            if (raros) {
                return res(ERROR, 'Carácter no permitido: ' + Array.from(new Set(raros)).join(' ')
                    + ' — usa letras, números y . , ( ) - / # $');
            }
            return res(OK);
        },

        categoria_id: function (v) {
            if (v === '' || v === '0') return res(ERROR, 'Elige una categoría.');
            return res(OK);
        },

        producto_precio: function (v) {
            if (v === '') return res(ERROR, 'Escribe el precio en dólares.');
            if (!precio(v)) return res(ERROR, 'Escribe un precio como 5.50 (hasta 2 decimales).');
            if (parseFloat(v) <= 0) return res(ERROR, 'El precio debe ser mayor que 0.');
            return res(OK);
        },

        producto_precio_bs: function (v) {
            if (v === '') return null;   // opcional: se calcula con la tasa
            if (!precio(v)) return res(ERROR, 'Escribe un monto como 4378.25 (hasta 2 decimales).');
            return res(OK);
        },

        producto_stock: function (v) {
            return entero(v, true, 'stock inicial');
        },

        producto_stock_minimo: function (v) {
            return entero(v, false, 'stock mínimo');
        },

        concentracion: function (v) {
            if (v === '') return null;
            // Número + unidad, y opcionalmente "/ número unidad": 500 mg, 0,5%, 250mg/5ml, 500GM
            const patron = /^\d+([.,]\d+)?\s*[A-Za-zµÀ-ÿ%]+(\s*\/\s*(\d+([.,]\d+)?)?\s*[A-Za-z%]+)?$/;
            if (!patron.test(v)) return res(AVISO, 'Formato sugerido: número y unidad, por ejemplo 500 mg o 250 mg/5 ml.');
            return res(OK);
        },

        fecha_vencimiento: function (v) {
            if (v === '') return null;
            if (!/^\d{4}-\d{2}-\d{2}$/.test(v)) return res(ERROR, 'La fecha no es válida.');
            if (v < HOY) return res(ERROR, 'Esa fecha ya pasó: el lote estaría vencido.');
            return res(OK);
        },

        producto_foto: function (v, input) {
            const archivo = input.files && input.files[0];
            if (!archivo) return null;
            if (['image/jpeg', 'image/png'].indexOf(archivo.type) === -1) {
                return res(ERROR, 'La imagen debe ser JPG o PNG.');
            }
            if (archivo.size > MAX_FOTO_KB * 1024) {
                const mb = (archivo.size / 1048576).toFixed(1).replace('.', ',');
                return res(ERROR, 'La imagen pesa ' + mb + ' MB; el máximo es ' + Math.round(MAX_FOTO_KB / 1024) + ' MB.');
            }
            return res(OK, archivo.name);
        },

        producto_descripcion: function (v) {
            const quedan = MAX_DESC - v.length;
            if (quedan < 0) return res(ERROR, 'Sobran ' + (-quedan) + ' caracteres (máximo ' + MAX_DESC + ').');
            return res(INFO, 'Quedan ' + quedan + ' caracteres.');
        },
    };

    // ── Mostrar el resultado junto al campo ─────────────────
    const tocados = new WeakSet();

    function mensajeDe(input) {
        if (input._fdMensaje) return input._fdMensaje;
        const msg = document.createElement('div');
        msg.className = 'fd-validacion';
        msg.setAttribute('aria-live', 'polite');
        // Debajo del grupo con ícono, o de la zona de la foto, o del propio campo
        const ancla = input.closest('.input-group') || input.closest('#dropzone') || input;
        ancla.insertAdjacentElement('afterend', msg);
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
        // Un código marcado como repetido por js/producto_codigo.js sigue en rojo
        if (input.dataset.repetido === '1') {
            input.classList.remove('is-valid', 'fd-campo-aviso');
            input.classList.add('is-invalid');
        }
        if (r.texto) {
            msg.classList.add('fd-validacion--' + r.nivel);
            msg.textContent = r.texto;
        }
    }

    function revisar(input) {
        const regla = REGLAS[input.name];
        if (!regla || input.disabled) return null;
        // Un número que el navegador no entiende ("5,5,0") llega vacío: se avisa aparte
        if (input.validity && input.validity.badInput) return res(ERROR, 'Escribe solo números.');
        return regla(input.value.trim(), input);
    }

    function campos() {
        return Object.keys(REGLAS)
            .map(nombre => form.elements[nombre])
            .filter(input => input && input.nodeType === 1 && !input.disabled);
    }

    campos().forEach(function (input) {
        const alSalir = function () {
            tocados.add(input);
            mostrar(input, revisar(input));
        };
        input.addEventListener('blur', alSalir);
        input.addEventListener('change', alSalir);
        input.addEventListener('input', function () {
            // Mientras se escribe solo se revisa lo ya tocado (no se regaña antes de tiempo);
            // el contador de la descripción siempre se actualiza
            if (tocados.has(input) || input.name === 'producto_descripcion') {
                mostrar(input, revisar(input));
            }
        });
    });

    // El precio en Bs. lo rellena otro script al escribir el precio en USD:
    // si ya estaba marcado, se vuelve a revisar
    const precioUsd = form.elements['producto_precio'];
    const precioBs  = form.elements['producto_precio_bs'];
    if (precioUsd && precioBs) {
        precioUsd.addEventListener('input', function () {
            if (tocados.has(precioBs)) mostrar(precioBs, revisar(precioBs));
        });
    }

    // Contador inicial de la descripción
    if (form.elements['producto_descripcion']) {
        mostrar(form.elements['producto_descripcion'], revisar(form.elements['producto_descripcion']));
    }

    // ── Revisión completa al guardar ─────────────────────────
    const resumen = document.createElement('div');
    resumen.className = 'alert alert-danger py-2 px-3 mb-3';
    resumen.setAttribute('role', 'alert');
    resumen.style.display = 'none';
    const botones = form.querySelector('button[type="submit"]');
    (botones ? botones.parentElement : form).insertAdjacentElement('beforebegin', resumen);

    function validarTodo() {
        const conError = [];
        campos().forEach(function (input) {
            tocados.add(input);
            const r = revisar(input);
            mostrar(input, r);
            if (r && r.nivel === ERROR) conError.push(input);
        });

        // Código repetido: lo marca js/producto_codigo.js tras consultar al servidor
        const codigo = form.elements['producto_codigo'];
        if (codigo && codigo.dataset.repetido === '1' && conError.indexOf(codigo) === -1) {
            codigo.classList.add('is-invalid');
            conError.unshift(codigo);
        }

        if (!conError.length) {
            resumen.style.display = 'none';
            return true;
        }
        resumen.textContent = conError.length === 1
            ? 'Hay 1 campo por corregir antes de guardar.'
            : 'Hay ' + conError.length + ' campos por corregir antes de guardar.';
        resumen.style.display = '';
        conError[0].scrollIntoView({ behavior: 'smooth', block: 'center' });
        conError[0].focus({ preventScroll: true });
        return false;
    }

    // Vuelve a pintar un campo ya tocado (lo usa js/producto_codigo.js)
    function actualizar(input) {
        if (tocados.has(input)) mostrar(input, revisar(input));
    }

    window.FDValidacionProducto = {
        validarTodo: validarTodo,
        actualizar: actualizar,
        revisar: revisar,
        digitoEan13: digitoEan13,
    };
})();


/* ============================================================
   SEGUNDA PARTE: consulta del codigo de barras repetido (fetch)
   ============================================================ */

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
