/**
 * js/validacion_ajax.js — Farmacia
 * VALIDACIÓN EN VIVO (AJAX) para cualquier campo con data-validar.
 *
 * Uso en el HTML:
 *   <input data-validar="usuario">                     tipo de php/validar.php
 *   data-validar-param-excluir="5"                     parámetro fijo  (excluir=5)
 *   data-validar-campo-producto="#lote_producto"       parámetro leído de otro campo
 *   data-validar-normalizar                            al salir, escribe el valor normalizado
 *   data-validar-url="php/validar.php"                 dirección del servicio (opcional)
 *
 * Cómo trabaja:
 *   - Consulta 400 ms después de dejar de escribir, o al salir del campo.
 *   - Muestra el mensaje debajo del campo (verde, rojo o ámbar si es solo
 *     un aviso que no bloquea) y marca
 *     data-validar-estado = pendiente | valido | invalido | error.
 *   - Al enviar el formulario: si un campo está "invalido" no deja enviar;
 *     si está "pendiente", espera la respuesta y luego decide.
 *   - Si la consulta falla, no bloquea: el servidor valida al guardar.
 *   - Avisa a la página con el evento "fd:validado" en el campo.
 */
(function () {
    'use strict';

    const ESPERA_MS = 400;
    const URL_DEF   = 'php/validar.php';
    const temporizadores = new WeakMap();
    const consultas      = new WeakMap();   // promesa en curso por campo
    const ultimos        = new WeakMap();   // última consulta hecha (clave)

    function mensajeDe(input) {
        let el = input._fdMensaje;
        if (!el) {
            el = document.createElement('div');
            el.className = 'fd-validacion-ajax';
            el.setAttribute('aria-live', 'polite');
            el.style.cssText = 'font-size:.8rem;margin-top:.3rem;font-weight:600;display:none';
            (input.closest('.input-group') || input).insertAdjacentElement('afterend', el);
            input._fdMensaje = el;
        }
        return el;
    }

    // aviso = true: dato válido pero con advertencia (ámbar, no bloquea el envío)
    function pintar(input, estado, texto, aviso) {
        input.dataset.validarEstado = estado;
        input.dataset.validarAviso = aviso ? '1' : '0';
        input.classList.toggle('is-invalid', estado === 'invalido');
        input.classList.toggle('is-valid', estado === 'valido' && !!texto && !aviso);
        const el = mensajeDe(input);
        el.textContent = texto ? (aviso ? '⚠ ' : '') + texto : '';
        el.style.display = texto && estado !== 'error' ? '' : 'none';
        el.style.color = estado === 'invalido' ? '#DC2626'
            : (estado === 'pendiente' ? '#64748B' : (aviso ? '#B45309' : '#16A34A'));
        input.dispatchEvent(new CustomEvent('fd:validado', { bubbles: true, detail: { estado: estado, mensaje: texto } }));
    }

    function parametros(input) {
        const p = new URLSearchParams();
        p.set('tipo', input.dataset.validar);
        p.set('valor', input.value.trim());
        Object.keys(input.dataset).forEach(function (k) {
            if (k.indexOf('validarParam') === 0 && k.length > 12) {
                const nombre = k.charAt(12).toLowerCase() + k.slice(13);
                p.set(nombre, input.dataset[k]);
            } else if (k.indexOf('validarCampo') === 0 && k.length > 12) {
                const nombre = k.charAt(12).toLowerCase() + k.slice(13);
                const otro = document.querySelector(input.dataset[k]);
                p.set(nombre, otro ? otro.value : '');
            }
        });
        return p;
    }

    function validar(input) {
        clearTimeout(temporizadores.get(input));
        const valor = input.value.trim();
        if (valor === '') {
            ultimos.delete(input);
            pintar(input, '', '');
            return Promise.resolve('');
        }
        const params = parametros(input);
        const clave  = params.toString();
        if (ultimos.get(input) === clave && consultas.has(input)) {
            return consultas.get(input);
        }
        ultimos.set(input, clave);
        pintar(input, 'pendiente', 'Comprobando…');
        const url = (input.dataset.validarUrl || URL_DEF) + '?' + clave;
        const promesa = fetch(url, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) { return r.json().then(function (d) { return { status: r.status, d: d }; }); })
            .then(function (res) {
                if (ultimos.get(input) !== clave) return input.dataset.validarEstado;  // llegó tarde
                if (res.status !== 200 || res.d.valido === null || res.d.valido === undefined) {
                    pintar(input, 'error', '');
                    return 'error';
                }
                input._fdNormalizado = res.d.normalizado || '';
                pintar(input, res.d.valido ? 'valido' : 'invalido', res.d.mensaje || '', !!(res.d.valido && res.d.aviso));
                return input.dataset.validarEstado;
            })
            .catch(function () { pintar(input, 'error', ''); return 'error'; });
        consultas.set(input, promesa);
        return promesa;
    }

    function programar(input) {
        clearTimeout(temporizadores.get(input));
        input.dataset.validarEstado = 'pendiente';
        temporizadores.set(input, setTimeout(function () { validar(input); }, ESPERA_MS));
    }

    document.addEventListener('input', function (ev) {
        if (ev.target.matches && ev.target.matches('[data-validar]')) programar(ev.target);
    });
    document.addEventListener('focusout', function (ev) {
        const input = ev.target;
        if (!(input.matches && input.matches('[data-validar]'))) return;
        validar(input).then(function () {
            if (input.hasAttribute('data-validar-normalizar') && input._fdNormalizado
                && input.dataset.validarEstado === 'valido') {
                input.value = input._fdNormalizado;
            }
        });
    });
    // Si cambia un campo del que depende otro (p. ej. el medicamento del lote),
    // se vuelve a comprobar
    document.addEventListener('change', function (ev) {
        if (!ev.target.matches) return;
        document.querySelectorAll('[data-validar]').forEach(function (input) {
            Object.keys(input.dataset).forEach(function (k) {
                if (k.indexOf('validarCampo') === 0 && ev.target.matches(input.dataset[k]) && input.value.trim() !== '') {
                    ultimos.delete(input);
                    validar(input);
                }
            });
        });
    });

    // Antes de enviar: nada inválido ni pendiente (se escucha en captura
    // para decidir antes que los demás scripts de la página)
    document.addEventListener('submit', function (ev) {
        const form = ev.target;
        if (form.dataset.fdValidado === '1') { delete form.dataset.fdValidado; return; }
        const campos = Array.from(form.querySelectorAll('[data-validar]'))
            .filter(function (c) { return !c.disabled && c.offsetParent !== null && c.value.trim() !== ''; });
        if (!campos.length) return;
        const invalido = campos.find(function (c) { return c.dataset.validarEstado === 'invalido'; });
        const pendientes = campos.filter(function (c) {
            return c.dataset.validarEstado === 'pendiente' || !c.dataset.validarEstado;
        });
        if (!invalido && !pendientes.length) return;
        ev.preventDefault();
        ev.stopImmediatePropagation();
        if (invalido) { invalido.focus(); return; }
        Promise.all(pendientes.map(validar)).then(function () {
            const malo = campos.find(function (c) { return c.dataset.validarEstado === 'invalido'; });
            if (malo) { malo.focus(); return; }
            form.dataset.fdValidado = '1';
            if (form.requestSubmit) form.requestSubmit(ev.submitter || undefined); else form.submit();
        });
    }, true);

    // Validar al cargar los campos que ya traen valor (al editar)
    function inicial() {
        document.querySelectorAll('[data-validar]').forEach(function (input) {
            if (input.value.trim() !== '' && !input.disabled) validar(input);
        });
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', inicial); else inicial();

    window.FDValidar = { validar: validar };
})();
