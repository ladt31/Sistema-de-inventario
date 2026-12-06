<?php
/**
 * vistas/categorias.php  (v5)
 * Gestion de CATEGORIAS: listar, crear, editar y eliminar.
 *   - Administrador: todo.
 *   - Agregador: listar, crear y editar (no elimina).
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';

$es_admin = puede_gestionar_usuarios();
if (!$es_admin && !puede_agregar()) {
    redirigir('index.php?vista=inicio&acceso=denegado');
}

$pdo      = conexion();
$busqueda = limpiar($_GET['q'] ?? '');

// ── Listado con conteo de medicamentos y unidades ───────────
$sql = 'SELECT c.categoria_id, c.categoria_nombre, c.categoria_descripcion, c.categoria_activo,
               COUNT(p.producto_id)               AS total_productos,
               COALESCE(SUM(p.producto_stock), 0) AS total_unidades
          FROM categoria c
          LEFT JOIN producto p ON p.categoria_id = c.categoria_id';
$params = [];
if ($busqueda !== '') {
    $sql .= ' WHERE c.categoria_nombre LIKE :q1 OR c.categoria_descripcion LIKE :q2';
    $params[':q1'] = '%' . $busqueda . '%';
    $params[':q2'] = '%' . $busqueda . '%';
}
$sql .= ' GROUP BY c.categoria_id, c.categoria_nombre, c.categoria_descripcion
          ORDER BY c.categoria_nombre';
$st = $pdo->prepare($sql);
$st->execute($params);
$categorias = $st->fetchAll();

$sin_categoria = (int) $pdo->query('SELECT COUNT(*) FROM producto WHERE categoria_id IS NULL')->fetchColumn();

// ── Formulario (crear / editar) ─────────────────────────────
$editar_id = isset($_GET['editar']) && ctype_digit((string) $_GET['editar']) ? (int) $_GET['editar'] : 0;
$mostrar_form = $editar_id > 0 || !empty($_GET['nueva']);
$form = ['categoria_id' => 0, 'categoria_nombre' => '', 'categoria_descripcion' => ''];
if ($editar_id > 0) {
    $st = $pdo->prepare('SELECT * FROM categoria WHERE categoria_id = :id');
    $st->execute([':id' => $editar_id]);
    $fila = $st->fetch();
    if ($fila) {
        $form = array_merge($form, $fila);
    } else {
        $editar_id    = 0;
        $mostrar_form = false;
    }
}
?>

<div class="d-flex align-items-center justify-content-between flex-wrap gap-3 mb-4">
    <div>
        <h1 class="fd-section-title mb-1">
            <i class="fas fa-tags me-2"></i> Categorías
        </h1>
        <p class="fd-section-subtitle mb-0">
            <?= count($categorias) ?> categoría<?= count($categorias) !== 1 ? 's' : '' ?> para clasificar los medicamentos.
            <?php if ($sin_categoria > 0): ?>
                · <span style="color:#EA580C"><?= $sin_categoria ?> medicamento<?= $sin_categoria !== 1 ? 's' : '' ?> sin categoría</span>
            <?php endif; ?>
        </p>
    </div>
    <?php if (!$mostrar_form): ?>
    <a class="btn fd-btn-primary px-4 py-2" href="index.php?vista=categorias&nueva=1">
        <i class="fas fa-plus me-2"></i> Nueva categoría
    </a>
    <?php endif; ?>
</div>

<?= render_flash(); ?>

<?php if ($mostrar_form): ?>
<!-- ══════════ FORMULARIO ══════════ -->
<div class="fd-form-card mb-4">
    <div class="fd-form-card__header">
        <h2 class="fd-form-card__title">
            <i class="fas fa-tag me-2"></i>
            <?= $editar_id > 0 ? 'Editar categoría' : 'Nueva categoría' ?>
        </h2>
        <p class="fd-form-card__subtitle">Los campos marcados con * son obligatorios</p>
    </div>
    <div class="fd-form-card__body">
        <form method="POST" action="php/categoria_guardar.php">
            <?= csrf_input() ?>
            <input type="hidden" name="id" value="<?= (int) $form['categoria_id'] ?>">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label fw-semibold" for="categoria_nombre">Nombre *</label>
                    <input class="form-control" type="text" id="categoria_nombre" name="categoria_nombre"
                           value="<?= e($form['categoria_nombre']) ?>" maxlength="100" required autofocus
                           placeholder="Ej: Antialérgicos" autocomplete="off"
                           data-validar="categoria" data-validar-param-excluir="<?= (int) $form['categoria_id'] ?>">
                </div>
                <div class="col-md-8">
                    <label class="form-label fw-semibold" for="categoria_descripcion">Descripción</label>
                    <input class="form-control" type="text" id="categoria_descripcion" name="categoria_descripcion"
                           value="<?= e($form['categoria_descripcion']) ?>" maxlength="255"
                           placeholder="Ej: Medicamentos para rinitis y alergias">
                </div>
            </div>
            <div class="d-flex gap-3 flex-wrap pt-3 mt-3" style="border-top:1px solid var(--borde-color)">
                <button type="submit" class="btn fd-btn-primary px-4 py-2">
                    <i class="fas fa-save me-2"></i>
                    <?= $editar_id > 0 ? 'Guardar cambios' : 'Crear categoría' ?>
                </button>
                <a class="btn fd-btn-outline px-4 py-2" href="index.php?vista=categorias">Cancelar</a>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<!-- ══════════ BUSCADOR ══════════ -->
<div class="fd-filter-bar mb-3">
    <form method="GET" action="index.php">
        <input type="hidden" name="vista" value="categorias">
        <div class="row g-3 align-items-end">
            <div class="col-md-8">
                <label class="form-label fw-semibold" for="cat-q">Buscar categoría</label>
                <input class="form-control" type="text" id="cat-q" name="q" value="<?= e($busqueda) ?>"
                       placeholder="Nombre o descripción...">
            </div>
            <div class="col-md-4 d-flex gap-2">
                <button type="submit" class="btn fd-btn-primary flex-grow-1">Buscar</button>
                <?php if ($busqueda !== ''): ?>
                <a class="btn fd-btn-outline" href="index.php?vista=categorias">Limpiar</a>
                <?php endif; ?>
            </div>
        </div>
    </form>
</div>

<!-- ══════════ LISTADO ══════════ -->
<div class="fd-table-card">
    <?php if (empty($categorias)): ?>
        <div class="text-center py-5">
            <h5 style="font-weight:700;opacity:.6">No hay categorías</h5>
            <p class="text-muted mb-3">
                <?= $busqueda !== '' ? 'Ninguna categoría coincide con la búsqueda.' : 'Crea la primera categoría para clasificar tus medicamentos.' ?>
            </p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table fd-table mb-0">
                <thead>
                    <tr>
                        <th style="width:70px">ID</th>
                        <th>Categoría</th>
                        <th>Descripción</th>
                        <th class="text-center" title="Se cambia en Gestión › Configuración › IVA por categoría">IVA</th>
                        <th class="text-center">Medicamentos</th>
                        <th class="text-center">Unidades en stock</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($categorias as $c):
                    $en_uso = (int) $c['total_productos'];
                    $activa = (int) ($c['categoria_activo'] ?? 1) === 1;
                ?>
                    <tr style="<?= $activa ? '' : 'opacity:.65' ?>">
                        <td style="color:var(--texto-secundario)">#<?= (int) $c['categoria_id'] ?></td>
                        <td class="fw-bold">
                            <?= e($c['categoria_nombre']) ?>
                            <?php if (!$activa): ?>
                                <span class="badge ms-1" style="background:#E2E8F0;color:#475569;font-size:.7rem">Deshabilitada</span>
                            <?php endif; ?>
                        </td>
                        <td style="color:var(--texto-secundario)"><?= e($c['categoria_descripcion'] ?? '') ?: '—' ?></td>
                        <td class="text-center">
                            <?php $pct_cat = categoria_iva_pct((int) $c['categoria_id']); ?>
                            <?php if ($es_admin): ?>
                                <a href="index.php?vista=configuracion" class="text-decoration-none"
                                   title="Cambiar en Gestión › Configuración › IVA por categoría"><?= e(iva_texto($pct_cat)) ?></a>
                            <?php else: ?>
                                <?= e(iva_texto($pct_cat)) ?>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <?php if ($en_uso > 0): ?>
                                <a href="index.php?vista=productos&cat=<?= (int) $c['categoria_id'] ?>"
                                   class="badge text-decoration-none"
                                   style="background:var(--fd-azul-light);color:var(--fd-azul);font-size:.8rem"
                                   title="Ver los medicamentos de esta categoría">
                                    <?= $en_uso ?>
                                </a>
                            <?php else: ?>
                                <span style="color:var(--texto-secundario)">0</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center"><?= number_format((int) $c['total_unidades'], 0, ',', '.') ?></td>
                        <td class="text-end">
                            <div class="d-inline-flex gap-2">
                                <a class="btn btn-sm fd-btn-outline"
                                   href="index.php?vista=categorias&editar=<?= (int) $c['categoria_id'] ?>">
                                    Editar
                                </a>
                                <?php if ($es_admin): ?>
                                    <?php if ($activa): ?>
                                    <form method="POST" action="php/categoria_eliminar.php" class="m-0"
                                          onsubmit="return confirm('¿Deshabilitar la categoría «<?= e(addslashes($c['categoria_nombre'])) ?>»?\n\nDejará de ofrecerse al clasificar medicamentos, pero se conserva el historial. Se puede reactivar después.');">
                                        <?= csrf_input() ?>
                                        <input type="hidden" name="id" value="<?= (int) $c['categoria_id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-warning"
                                                title="Ocultarla de los selectores conservando el historial">
                                            Deshabilitar
                                        </button>
                                    </form>
                                    <?php else: ?>
                                    <form method="POST" action="php/categoria_activar.php" class="m-0">
                                        <?= csrf_input() ?>
                                        <input type="hidden" name="id" value="<?= (int) $c['categoria_id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-success">
                                            Reactivar
                                        </button>
                                    </form>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>
