<?php
// vistas/modulo/views/layout/modales.php
// Todos los modales HTML del módulo
$csrf = Security::token();
?>

<!-- ── Modal: Departamento ──────────────────────────────── -->
<div class="mod-modal-overlay" id="modal-dep" role="dialog" aria-labelledby="modal-dep-title">
    <div class="mod-modal">
        <div class="mod-modal-header">
            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor" viewBox="0 0 16 16"><path d="M8.354 1.146a.5.5 0 0 0-.708 0l-6 6A.5.5 0 0 0 1.5 7.5v7a.5.5 0 0 0 .5.5h4.5a.5.5 0 0 0 .5-.5v-4h2v4a.5.5 0 0 0 .5.5H14a.5.5 0 0 0 .5-.5v-7a.5.5 0 0 0-.146-.354z"/></svg>
            <h3 id="modal-dep-title">Nuevo Departamento</h3>
            <button class="mod-modal-close" onclick="cerrarModal('modal-dep')" aria-label="Cerrar">×</button>
        </div>
        <div class="mod-modal-body">
            <form id="form-dep" onsubmit="submitDep(event)">
                <input type="hidden" name="csrf_token" value="<?= Security::e($csrf) ?>">
                <input type="hidden" name="accion" id="dep-accion" value="crear">
                <input type="hidden" name="departamento_id" id="dep-id">
                <div class="mod-field-grid">
                    <div class="mod-field">
                        <label for="dep-nombre">Nombre <span class="req">*</span></label>
                        <input type="text" id="dep-nombre" name="departamento_nombre"
                               placeholder="Ej. Medicamentos Generales" required maxlength="100">
                    </div>
                    <div class="mod-field">
                        <label for="dep-codigo">Código único <span class="req">*</span></label>
                        <input type="text" id="dep-codigo" name="departamento_codigo"
                               placeholder="Ej. DEP-GEN" required maxlength="20" autocomplete="off"
                               oninput="this.value=this.value.toUpperCase()"
                               data-validar="departamento" data-validar-url="php/validar.php"
                               data-validar-campo-excluir="#dep-id">
                    </div>
                </div>
                <div class="mod-field">
                    <label for="dep-descripcion">Descripción</label>
                    <textarea id="dep-descripcion" name="departamento_descripcion"
                              placeholder="Descripción breve del departamento..." rows="3"></textarea>
                </div>
                <div class="mod-field" id="dep-activo-wrap" style="display:none">
                    <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer">
                        <input type="checkbox" name="departamento_activo" id="dep-activo" value="1" checked>
                        Departamento activo
                    </label>
                </div>
                <div class="d-flex gap-2 justify-content-end mt-3">
                    <button type="button" class="fd-btn-edit" onclick="cerrarModal('modal-dep')">Cancelar</button>
                    <button type="submit" class="fd-btn-primary" id="btn-submit-dep">Guardar Departamento</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ── Modal: Productor ─────────────────────────────────── -->
<div class="mod-modal-overlay" id="modal-productor" role="dialog" aria-labelledby="modal-prod-title">
    <div class="mod-modal">
        <div class="mod-modal-header" style="background:linear-gradient(135deg,var(--fd-verde) 0%,#0F4D22 100%)">
            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor" viewBox="0 0 16 16"><path d="M3 14s-1 0-1-1 1-4 6-4 6 3 6 4-1 1-1 1zm5-6a3 3 0 1 0 0-6 3 3 0 0 0 0 6"/></svg>
            <h3 id="modal-prod-title">Nuevo Productor</h3>
            <button class="mod-modal-close" onclick="cerrarModal('modal-productor')">×</button>
        </div>
        <div class="mod-modal-body">
            <form id="form-productor" onsubmit="submitProductor(event)">
                <input type="hidden" name="csrf_token" value="<?= Security::e($csrf) ?>">
                <input type="hidden" name="accion" id="prodr-accion" value="crear">
                <input type="hidden" name="productor_id" id="prodr-id">
                <div class="mod-field">
                    <label for="prodr-nombre">Nombre / Laboratorio <span class="req">*</span></label>
                    <input type="text" id="prodr-nombre" name="productor_nombre"
                           data-validar="productor" data-validar-url="php/validar.php" data-validar-campo-excluir="#prodr-id"
                           placeholder="Ej. Laboratorios Farmed" required maxlength="120">
                </div>
                <div class="mod-field-grid">
                    <div class="mod-field">
                        <label for="prodr-contacto">Contacto</label>
                        <input type="text" id="prodr-contacto" name="productor_contacto" placeholder="Ej. Juan Pérez" maxlength="100">
                    </div>
                    <div class="mod-field">
                        <label for="prodr-pais">País</label>
                        <input type="text" id="prodr-pais" name="productor_pais" placeholder="Ej. República Dominicana" maxlength="60">
                    </div>
                    <div class="mod-field">
                        <label for="prodr-email">Correo electrónico</label>
                        <input type="email" id="prodr-email" name="productor_email" placeholder="contacto@lab.com" maxlength="100">
                    </div>
                    <div class="mod-field">
                        <label for="prodr-telefono">Teléfono</label>
                        <input type="tel" id="prodr-telefono" name="productor_telefono" placeholder="+1-809-555-0101" maxlength="30">
                    </div>
                </div>
                <div class="mod-field" id="prodr-activo-wrap" style="display:none">
                    <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer">
                        <input type="checkbox" name="productor_activo" id="prodr-activo" value="1" checked>
                        Productor activo
                    </label>
                </div>
                <div class="d-flex gap-2 justify-content-end mt-3">
                    <button type="button" class="fd-btn-edit" onclick="cerrarModal('modal-productor')">Cancelar</button>
                    <button type="submit" class="fd-btn-primary" style="background:var(--fd-verde);color:#fff">Guardar Productor</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ── Modal: Producto ──────────────────────────────────── -->
<div class="mod-modal-overlay" id="modal-producto" role="dialog" aria-labelledby="modal-prods-title">
    <div class="mod-modal">
        <div class="mod-modal-header" style="background:linear-gradient(135deg,#78350F 0%,#92400E 100%)">
            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor" viewBox="0 0 16 16"><path d="M0 2.5A.5.5 0 0 1 .5 2H2a.5.5 0 0 1 .485.379L2.89 4H14.5a.5.5 0 0 1 .485.621l-1.5 6A.5.5 0 0 1 13 11H4a.5.5 0 0 1-.485-.379L1.61 3H.5a.5.5 0 0 1-.5-.5"/></svg>
            <h3 id="modal-prods-title">Nuevo Producto</h3>
            <button class="mod-modal-close" onclick="cerrarModal('modal-producto')">×</button>
        </div>
        <div class="mod-modal-body">
            <form id="form-producto" onsubmit="submitProducto(event)">
                <input type="hidden" name="csrf_token" value="<?= Security::e($csrf) ?>">
                <input type="hidden" name="accion" id="prods-accion" value="crear">
                <input type="hidden" name="producto_id" id="prods-id">
                <div class="mod-field-grid">
                    <div class="mod-field" style="grid-column:1/-1">
                        <label for="prods-nombre">Nombre del producto <span class="req">*</span></label>
                        <input type="text" id="prods-nombre" name="producto_nombre"
                               placeholder="Ej. Paracetamol 500mg" required maxlength="150">
                    </div>
                    <div class="mod-field">
                        <label for="prods-codigo">Código <span class="req">*</span></label>
                        <input type="text" id="prods-codigo" name="producto_codigo"
                               data-validar="codigo_modulo" data-validar-url="php/validar.php" data-validar-campo-excluir="#prods-id"
                               placeholder="Ej. PRD-001" required maxlength="30"
                               oninput="this.value=this.value.toUpperCase()">
                    </div>
                    <div class="mod-field">
                        <label for="prods-productor">Productor</label>
                        <select id="prods-productor" name="productor_id">
                            <option value="">— Sin asignar —</option>
                            <?php foreach ($productores as $pr): ?>
                            <option value="<?= $pr['productor_id'] ?>"><?= Security::e($pr['productor_nombre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mod-field">
                        <label for="prods-stock">Stock inicial</label>
                        <input type="number" id="prods-stock" name="producto_stock"
                               placeholder="0" min="0" step="1" value="0">
                    </div>
                    <div class="mod-field">
                        <label for="prods-fecha-vencimiento">📅 Fecha de Vencimiento</label>
                        <input type="date" id="prods-fecha-vencimiento" name="producto_fecha_vencimiento">
                        <small style="color:var(--texto-secundario);font-size:.72rem">Dejar vacío si no aplica.</small>
                    </div>
                    <div class="mod-field" style="grid-column:1/-1">
                        <label for="prods-descripcion">Descripción</label>
                        <textarea id="prods-descripcion" name="producto_descripcion"
                                  placeholder="Descripción, indicaciones, etc." rows="3"></textarea>
                    </div>
                </div>
                <div class="mod-field" id="prods-activo-wrap" style="display:none">
                    <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer">
                        <input type="checkbox" name="producto_activo" id="prods-activo" value="1" checked>
                        Producto activo
                    </label>
                </div>
                <div class="d-flex gap-2 justify-content-end mt-3">
                    <button type="button" class="fd-btn-edit" onclick="cerrarModal('modal-producto')">Cancelar</button>
                    <button type="submit" class="fd-btn-primary">Guardar Producto</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ── Modal: Asignar producto a departamentos ──────────── -->
<div class="mod-modal-overlay" id="modal-asignar" role="dialog" aria-labelledby="modal-asig-title">
    <div class="mod-modal" style="max-width:520px">
        <div class="mod-modal-header">
            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor" viewBox="0 0 16 16"><path d="M2 2h2v2H2zm0 4h2v2H2zm0 4h2v2H2zM6 2h8v2H6zm0 4h8v2H6zm0 4h8v2H6z"/></svg>
            <h3 id="modal-asig-title">Asignar a Departamentos</h3>
            <button class="mod-modal-close" onclick="cerrarModal('modal-asignar')">×</button>
        </div>
        <div class="mod-modal-body">
            <p style="font-weight:700;color:var(--fd-azul);font-size:.9rem;margin-bottom:1rem" id="asig-producto-nombre">—</p>
            <form id="form-asignar" onsubmit="submitAsignar(event)">
                <input type="hidden" name="csrf_token" value="<?= Security::e($csrf) ?>">
                <input type="hidden" name="accion" value="asignar">
                <input type="hidden" name="producto_id" id="asig-producto-id">
                <p style="font-size:.82rem;color:var(--texto-secundario);margin-bottom:.75rem">
                    Selecciona los departamentos donde aparecerá este producto:
                </p>
                <div class="dep-checkbox-list" id="dep-checkbox-list">
                    <?php foreach ($departamentos as $d): ?>
                    <label class="dep-checkbox-item">
                        <input type="checkbox" name="departamentos[]"
                               value="<?= $d['departamento_id'] ?>"
                               id="dep-chk-<?= $d['departamento_id'] ?>">
                        <span>
                            <span class="badge-code" style="font-size:.65rem"><?= Security::e($d['departamento_codigo']) ?></span>
                            <?= Security::e($d['departamento_nombre']) ?>
                        </span>
                    </label>
                    <?php endforeach; ?>
                </div>
                <div class="d-flex gap-2 justify-content-end mt-3">
                    <button type="button" class="fd-btn-edit" onclick="cerrarModal('modal-asignar')">Cancelar</button>
                    <button type="submit" class="fd-btn-primary">Guardar Asignación</button>
                </div>
            </form>
        </div>
    </div>
</div>
