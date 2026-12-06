<?php
/**
 * vistas/modulo/views/layout/footer.php
 * Footer unificado con el design system de Farmacia.
 * Cierra main, container, incluye JS de Bootstrap y el script del dropdown de perfil.
 */
?>
    </div><!-- /container-fluid -->
</main>

<!-- TOAST -->
<div id="mod-toast" role="alert" aria-live="polite"></div>

<!-- Bootstrap JS local -->
<script src="js/bootstrap.bundle.min.js"></script>
<!-- Validación en vivo (AJAX) del sistema: código de departamento único -->
<script src="js/validacion_ajax.js"></script>

<!-- MODALES -->
<?php include __DIR__ . '/modales.php'; ?>

<!-- JS del módulo (funciones CRUD, toast, modales) -->
<script>
const CSRF  = <?= json_encode($csrf ?? '') ?>;
const API   = {
    departamentos : 'php/modulo/departamentos.php',
    productores   : 'php/modulo/productores.php',
    productos     : 'php/modulo/productos.php',
    asignaciones  : 'php/modulo/asignaciones.php',
};

// ── Toast ──────────────────────────────────────────────────
function showToast(msg, ok = true) {
    const t = document.getElementById('mod-toast');
    t.className = ok ? 'show ok' : 'show err';
    t.innerHTML = (ok ? '✅' : '❌') + ' ' + msg;
    clearTimeout(t._timer);
    t._timer = setTimeout(() => t.classList.remove('show'), 3800);
}

// ── Modal helpers ──────────────────────────────────────────
function abrirModal(id) {
    document.getElementById(id).classList.add('open');
    document.body.style.overflow = 'hidden';
}
function cerrarModal(id) {
    document.getElementById(id).classList.remove('open');
    document.body.style.overflow = '';
}
document.querySelectorAll('.mod-modal-overlay').forEach(o =>
    o.addEventListener('click', e => { if (e.target === o) cerrarModal(o.id); })
);
document.addEventListener('keydown', e => {
    if (e.key === 'Escape')
        document.querySelectorAll('.mod-modal-overlay.open').forEach(m => cerrarModal(m.id));
});

// ── Fetch helper ───────────────────────────────────────────
async function apiPost(endpoint, formData) {
    const r = await fetch(endpoint, { method: 'POST', body: formData });
    return r.json();
}

// ══════════════════════════════════════════════════════════
// DEPARTAMENTOS
// ══════════════════════════════════════════════════════════
function abrirModalDep() {
    document.getElementById('form-dep').reset();
    document.getElementById('dep-accion').value = 'crear';
    document.getElementById('dep-id').value = '';
    document.getElementById('modal-dep-title').textContent = 'Nuevo Departamento';
    document.getElementById('dep-activo-wrap').style.display = 'none';
    abrirModal('modal-dep');
    setTimeout(() => document.getElementById('dep-nombre').focus(), 150);
}
function editarDep(id, data) {
    document.getElementById('dep-accion').value      = 'editar';
    document.getElementById('dep-id').value          = id;
    document.getElementById('dep-nombre').value      = data.departamento_nombre;
    document.getElementById('dep-codigo').value      = data.departamento_codigo;
    document.getElementById('dep-descripcion').value = data.departamento_descripcion || '';
    document.getElementById('dep-activo').checked    = data.departamento_activo == 1;
    document.getElementById('dep-activo-wrap').style.display = 'block';
    document.getElementById('modal-dep-title').textContent = 'Editar Departamento';
    abrirModal('modal-dep');
}
async function submitDep(e) {
    e.preventDefault();
    const res = await apiPost(API.departamentos, new FormData(e.target));
    showToast(res.msg, res.ok);
    if (res.ok) { cerrarModal('modal-dep'); setTimeout(() => location.reload(), 900); }
}
// v18: los departamentos ya no se eliminan; se DESHABILITAN y su
// mercancía vuelve al almacén. Reactivar está en «Editar».
async function desactivarDep(id, nombre) {
    if (!confirm(`¿Deshabilitar el departamento "${nombre}"?\n\nSu mercancía volverá al almacén y dejará de ofrecerse como destino de traslados. El historial se conserva y se puede reactivar desde «Editar».`)) return;
    const fd = new FormData();
    fd.append('accion', 'desactivar'); fd.append('csrf_token', CSRF); fd.append('departamento_id', id);
    const res = await apiPost(API.departamentos, fd);
    showToast(res.msg, res.ok);
    if (res.ok) setTimeout(() => location.reload(), 1200);
}

// ══════════════════════════════════════════════════════════
// PRODUCTORES
// ══════════════════════════════════════════════════════════
function abrirModalProductor() {
    document.getElementById('form-productor').reset();
    document.getElementById('prodr-accion').value = 'crear';
    document.getElementById('prodr-id').value = '';
    document.getElementById('modal-prod-title').textContent = 'Nuevo Productor';
    document.getElementById('prodr-activo-wrap').style.display = 'none';
    abrirModal('modal-productor');
    setTimeout(() => document.getElementById('prodr-nombre').focus(), 150);
}
function editarProductor(id, data) {
    document.getElementById('prodr-accion').value    = 'editar';
    document.getElementById('prodr-id').value        = id;
    document.getElementById('prodr-nombre').value    = data.productor_nombre;
    document.getElementById('prodr-contacto').value  = data.productor_contacto || '';
    document.getElementById('prodr-email').value     = data.productor_email    || '';
    document.getElementById('prodr-telefono').value  = data.productor_telefono || '';
    document.getElementById('prodr-pais').value      = data.productor_pais     || '';
    document.getElementById('prodr-activo').checked  = data.productor_activo == 1;
    document.getElementById('prodr-activo-wrap').style.display = 'block';
    document.getElementById('modal-prod-title').textContent = 'Editar Productor';
    abrirModal('modal-productor');
}
async function submitProductor(e) {
    e.preventDefault();
    const res = await apiPost(API.productores, new FormData(e.target));
    showToast(res.msg, res.ok);
    if (res.ok) { cerrarModal('modal-productor'); setTimeout(() => location.reload(), 900); }
}
// v18: los productores ya no se eliminan; se DESHABILITAN y quedan
// en el historial con sus productos asociados. Reactivar: «Editar».
async function desactivarProductor(id, nombre) {
    if (!confirm(`¿Deshabilitar el productor "${nombre}"?\n\nQuedará en el historial (con sus productos asociados, si los tiene) y se puede reactivar desde «Editar». No se borra nada.`)) return;
    const fd = new FormData();
    fd.append('accion', 'desactivar'); fd.append('csrf_token', CSRF); fd.append('productor_id', id);
    const res = await apiPost(API.productores, fd);
    showToast(res.msg, res.ok);
    if (res.ok) setTimeout(() => location.reload(), 1200);
}

// ══════════════════════════════════════════════════════════
// PRODUCTOS
// ══════════════════════════════════════════════════════════
function abrirModalProducto() {
    document.getElementById('form-producto').reset();
    document.getElementById('prods-accion').value = 'crear';
    document.getElementById('prods-id').value = '';
    document.getElementById('modal-prods-title').textContent = 'Nuevo Producto';
    document.getElementById('prods-activo-wrap').style.display = 'none';
    abrirModal('modal-producto');
    setTimeout(() => document.getElementById('prods-nombre').focus(), 150);
}
function editarProducto(id, data) {
    document.getElementById('prods-accion').value            = 'editar';
    document.getElementById('prods-id').value                = id;
    document.getElementById('prods-nombre').value            = data.producto_nombre;
    document.getElementById('prods-codigo').value            = data.producto_codigo;
    document.getElementById('prods-stock').value             = data.producto_stock;
    document.getElementById('prods-descripcion').value       = data.producto_descripcion || '';
    document.getElementById('prods-fecha-vencimiento').value = data.producto_fecha_vencimiento || '';
    document.getElementById('prods-activo').checked          = data.producto_activo == 1;
    document.getElementById('prods-activo-wrap').style.display = 'block';
    document.getElementById('modal-prods-title').textContent = 'Editar Producto';
    document.getElementById('prods-productor').value         = data.productor_id || '';
    abrirModal('modal-producto');
}
async function submitProducto(e) {
    e.preventDefault();
    const res = await apiPost(API.productos, new FormData(e.target));
    showToast(res.msg, res.ok);
    if (res.ok) { cerrarModal('modal-producto'); setTimeout(() => location.reload(), 900); }
}
// v18: los productos ya no se eliminan; se DESHABILITAN.
async function desactivarProducto(id, nombre) {
    if (!confirm(`¿Deshabilitar el producto "${nombre}"?\n\nQuedará en el historial y se puede reactivar desde «Editar». No se borra nada.`)) return;
    const fd = new FormData();
    fd.append('accion', 'desactivar'); fd.append('csrf_token', CSRF); fd.append('producto_id', id);
    const res = await apiPost(API.productos, fd);
    showToast(res.msg, res.ok);
    if (res.ok) setTimeout(() => location.reload(), 1200);
}

// ══════════════════════════════════════════════════════════
// ASIGNACIONES
// ══════════════════════════════════════════════════════════
async function abrirModalAsignar(productoId, productoNombre) {
    document.getElementById('asig-producto-id').value = productoId;
    document.getElementById('asig-producto-nombre').textContent = productoNombre;
    document.querySelectorAll('#dep-checkbox-list input[type="checkbox"]').forEach(c => c.checked = false);
    try {
        const fd = new FormData();
        fd.append('accion', 'obtener'); fd.append('csrf_token', CSRF); fd.append('producto_id', productoId);
        const res = await apiPost(API.asignaciones, fd);
        if (res.ok && res.data)
            res.data.forEach(a => {
                const chk = document.getElementById('dep-chk-' + a.departamento_id);
                if (chk) chk.checked = true;
            });
    } catch (_) {}
    abrirModal('modal-asignar');
}
async function submitAsignar(e) {
    e.preventDefault();
    const res = await apiPost(API.asignaciones, new FormData(e.target));
    showToast(res.ok ? `Asignación guardada (${res.count} departamento${res.count !== 1 ? 's' : ''}).` : res.msg, res.ok);
    if (res.ok) { cerrarModal('modal-asignar'); setTimeout(() => location.reload(), 1000); }
}
async function quitarAsignacion(pdId, nombre) {
    if (!confirm(`¿Quitar "${nombre}" de este departamento?`)) return;
    const fd = new FormData();
    fd.append('accion', 'quitar'); fd.append('csrf_token', CSRF); fd.append('pd_id', pdId);
    const res = await apiPost(API.asignaciones, fd);
    showToast(res.msg, res.ok);
    if (res.ok) setTimeout(() => location.reload(), 900);
}
</script>

<!-- JS del dropdown de perfil (mismo que en index.php) -->
<script>
(function () {
    // ── Cerrar dropdown al hacer clic fuera ──────────────────
    document.addEventListener('click', function (e) {
        const dd = document.getElementById('profileDropdownMod');
        const menu = dd?.nextElementSibling;
        if (!dd || !menu) return;
        if (!dd.contains(e.target) && !menu.contains(e.target)) {
            const bsDD = bootstrap.Dropdown.getInstance(dd);
            if (bsDD) bsDD.hide();
        }
    });

    // ── Toggle del panel de Perfil (sin cerrar el dropdown) ──
    const btnPerfil  = document.getElementById('btnPerfilToggleMod');
    const panelPerfil = document.getElementById('perfilPanelMod');
    const chevron    = btnPerfil?.querySelector('.fd-profile-dropdown__chevron');

    if (btnPerfil && panelPerfil) {
        btnPerfil.addEventListener('click', function (e) {
            e.stopPropagation();
            const abierto = panelPerfil.style.display !== 'none';
            if (abierto) {
                panelPerfil.style.maxHeight = panelPerfil.scrollHeight + 'px';
                panelPerfil.style.overflow  = 'hidden';
                requestAnimationFrame(() => {
                    panelPerfil.style.transition = 'max-height .3s ease, opacity .25s ease';
                    panelPerfil.style.maxHeight  = '0';
                    panelPerfil.style.opacity    = '0';
                });
                setTimeout(() => {
                    panelPerfil.style.display = 'none';
                    panelPerfil.style.transition = '';
                    panelPerfil.style.opacity    = '';
                    panelPerfil.style.maxHeight  = '';
                    panelPerfil.style.overflow   = '';
                }, 300);
                btnPerfil.setAttribute('aria-expanded', 'false');
                if (chevron) chevron.style.transform = '';
            } else {
                panelPerfil.style.display   = 'block';
                panelPerfil.style.overflow  = 'hidden';
                panelPerfil.style.maxHeight = '0';
                panelPerfil.style.opacity   = '0';
                requestAnimationFrame(() => {
                    panelPerfil.style.transition = 'max-height .3s ease, opacity .25s ease';
                    panelPerfil.style.maxHeight  = panelPerfil.scrollHeight + 'px';
                    panelPerfil.style.opacity    = '1';
                });
                setTimeout(() => {
                    panelPerfil.style.transition = '';
                    panelPerfil.style.maxHeight  = '';
                    panelPerfil.style.overflow   = '';
                }, 300);
                btnPerfil.setAttribute('aria-expanded', 'true');
                if (chevron) chevron.style.transform = 'rotate(180deg)';
            }
        });
    }

    // ── Al cerrar el dropdown, colapsar el panel de perfil ───
    const ddBtn = document.getElementById('profileDropdownMod');
    if (ddBtn) {
        ddBtn.addEventListener('hidden.bs.dropdown', function () {
            if (panelPerfil && panelPerfil.style.display !== 'none') {
                panelPerfil.style.display = 'none';
                if (btnPerfil) btnPerfil.setAttribute('aria-expanded', 'false');
                if (chevron) chevron.style.transform = '';
            }
        });
    }
})();
</script>

</body>
</html>
