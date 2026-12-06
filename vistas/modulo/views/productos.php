<?php
// vistas/modulo/views/productos.php
// Vista: catálogo de productos
?>
<div class="fd-panel">
    <div class="fd-panel__header" style="background:linear-gradient(135deg,#78350F 0%,#92400E 100%);color:var(--fd-amarillo)">
        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" class="me-2" viewBox="0 0 16 16"><path d="M0 2.5A.5.5 0 0 1 .5 2H2a.5.5 0 0 1 .485.379L2.89 4H14.5a.5.5 0 0 1 .485.621l-1.5 6A.5.5 0 0 1 13 11H4a.5.5 0 0 1-.485-.379L1.61 3H.5a.5.5 0 0 1-.5-.5"/></svg>
        Catálogo de Productos
        <button class="fd-btn-primary ms-auto" onclick="abrirModalProducto()">
            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="currentColor" viewBox="0 0 16 16"><path d="M8 4a.5.5 0 0 1 .5.5v3h3a.5.5 0 0 1 0 1h-3v3a.5.5 0 0 1-1 0v-3h-3a.5.5 0 0 1 0-1h3v-3A.5.5 0 0 1 8 4"/></svg>
            Nuevo Producto
        </button>
    </div>
    <div class="fd-panel__body p-0">
        <?php if (empty($productos)): ?>
            <div class="mod-empty">
                <p>No hay productos registrados.</p>
                <button class="fd-btn-primary" onclick="abrirModalProducto()">Crear el primero</button>
            </div>
        <?php else: ?>
        <div class="table-responsive">
        <table class="fd-table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Código</th>
                    <th>Nombre</th>
                    <th>Productor</th>
                    <th class="text-center">Stock</th>
                    <th class="text-center">Vencimiento</th>
                    <th class="text-center">Depts.</th>
                    <th class="text-center">Estado</th>
                    <th class="text-center">Acciones</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($productos as $i => $pro): ?>
                <?php
                // ── Lógica de vencimiento ──────────────────────────
                $fechaVenc      = $pro['producto_fecha_vencimiento'] ?? null;
                $vencLabel      = '—';
                $vencStyle      = 'color:var(--texto-secundario)';
                $vencBadge      = '';
                if ($fechaVenc) {
                    $hoy        = new DateTime('today');
                    $vencDate   = new DateTime($fechaVenc);
                    $diff       = (int)$hoy->diff($vencDate)->days;
                    $isPast     = $vencDate < $hoy;
                    $vencLabel  = date('d/m/Y', strtotime($fechaVenc));

                    if ($isPast) {
                        $vencStyle = 'color:#DC2626;font-weight:700';
                        $vencBadge = '<span style="display:block;font-size:.65rem;color:#DC2626;font-weight:600;">⚠ Vencido</span>';
                    } elseif ($diff <= 30) {
                        $vencStyle = 'color:#B45309;font-weight:700';
                        $vencBadge = '<span style="display:block;font-size:.65rem;color:#B45309;font-weight:600;">⏳ Próximo</span>';
                    } else {
                        $vencStyle = 'color:var(--fd-verde);font-weight:600';
                    }
                }
                ?>
                <tr>
                    <td><span style="font-weight:600;color:var(--texto-secundario)"><?= $i + 1 ?></span></td>
                    <td><span class="badge-code"><?= Security::e($pro['producto_codigo']) ?></span></td>
                    <td>
                        <strong><?= Security::e($pro['producto_nombre']) ?></strong>
                        <?php if ($pro['producto_descripcion']): ?>
                        <div style="font-size:.73rem;color:var(--texto-secundario);max-width:200px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis">
                            <?= Security::e($pro['producto_descripcion']) ?>
                        </div>
                        <?php endif; ?>
                    </td>
                    <td style="font-size:.82rem"><?= Security::e($pro['productor_nombre'] ?? '—') ?></td>
                    <td class="text-center">
                        <?php
                        $stock = (int)$pro['producto_stock'];
                        $sc    = $stock > 50 ? 'var(--fd-verde)' : ($stock > 10 ? '#B45309' : '#DC2626');
                        ?>
                        <span style="font-weight:700;color:<?= $sc ?>"><?= $stock ?></span>
                    </td>
                    <td class="text-center" style="<?= $vencStyle ?>">
                        <?= $vencLabel ?>
                        <?= $vencBadge ?>
                    </td>
                    <td class="text-center">
                        <span class="badge-dep"><?= $pro['num_deps'] ?> dept.</span>
                    </td>
                    <td class="text-center">
                        <?= $pro['producto_activo']
                            ? '<span class="badge-activo">● Activo</span>'
                            : '<span class="badge-inactivo">○ Inactivo</span>' ?>
                    </td>
                    <td class="text-center">
                        <div class="d-flex gap-1 justify-content-center flex-wrap">
                            <button class="fd-btn-edit"
                                onclick="editarProducto(<?= $pro['producto_id'] ?>, <?= htmlspecialchars(json_encode($pro), ENT_QUOTES) ?>)">
                                 Editar
                            </button>
                            <button class="fd-btn-asignar"
                                onclick="abrirModalAsignar(<?= $pro['producto_id'] ?>, '<?= Security::e($pro['producto_nombre']) ?>')">
                                 Asignar
                            </button>
                            <button class="fd-btn-danger"
                                onclick="desactivarProducto(<?= $pro['producto_id'] ?>, '<?= Security::e($pro['producto_nombre']) ?>')">
                                Deshabilitar
                            </button>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- ═══════════════════════════════════════════════════════════
     MODAL: Crear / Editar Producto
════════════════════════════════════════════════════════════ -->
<div id="modalProducto" class="mod-modal" role="dialog" aria-modal="true" aria-labelledby="modalProductoTitulo" style="display:none">
    <div class="mod-modal__box">
        <div class="mod-modal__header">
            <span id="modalProductoTitulo">Nuevo Producto</span>
            <button class="mod-modal__close" onclick="cerrarModalProducto()" aria-label="Cerrar">✕</button>
        </div>
        <form id="formProducto" onsubmit="guardarProducto(event)">
            <input type="hidden" name="csrf_token"          value="<?= $csrf ?>">
            <input type="hidden" name="accion"              id="prodAccion" value="crear">
            <input type="hidden" name="producto_id"         id="prodId"     value="0">

            <div class="mod-modal__body">
                <div class="row g-3">

                    <!-- Nombre -->
                    <div class="col-12 col-md-8">
                        <label class="mod-label" for="prodNombre">Nombre <span class="text-danger">*</span></label>
                        <input type="text" id="prodNombre" name="producto_nombre"
                               class="mod-input" required placeholder="Ej. Paracetamol 500 mg">
                    </div>

                    <!-- Código -->
                    <div class="col-12 col-md-4">
                        <label class="mod-label" for="prodCodigo">Código <span class="text-danger">*</span></label>
                        <input type="text" id="prodCodigo" name="producto_codigo"
                               data-validar="codigo_modulo" data-validar-url="php/validar.php" data-validar-campo-excluir="#prodId"
                               class="mod-input" required placeholder="Ej. PAR500"
                               style="text-transform:uppercase">
                    </div>

                    <!-- Descripción -->
                    <div class="col-12">
                        <label class="mod-label" for="prodDescripcion">Descripción</label>
                        <textarea id="prodDescripcion" name="producto_descripcion"
                                  class="mod-input" rows="2"
                                  placeholder="Descripción opcional…"></textarea>
                    </div>

                    <!-- Precio -->
                    <div class="col-6 col-md-4">
                        <label class="mod-label" for="prodPrecio">Precio (RD$) <span class="text-danger">*</span></label>
                        <input type="number" id="prodPrecio" name="producto_precio"
                               class="mod-input" min="0" step="0.01" value="0.00" required>
                    </div>

                    <!-- Stock -->
                    <div class="col-6 col-md-4">
                        <label class="mod-label" for="prodStock">Stock</label>
                        <input type="number" id="prodStock" name="producto_stock"
                               class="mod-input" min="0" value="0">
                    </div>

                    <!-- Fecha de vencimiento -->
                    <div class="col-12 col-md-4">
                        <label class="mod-label" for="prodFechaVencimiento">
                            📅 Fecha de Vencimiento
                        </label>
                        <input type="date" id="prodFechaVencimiento" name="producto_fecha_vencimiento"
                               class="mod-input">
                        <small style="color:var(--texto-secundario);font-size:.72rem">Dejar en blanco si no aplica.</small>
                    </div>

                    <!-- Productor -->
                    <div class="col-12 col-md-6">
                        <label class="mod-label" for="prodProductor">Productor</label>
                        <select id="prodProductor" name="productor_id" class="mod-input">
                            <option value="">— Sin productor —</option>
                            <?php foreach ($productores as $pr): ?>
                            <option value="<?= $pr['productor_id'] ?>"><?= Security::e($pr['productor_nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Estado (solo en edición) -->
                    <div class="col-12 col-md-6" id="prodActivoWrap" style="display:none">
                        <label class="mod-label" for="prodActivo">Estado</label>
                        <select id="prodActivo" name="producto_activo" class="mod-input">
                            <option value="1">● Activo</option>
                            <option value="0">○ Inactivo</option>
                        </select>
                    </div>

                </div><!-- /row -->
            </div><!-- /modal-body -->

            <div class="mod-modal__footer">
                <button type="button" class="fd-btn-secondary" onclick="cerrarModalProducto()">Cancelar</button>
                <button type="submit" class="fd-btn-primary" id="btnGuardarProducto">Guardar</button>
            </div>
        </form>
    </div>
</div>

<script>
/* ── Modal helpers ───────────────────────────────────────── */
function abrirModalProducto() {
    document.getElementById('modalProductoTitulo').textContent = 'Nuevo Producto';
    document.getElementById('prodAccion').value  = 'crear';
    document.getElementById('prodId').value      = '0';
    document.getElementById('formProducto').reset();
    document.getElementById('prodActivoWrap').style.display = 'none';
    document.getElementById('modalProducto').style.display  = 'flex';
}

function cerrarModalProducto() {
    document.getElementById('modalProducto').style.display = 'none';
}

function editarProducto(id, datos) {
    document.getElementById('modalProductoTitulo').textContent = 'Editar Producto';
    document.getElementById('prodAccion').value              = 'editar';
    document.getElementById('prodId').value                  = id;
    document.getElementById('prodNombre').value              = datos.producto_nombre        ?? '';
    document.getElementById('prodDescripcion').value         = datos.producto_descripcion   ?? '';
    document.getElementById('prodCodigo').value              = datos.producto_codigo        ?? '';
    document.getElementById('prodPrecio').value              = datos.producto_precio        ?? '0.00';
    document.getElementById('prodStock').value               = datos.producto_stock         ?? '0';
    document.getElementById('prodFechaVencimiento').value    = datos.producto_fecha_vencimiento ?? '';
    document.getElementById('prodProductor').value           = datos.productor_id           ?? '';
    document.getElementById('prodActivo').value              = datos.producto_activo        ?? '1';
    document.getElementById('prodActivoWrap').style.display = 'block';
    document.getElementById('modalProducto').style.display  = 'flex';
}

/* ── Guardar (AJAX) ──────────────────────────────────────── */
function guardarProducto(e) {
    e.preventDefault();
    const btn  = document.getElementById('btnGuardarProducto');
    const data = new FormData(document.getElementById('formProducto'));
    btn.disabled    = true;
    btn.textContent = 'Guardando…';

    fetch('php/modulo/productos.php', { method: 'POST', body: data })
        .then(r => r.json())
        .then(res => {
            if (res.ok) {
                cerrarModalProducto();
                location.reload();
            } else {
                alert('Error: ' + (res.msg || res.message || 'Error desconocido'));
            }
        })
        .catch(err => alert('Error de conexión: ' + err))
        .finally(() => { btn.disabled = false; btn.textContent = 'Guardar'; });
}

/* ── Deshabilitar (v18: ya no se eliminan) ───────────────── */
function desactivarProducto(id, nombre) {
    if (!confirm('¿Deshabilitar el producto "' + nombre + '"?\n\nQuedará en el historial y se puede reactivar desde «Editar». No se borra nada.')) return;
    const fd = new FormData();
    fd.append('csrf_token',  document.querySelector('#formProducto [name=csrf_token]').value);
    fd.append('accion',      'desactivar');
    fd.append('producto_id', id);

    fetch('php/modulo/productos.php', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            if (res.ok) location.reload();
            else alert('Error: ' + (res.msg || res.message || 'Error desconocido'));
        })
        .catch(err => alert('Error de conexión: ' + err));
}
</script>
