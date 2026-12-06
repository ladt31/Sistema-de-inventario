<?php
// vistas/modulo/views/departamentos.php
// Vista: listado y gestión de departamentos
// Incluye una columna "Usuarios responsables" con los admins/agregadores
// activos del sistema, para que se vean igual que en las otras secciones.

$_usuariosActivos = $usuariosSistema ?? [];
$_admins      = array_values(array_filter($_usuariosActivos,
                  fn($u) => (int) $u['rol_administrador'] === 1));
$_agregadores = array_values(array_filter($_usuariosActivos,
                  fn($u) => (int) $u['rol_agregador'] === 1));
$_visitantes  = array_values(array_filter($_usuariosActivos,
                  fn($u) => (int) $u['rol_visitante']    === 1));
?>
<div class="d-flex align-items-center justify-content-between flex-wrap gap-3 mb-4">
    <div>
        <h1 class="fd-section-title mb-1" style="font-size:1.4rem;">
            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor" class="me-2" viewBox="0 0 16 16"><path d="M8.354 1.146a.5.5 0 0 0-.708 0l-6 6A.5.5 0 0 0 1.5 7.5v7a.5.5 0 0 0 .5.5h4.5a.5.5 0 0 0 .5-.5v-4h2v4a.5.5 0 0 0 .5.5H14a.5.5 0 0 0 .5-.5v-7a.5.5 0 0 0-.146-.354z"/></svg>
            Gestión de Departamentos
        </h1>
    </div>
    <button class="btn fd-btn-primary px-4 py-2" onclick="abrirModalDep()">
        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="currentColor" class="me-1 mb-1" viewBox="0 0 16 16"><path d="M8 4a.5.5 0 0 1 .5.5v3h3a.5.5 0 0 1 0 1h-3v3a.5.5 0 0 1-1 0v-3h-3a.5.5 0 0 1 0-1h3v-3A.5.5 0 0 1 8 4"/></svg>
        Nuevo Departamento
    </button>
</div>

<div class="fd-table-card">
    <?php if (empty($departamentos)): ?>
        <div class="text-center py-5">
            <svg xmlns="http://www.w3.org/2000/svg" width="48" height="48" fill="currentColor" class="d-block mx-auto mb-3" style="opacity:.15" viewBox="0 0 16 16"><path d="M8.354 1.146a.5.5 0 0 0-.708 0l-6 6A.5.5 0 0 0 1.5 7.5v7a.5.5 0 0 0 .5.5h4.5a.5.5 0 0 0 .5-.5v-4h2v4a.5.5 0 0 0 .5.5H14a.5.5 0 0 0 .5-.5v-7a.5.5 0 0 0-.146-.354z"/></svg>
            <h5 style="font-weight:700;opacity:.6">No hay departamentos</h5>
            <p class="text-muted mb-3">No hay departamentos registrados.</p>
            <button class="btn fd-btn-primary" onclick="abrirModalDep()">Crear el primero</button>
        </div>
        <?php else: ?>
        <div class="table-responsive">
        <table class="table fd-table mb-0">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Código</th>
                    <th>Nombre</th>
                    <th>Descripción</th>
                    <th>Usuarios responsables</th>
                    <th class="text-center">Estado</th>
                    <th class="text-center">Acciones</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($departamentos as $i => $dep): ?>
                <tr>
                    <td><span style="font-weight:600;color:var(--texto-secundario)"><?= $i + 1 ?></span></td>
                    <td><span class="badge-code"><?= Security::e($dep['departamento_codigo']) ?></span></td>
                    <td><strong><?= Security::e($dep['departamento_nombre']) ?></strong></td>
                    <td style="color:var(--texto-secundario);font-size:.82rem;max-width:240px">
                        <?= Security::e($dep['departamento_descripcion'] ?? '—') ?>
                    </td>
                    <td style="max-width:280px">
                        <?php if (empty($_usuariosActivos)): ?>
                            <span style="opacity:.4;font-size:.78rem">— sin datos —</span>
                        <?php else: ?>
                            <div class="d-flex flex-wrap gap-1 mb-1">
                                <span class="badge-activo" title="Administradores activos">
                                    <?= count($_admins) ?> admin<?= count($_admins) === 1 ? '' : 's' ?>
                                </span>
                                <span class="badge-dep" title="Agregadores activos">
                                    <?= count($_agregadores) ?> agregador<?= count($_agregadores) === 1 ? '' : 'es' ?>
                                </span>
                                <span class="badge-code" title="Visitantes activos">
                                    <?= count($_visitantes) ?> visitante<?= count($_visitantes) === 1 ? '' : 's' ?>
                                </span>
                            </div>
                            <?php
                                $_responsables = array_merge($_admins, $_agregadores);
                                $_responsables = array_slice($_responsables, 0, 3);
                            ?>
                            <?php if (!empty($_responsables)): ?>
                                <div style="font-size:.72rem;color:var(--texto-secundario);line-height:1.4">
                                    <?php foreach ($_responsables as $u): ?>
                                        · <?= Security::e($u['usuario_nombre'] . ' ' . $u['usuario_apellido']) ?>
                                          <span style="opacity:.6">(<?= Security::e($u['usuario_usuario']) ?>)</span><br>
                                    <?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        <?php endif; ?>
                    </td>
                    <td class="text-center">
                        <?= $dep['departamento_activo']
                            ? '<span class="badge-activo">● Activo</span>'
                            : '<span class="badge-inactivo">○ Inactivo</span>' ?>
                    </td>
                    <td class="text-center">
                        <div class="d-flex gap-2 justify-content-center flex-wrap">
                            <button class="btn btn-sm btn-outline-primary d-inline-flex align-items-center"
                                onclick="editarDep(<?= $dep['departamento_id'] ?>, <?= htmlspecialchars(json_encode($dep), ENT_QUOTES) ?>)">
                                <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" fill="currentColor" class="me-1" viewBox="0 0 16 16"><path d="M12.146.146a.5.5 0 0 1 .708 0l3 3a.5.5 0 0 1 0 .708l-10 10a.5.5 0 0 1-.168.11l-5 2a.5.5 0 0 1-.65-.65l2-5a.5.5 0 0 1 .11-.168l10-10zM11.207 2.5 13.5 4.793 14.793 3.5 12.5 1.207 11.207 2.5zm1.586 3L10.5 3.207 4 9.707V10h.5a.5.5 0 0 1 .5.5v.5h.5a.5.5 0 0 1 .5.5v.5h.293l6.5-6.5zm-9.761 5.175-.106.106-1.528 3.821 3.821-1.528.106-.106A.5.5 0 0 1 5 12.5V12h-.5a.5.5 0 0 1-.5-.5V11h-.5a.5.5 0 0 1-.468-.325z"/></svg> Editar
                            </button>
                            <button class="btn btn-sm btn-outline-danger d-inline-flex align-items-center"
                                onclick="desactivarDep(<?= $dep['departamento_id'] ?>, '<?= Security::e($dep['departamento_nombre']) ?>')">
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
