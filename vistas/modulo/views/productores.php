<?php
// vistas/modulo/views/productores.php
// Vista: listado y gestión de productores
?>
<div class="d-flex align-items-center justify-content-between flex-wrap gap-3 mb-4">
    <div>
        <h1 class="fd-section-title mb-1" style="font-size:1.4rem;">
            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor" class="me-2" viewBox="0 0 16 16"><path d="M3 14s-1 0-1-1 1-4 6-4 6 3 6 4-1 1-1 1zm5-6a3 3 0 1 0 0-6 3 3 0 0 0 0 6"/></svg>
            Registro de Productores / Laboratorios
        </h1>
    </div>
    <button class="btn fd-btn-primary px-4 py-2" onclick="abrirModalProductor()">
        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="currentColor" class="me-1 mb-1" viewBox="0 0 16 16"><path d="M8 4a.5.5 0 0 1 .5.5v3h3a.5.5 0 0 1 0 1h-3v3a.5.5 0 0 1-1 0v-3h-3a.5.5 0 0 1 0-1h3v-3A.5.5 0 0 1 8 4"/></svg>
        Nuevo Productor
    </button>
</div>

<div class="fd-table-card">
    <?php if (empty($productores)): ?>
        <div class="text-center py-5">
            <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" fill="currentColor" class="d-block mx-auto mb-3" style="opacity:.15" viewBox="0 0 16 16"><path d="M3 14s-1 0-1-1 1-4 6-4 6 3 6 4-1 1-1 1zm5-6a3 3 0 1 0 0-6 3 3 0 0 0 0 6"/></svg>
            <h5 style="font-weight:700;opacity:.6">No hay productores</h5>
            <p class="text-muted mb-3">No hay productores registrados.</p>
            <button class="btn fd-btn-primary" onclick="abrirModalProductor()">Crear el primero</button>
        </div>
        <?php else: ?>
        <div class="table-responsive">
        <table class="table fd-table mb-0">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Nombre / Laboratorio</th>
                    <th>Contacto</th>
                    <th>Email</th>
                    <th>Teléfono</th>
                    <th>País</th>
                    <th class="text-center">Estado</th>
                    <th class="text-center">Acciones</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($productores as $i => $pro): ?>
                <tr>
                    <td><span style="font-weight:600;color:var(--texto-secundario)"><?= $i + 1 ?></span></td>
                    <td><strong><?= Security::e($pro['productor_nombre']) ?></strong></td>
                    <td style="font-size:.82rem"><?= Security::e($pro['productor_contacto'] ?? '—') ?></td>
                    <td style="font-size:.78rem;color:var(--texto-secundario)"><?= Security::e($pro['productor_email'] ?? '—') ?></td>
                    <td style="font-size:.78rem;font-family:monospace"><?= Security::e($pro['productor_telefono'] ?? '—') ?></td>
                    <td style="font-size:.82rem"><?= Security::e($pro['productor_pais'] ?? '—') ?></td>
                    <td class="text-center">
                        <?= $pro['productor_activo']
                            ? '<span class="badge-activo">● Activo</span>'
                            : '<span class="badge-inactivo">○ Inactivo</span>' ?>
                    </td>
                    <td class="text-center">
                        <div class="d-flex gap-2 justify-content-center flex-wrap">
                            <button class="btn btn-sm btn-outline-primary d-inline-flex align-items-center"
                                onclick="editarProductor(<?= $pro['productor_id'] ?>, <?= htmlspecialchars(json_encode($pro), ENT_QUOTES) ?>)">
                                 <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" fill="currentColor" class="me-1" viewBox="0 0 16 16"><path d="M12.146.146a.5.5 0 0 1 .708 0l3 3a.5.5 0 0 1 0 .708l-10 10a.5.5 0 0 1-.168.11l-5 2a.5.5 0 0 1-.65-.65l2-5a.5.5 0 0 1 .11-.168l10-10zM11.207 2.5 13.5 4.793 14.793 3.5 12.5 1.207 11.207 2.5zm1.586 3L10.5 3.207 4 9.707V10h.5a.5.5 0 0 1 .5.5v.5h.5a.5.5 0 0 1 .5.5v.5h.293l6.5-6.5zm-9.761 5.175-.106.106-1.528 3.821 3.821-1.528.106-.106A.5.5 0 0 1 5 12.5V12h-.5a.5.5 0 0 1-.5-.5V11h-.5a.5.5 0 0 1-.468-.325z"/></svg> Editar
                            </button>
                            <button class="btn btn-sm btn-outline-danger d-inline-flex align-items-center"
                                onclick="desactivarProductor(<?= $pro['productor_id'] ?>, '<?= Security::e($pro['productor_nombre']) ?>')">
                                <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" fill="currentColor" class="me-1" viewBox="0 0 16 16"><path d="M5.5 5.5A.5.5 0 0 1 6 6v6a.5.5 0 0 1-1 0V6a.5.5 0 0 1 .5-.5zm2.5 0a.5.5 0 0 1 .5.5v6a.5.5 0 0 1-1 0V6a.5.5 0 0 1 .5-.5zm3 .5a.5.5 0 0 0-1 0v6a.5.5 0 0 0 1 0V6z"/><path fill-rule="evenodd" d="M14.5 3a1 1 0 0 1-1 1H13v9a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V4h-.5a1 1 0 0 1-1-1V2a1 1 0 0 1 1-1H6a1 1 0 0 1 1-1h2a1 1 0 0 1 1 1h3.5a1 1 0 0 1 1 1v1zM4.118 4 4 4.059V13a1 1 0 0 0 1 1h6a1 1 0 0 0 1-1V4.059L11.882 4H4.118zM2.5 3V2h11v1h-11z"/></svg> Deshabilitar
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
