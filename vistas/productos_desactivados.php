<?php
/**
 * vistas/productos_desactivados.php  (v14)
 * Medicamentos desactivados: aquí se ven, se buscan y se reactivan.
 * Un medicamento desactivado no aparece en el catálogo ni se puede
 * vender, pero conserva sus lotes, ventas y movimientos.
 * Solo administradores y agregadores pueden ver esta pantalla.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/inventario.php';
require_once __DIR__ . '/../config/inventario.php';

$u = usuario_actual();
$es_admin = (bool) ($u['admin'] ?? false);

if (!($u['admin'] || $u['agregador'])) {
    echo '<div class="alert alert-danger"><strong>¡Acceso denegado!</strong> No tienes permisos para ver esta pantalla.</div>';
    return;
}

$busqueda = limpiar($_GET['q'] ?? '');

$sql = 'SELECT p.producto_id, p.producto_codigo, p.producto_nombre, p.producto_stock,
               p.producto_foto, p.producto_precio, p.producto_desactivado_en, p.producto_baja_motivo,
               c.categoria_nombre,
               TRIM(CONCAT_WS(" ", du.usuario_nombre, du.usuario_apellido)) AS desactivado_por
          FROM producto p
          LEFT JOIN categoria c ON c.categoria_id = p.categoria_id
          LEFT JOIN usuario   du ON du.usuario_id  = p.producto_desactivado_por
         WHERE p.producto_activo = 0';
$params = [];
if ($busqueda !== '') {
    $sql .= ' AND (p.producto_nombre LIKE :q1 OR p.producto_codigo LIKE :q2)';
    $params[':q1'] = '%' . $busqueda . '%';
    $params[':q2'] = '%' . $busqueda . '%';
}
$sql .= ' ORDER BY p.producto_desactivado_en DESC, p.producto_nombre ASC';

$desactivados = [];
try {
    $st = conexion()->prepare($sql);
    $st->execute($params);
    $desactivados = $st->fetchAll();
} catch (\Exception $e) {
    echo '<div class="alert alert-danger">No se pudo leer la lista de medicamentos desactivados: '
        . e($e->getMessage()) . '</div>';
    return;
}
?>

<div class="d-flex align-items-center justify-content-between flex-wrap gap-3 mb-4 pt-2">
    <div>
        <h1 class="fd-section-title mb-1">
            <i class="fas fa-box-archive me-2"></i> Medicamentos desactivados
        </h1>
        <p class="fd-section-subtitle mb-0">
            <?= count($desactivados) ?> medicamento<?= count($desactivados) !== 1 ? 's' : '' ?> desactivado<?= count($desactivados) !== 1 ? 's' : '' ?>
            · no aparecen en el catálogo ni se pueden vender
        </p>
    </div>
    <a href="index.php?vista=productos" class="btn fd-btn-outline d-flex align-items-center gap-2">
        <i class="fas fa-arrow-left"></i> Volver al catálogo
    </a>
</div>

<?= render_flash(); ?>

<div class="fd-filter-bar mb-4">
    <form method="GET" action="index.php">
        <input type="hidden" name="vista" value="productos_desactivados">
        <div class="row g-3 align-items-end">
            <div class="col-12 col-md-8">
                <label class="form-label fw-semibold" for="qd">
                    <i class="fas fa-search me-1"></i> Buscar desactivado
                </label>
                <input class="form-control" type="text" id="qd" name="q"
                       value="<?= e($busqueda) ?>"
                       placeholder="Nombre o código de barras…">
            </div>
            <div class="col-12 col-md-4 d-flex gap-2">
                <button type="submit" class="btn fd-btn-primary flex-grow-1">
                    <i class="fas fa-search me-2"></i> Buscar
                </button>
                <?php if ($busqueda !== ''): ?>
                    <a class="btn fd-btn-outline" href="index.php?vista=productos_desactivados">
                        <i class="fas fa-times me-1"></i> Limpiar
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </form>
</div>

<?php if (empty($desactivados)): ?>
    <div class="fd-table-card">
        <div class="text-center py-5">
            <i class="fas fa-box-open d-block mx-auto mb-3" style="font-size:3rem;opacity:.15"></i>
            <h5 style="font-weight:700;opacity:.6">No hay medicamentos desactivados</h5>
            <p class="text-muted mb-3">
                <?= $busqueda !== ''
                    ? 'Ningún medicamento desactivado coincide con «' . e($busqueda) . '».'
                    : 'Cuando desactives un medicamento desde el catálogo, aparecerá aquí.' ?>
            </p>
            <a href="index.php?vista=productos" class="btn fd-btn-primary">
                <i class="fas fa-capsules me-2"></i> Ir al catálogo
            </a>
        </div>
    </div>
<?php else: ?>
    <div class="fd-table-card">
        <div class="table-responsive">
            <table class="table fd-table mb-0 align-middle">
                <thead>
                    <tr>
                        <th style="width:70px">Foto</th>
                        <th>Medicamento</th>
                        <th>Categoría</th>
                        <th class="text-center">Stock</th>
                        <th>Desactivado</th>
                        <th class="text-center">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($desactivados as $p): ?>
                    <tr>
                        <td>
                            <?php if (!empty($p['producto_foto'])): ?>
                                <img src="<?= e(UPLOAD_URL . $p['producto_foto']) ?>"
                                     alt="<?= e($p['producto_nombre']) ?>"
                                     style="width:52px;height:52px;object-fit:cover;border-radius:10px;filter:grayscale(.5)">
                            <?php else: ?>
                                <div style="width:52px;height:52px;border-radius:10px;background:var(--fd-azul-light);display:flex;align-items:center;justify-content:center;color:var(--fd-azul)">
                                    <i class="fas fa-pills"></i>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <div class="fw-bold"><?= e($p['producto_nombre']) ?></div>
                            <div class="text-muted small">
                                <code><?= e($p['producto_codigo']) ?></code>
                                · <?= moneda($p['producto_precio']) ?>
                            </div>
                        </td>
                        <td class="small"><?= e($p['categoria_nombre'] ?? 'Sin categoría') ?></td>
                        <td class="text-center"><?= (int) $p['producto_stock'] ?></td>
                        <td class="small text-muted">
                            <?php if (!empty($p['producto_desactivado_en'])): ?>
                                <?= e(date('d/m/Y H:i', strtotime($p['producto_desactivado_en']))) ?>
                                <?php if (!empty($p['desactivado_por'])): ?>
                                    <div style="font-size:.78rem">por <?= e($p['desactivado_por']) ?></div>
                                <?php endif; ?>
                            <?php else: ?>
                                —
                            <?php endif; ?>
                            <?php
                            $motivo = (string) ($p['producto_baja_motivo'] ?? '');
                            $motivos = function_exists('producto_baja_motivos') ? producto_baja_motivos() : [];
                            ?>
                            <?php if ($motivo !== ''): ?>
                                <div style="font-size:.78rem;margin-top:2px">
                                    <span class="badge bg-secondary-subtle text-secondary-emphasis border">
                                        <?= e($motivos[$motivo] ?? $motivo) ?>
                                    </span>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <div class="d-flex gap-2 justify-content-center flex-wrap">
                                <?php if ($es_admin): ?>
                                    <a href="index.php?vista=producto_form&id=<?= (int) $p['producto_id'] ?>"
                                       class="btn btn-sm fd-btn-edit" title="Editar la ficha">
                                        <i class="fas fa-pen-to-square"></i> Editar
                                    </a>
                                    <?php $bloqueado = function_exists('producto_baja_bloquea_reactivacion')
                                        && producto_baja_bloquea_reactivacion($motivo); ?>
                                    <?php if ($bloqueado): ?>
                                        <button class="btn btn-sm fd-btn-enable" disabled
                                                title="Fue dado de baja por <?= e($motivos[$motivo] ?? $motivo) ?>: no se reactiva. Registra la mercancía nueva con una entrada al almacén.">
                                            <i class="fas fa-lock me-1"></i> Sin reactivación
                                        </button>
                                    <?php else: ?>
                                    <form method="POST" action="php/producto_reactivar.php" style="display:inline"
                                          onsubmit="return confirm('¿Reactivar este medicamento? Volverá a aparecer en el catálogo.');">
                                        <?= csrf_input() ?>
                                        <input type="hidden" name="id" value="<?= (int) $p['producto_id'] ?>">
                                        <button class="btn btn-sm fd-btn-enable">
                                            <i class="fas fa-rotate-left"></i> Reactivar
                                        </button>
                                    </form>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="text-muted small">Solo el administrador puede reactivarlo</span>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>
