<?php
/**
 * vistas/productos.php
 * Catálogo de medicamentos en tarjetas (cards) con buscador y filtros.
 * v13: AGRUPADO POR DEPARTAMENTO. Muestra una sección por departamento
 * activo con los medicamentos que tienen unidades ahí (lotes trasladados)
 * y su cantidad; lo que sigue solo en el almacén no aparece. La tarjeta de
 * cada medicamento está en vistas/_tarjeta_producto.php. Para registrar un
 * medicamento nuevo: Gestión › Asignaciones › Nuevo medicamento.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/inventario.php';

$u = usuario_actual();
// Nota: la autenticación ya fue verificada por index.php (requiereLogin())

$busqueda     = limpiar($_GET['q'] ?? '');
$categoria_id = isset($_GET['cat']) && ctype_digit((string) $_GET['cat'])
    ? (int) $_GET['cat'] : 0;

$pdo = conexion();

// Comprobar si la columna 'productor_id' existe
$hasProductorCol = false;
try {
    $colStmt = $pdo->query("SHOW COLUMNS FROM producto LIKE 'productor_id'");
    $hasProductorCol = ($colStmt && $colStmt->rowCount() > 0);
} catch (Exception $e) {
    $hasProductorCol = false;
}

if ($hasProductorCol) {
    $selectProducer = 'pr.productor_nombre, pr.productor_pais';
    $joinProducer   = 'LEFT JOIN productores pr ON pr.productor_id = p.productor_id';
} else {
    $selectProducer = "NULL AS productor_nombre, NULL AS productor_pais";
    $joinProducer   = '';
}

// Stock en almacén (lotes sin departamento): baja con los traslados.
// El stock total (producto_stock) solo cambia con ventas, bajas,
// ajustes y entradas. Ambos se muestran solo al personal.
$es_personal = puede_gestionar_usuarios() || puede_agregar();

// v15: stock_estante son las unidades que están en algún departamento;
// solo eso se puede vender. stock_almacen sigue en el almacén.
$sql = "SELECT p.*, c.categoria_nombre, $selectProducer,
               (SELECT COALESCE(SUM(l.cantidad_actual), 0) FROM producto_lote l
                 WHERE l.producto_id = p.producto_id AND l.lote_activo = 1
                   AND l.departamento_id IS NULL) AS stock_almacen,
               (SELECT COALESCE(SUM(l.cantidad_actual), 0) FROM producto_lote l
                 WHERE l.producto_id = p.producto_id AND l.lote_activo = 1
                   AND l.departamento_id IS NOT NULL) AS stock_estante,
               (SELECT COUNT(*) FROM producto_lote l2 WHERE l2.producto_id = p.producto_id) AS lotes_total
          FROM producto p
          LEFT JOIN categoria   c  ON c.categoria_id  = p.categoria_id
          $joinProducer
         WHERE p.producto_activo = 1";
$params = [];

if ($busqueda !== '') {
    $sql .= ' AND (p.producto_nombre LIKE :q1 OR p.producto_codigo LIKE :q2)';
    $params[':q1'] = '%' . $busqueda . '%';
    $params[':q2'] = '%' . $busqueda . '%';
}
if ($categoria_id > 0) {
    $sql .= ' AND p.categoria_id = :cat';
    $params[':cat'] = $categoria_id;
}
$sql .= ' ORDER BY p.producto_nombre, p.producto_id LIMIT 1000';

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$productos = $stmt->fetchAll();

// ── v13: CATÁLOGO POR DEPARTAMENTOS ─────────────────────────
// Solo aparecen los medicamentos que tienen unidades en algún departamento
// activo (lotes activos trasladados desde el almacén), agrupados por
// departamento y con la cantidad que hay en cada uno. Lo que sigue solo
// en el almacén no se muestra hasta trasladarlo (Gestión › Asignaciones).
$f_dep = isset($_GET['dep']) && ctype_digit((string) $_GET['dep']) ? (int) $_GET['dep'] : 0;
$departamentos_activos = $pdo->query(
    'SELECT departamento_id, departamento_nombre, departamento_codigo
       FROM departamentos WHERE departamento_activo = 1 ORDER BY departamento_nombre'
)->fetchAll();
$cant_en_dep = [];   // departamento_id => [producto_id => unidades]
foreach ($pdo->query(
    'SELECT l.departamento_id, l.producto_id, SUM(l.cantidad_actual) AS cant
       FROM producto_lote l
       JOIN departamentos d ON d.departamento_id = l.departamento_id AND d.departamento_activo = 1
      WHERE l.lote_activo = 1
      GROUP BY l.departamento_id, l.producto_id
     HAVING cant > 0'
) as $fila) {
    $cant_en_dep[(int) $fila['departamento_id']][(int) $fila['producto_id']] = (int) $fila['cant'];
}
$nombre_dep = array_column($departamentos_activos, 'departamento_nombre', 'departamento_id');
$por_id     = array_column($productos, null, 'producto_id');
$secciones  = [];
$mostrados  = [];   // producto_id => true
foreach ($departamentos_activos as $d) {
    $did = (int) $d['departamento_id'];
    if ($f_dep > 0 && $did !== $f_dep) {
        continue;
    }
    $items = [];
    $unidades_dep = 0;
    foreach ($cant_en_dep[$did] ?? [] as $pid => $cant) {
        if (!isset($por_id[$pid])) {
            continue;   // no pasa la búsqueda o el filtro de categoría
        }
        $otros = [];
        foreach ($cant_en_dep as $otro_did => $prods) {
            if ($otro_did !== $did && isset($prods[$pid])) {
                $otros[] = ['nombre' => $nombre_dep[$otro_did] ?? '', 'cant' => $prods[$pid]];
            }
        }
        $items[] = ['producto' => $por_id[$pid], 'cant' => $cant, 'otros' => $otros];
        $unidades_dep += $cant;
        $mostrados[$pid] = true;
    }
    if ($items) {
        usort($items, fn($a, $b) => strcasecmp($a['producto']['producto_nombre'], $b['producto']['producto_nombre']));
        $secciones[] = ['id' => $did, 'nombre' => $d['departamento_nombre'], 'codigo' => $d['departamento_codigo'],
                        'items' => $items, 'unidades' => $unidades_dep];
    }
}
// Medicamentos de la búsqueda que no están en ningún departamento (solo almacén o sin stock)
$fuera_de_deps = array_filter($productos, fn($p) => !isset($mostrados[(int) $p['producto_id']])
    && !array_filter($cant_en_dep, fn($prods) => isset($prods[(int) $p['producto_id']])));

// v5: cantidad de asignaciones (lotes) activas por medicamento
$ids   = array_column($productos, 'producto_id');
$place = implode(',', array_fill(0, max(1, count($ids)), '?'));
$lotes_por_producto = [];
if (!empty($productos)) {
    $st = $pdo->prepare(
        "SELECT producto_id, COUNT(*) AS lotes
           FROM producto_lote
          WHERE lote_activo = 1 AND producto_id IN ($place)
          GROUP BY producto_id"
    );
    $st->execute($ids);
    foreach ($st->fetchAll() as $row) {
        $lotes_por_producto[(int) $row['producto_id']] = (int) $row['lotes'];
    }
}

// Stats (de lo que se muestra)
$total_count = count($mostrados);
$low_stock_count = 0;
foreach (array_keys($mostrados) as $pid) {
    $p = $por_id[$pid];
    // v15: el mínimo se compara con lo que hay en el estante, no con el total
    $minimo = (int) $p['producto_stock_minimo'] > 0 ? (int) $p['producto_stock_minimo'] : STOCK_MINIMO;
    if ((int) $p['stock_estante'] < $minimo) $low_stock_count++;
}

$tasa_cambio = obtener_tasa_cambio_global();
?>

<!-- PAGE HEADER -->
<div class="d-flex align-items-center justify-content-between flex-wrap gap-3 mb-4">
    <div>
        <h1 class="fd-section-title mb-1">
            <i class="fas fa-capsules me-2"></i> Medicamentos
        </h1>
        <p class="fd-section-subtitle mb-0">
            <?= $total_count ?> medicamento<?= $total_count !== 1 ? 's' : '' ?>
            en <?= count($secciones) ?> departamento<?= count($secciones) !== 1 ? 's' : '' ?>
            <?php if ($low_stock_count > 0): ?>
                · <span style="color:#EA580C"><i class="fas fa-exclamation-triangle me-1"></i><?= $low_stock_count ?> con stock bajo</span>
            <?php endif; ?>
        </p>
    </div>
    <?php if ($u['admin'] || $u['agregador']):
        // v14: los medicamentos desactivados viven en su propia pantalla
        $n_desactivados = productos_desactivados_total();
    ?>
    <div class="d-flex gap-2 flex-wrap">
        <!-- v5: el inventario por lote se gestiona aparte de la ficha -->
        <!-- v13: el alta de medicamentos está en Asignaciones -->
        <a class="btn fd-btn-outline px-3 py-2" href="index.php?vista=productos_desactivados"
           title="Medicamentos desactivados: verlos y reactivarlos">
            <i class="fas fa-box-archive me-2"></i> Desactivados
            <?php if ($n_desactivados > 0): ?>
                <span class="badge bg-secondary ms-1"><?= $n_desactivados ?></span>
            <?php endif; ?>
        </a>
        <a class="btn fd-btn-primary px-3 py-2" href="index.php?vista=asignaciones">
            <i class="fas fa-boxes-stacked me-2"></i> Asignaciones (lotes y nuevos medicamentos)
        </a>
    </div>
    <?php endif; ?>
</div>

<?= render_flash(); ?>

<!-- SEARCH / FILTER BAR -->
<div class="fd-filter-bar mb-4">
    <form method="GET" action="index.php">
        <input type="hidden" name="vista" value="productos">
        <div class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label fw-semibold" for="search-q">
                    <i class="fas fa-search me-1"></i> Buscar
                </label>
                <input class="form-control" type="text" id="search-q" name="q"
                       value="<?= e($busqueda) ?>"
                       placeholder="Nombre o código de barras...">
            </div>
            <div class="col-md-3">
                <label class="form-label fw-semibold" for="filter-cat">
                    <i class="fas fa-filter me-1"></i> Categoría
                </label>
                <select class="form-select" id="filter-cat" name="cat">
                    <option value="0">Todas las categorías</option>
                    <?php foreach (listar_categorias() as $cat): ?>
                        <option value="<?= (int) $cat['categoria_id'] ?>"
                            <?= $categoria_id === (int) $cat['categoria_id'] ? 'selected' : '' ?>>
                            <?= e($cat['categoria_nombre']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-semibold" for="filter-dep">
                    <i class="fas fa-sitemap me-1"></i> Departamento
                </label>
                <select class="form-select" id="filter-dep" name="dep">
                    <option value="0">Todos los departamentos</option>
                    <?php foreach ($departamentos_activos as $d): ?>
                        <option value="<?= (int) $d['departamento_id'] ?>"
                            <?= $f_dep === (int) $d['departamento_id'] ? 'selected' : '' ?>>
                            <?= e($d['departamento_nombre']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3 d-flex gap-2">
                <button type="submit" class="btn fd-btn-primary flex-grow-1">
                    <i class="fas fa-search me-2"></i> Buscar
                </button>
                <?php if ($busqueda !== '' || $categoria_id > 0 || $f_dep > 0): ?>
                <a class="btn fd-btn-outline" href="index.php?vista=productos">
                    <i class="fas fa-times me-1"></i> Limpiar
                </a>
                <?php endif; ?>
            </div>
        </div>
    </form>
</div>

<!-- v13: aviso al personal de lo que no se ve (solo en almacén o sin stock) -->
<?php if ($es_personal && $fuera_de_deps && $f_dep === 0): ?>
    <div class="alert alert-info d-flex align-items-start gap-2 py-2 px-3 mb-4" id="aviso-fuera-departamentos" style="font-size:.9rem">
        <i class="fas fa-circle-info mt-1"></i>
        <div>
            <strong><?= count($fuera_de_deps) ?> medicamento<?= count($fuera_de_deps) !== 1 ? 's' : '' ?></strong>
            no aparece<?= count($fuera_de_deps) !== 1 ? 'n' : '' ?> aquí porque no tiene<?= count($fuera_de_deps) !== 1 ? 'n' : '' ?>
            unidades en ningún departamento (están solo en el almacén o sin stock):
            <?= e(implode(', ', array_map(fn($p) => $p['producto_nombre'], array_slice(array_values($fuera_de_deps), 0, 5)))) ?><?= count($fuera_de_deps) > 5 ? '…' : '' ?>.
            <a href="index.php?vista=asignaciones&amp;dep=almacen" class="fw-semibold">Trasládalos desde Asignaciones</a>.
        </div>
    </div>
<?php endif; ?>

<!-- PRODUCT CATALOG GRID -->
<?php if (empty($secciones)): ?>
    <div class="fd-table-card">
        <div class="text-center py-5">
            <i class="fas fa-sitemap d-block mx-auto mb-3" style="font-size:3rem;opacity:.15"></i>
            <h5 style="font-weight:700;opacity:.6">No hay medicamentos en los departamentos</h5>
            <p class="text-muted mb-3">
                <?= ($busqueda !== '' || $categoria_id > 0 || $f_dep > 0)
                    ? 'Ningún medicamento de un departamento coincide con los filtros.'
                    : 'Los medicamentos aparecen aquí cuando se trasladan del almacén a un departamento.' ?>
            </p>
            <?php if ($u['admin'] || $u['agregador']): ?>
            <a href="index.php?vista=asignaciones" class="btn fd-btn-primary">
                <i class="fas fa-boxes-stacked me-2"></i> Ir a Asignaciones
            </a>
            <?php endif; ?>
        </div>
    </div>
<?php else: ?>
    <?php
    // v10: botón(es) "Agregar" según cómo se vende el producto.
    // Individual → un botón; paquete → "Paquete" y, si tiene precio, "Unidad".
    $botones_carrito = function (array $p, array $modos, bool $ancho) {
        // v15: se vende solo lo que está en el estante
        $stock = (int) ($p['stock_estante'] ?? $p['producto_stock']);
        $html  = '';
        foreach ($modos as $modo => $m) {
            $falta  = $stock < (int) $m['unidades'];
            $texto  = $modo === 'normal' ? 'Agregar' : ($modo === 'paquete' ? 'Paquete' : 'Unidad');
            $titulo = $falta ? ($stock <= 0 ? 'Producto agotado' : 'No alcanza el stock para un paquete')
                             : 'Agregar al carrito' . ($modo !== 'normal' ? ' (' . $m['etiqueta'] . ')' : '');
            $html .= '<form method="POST" action="php/carrito_agregar.php" style="flex:1;min-width:0' . ($ancho ? ';width:100%' : '') . '">'
                   . '<input type="hidden" name="producto_id" value="' . (int) $p['producto_id'] . '">'
                   . '<input type="hidden" name="cantidad" value="1">'
                   . '<input type="hidden" name="modo" value="' . e($modo) . '">'
                   . '<button class="fd-action-btn fd-action-btn--cart' . ($ancho ? ' w-100' : '') . '"'
                   . ($falta ? ' disabled' : '')
                   . ' title="' . e($titulo) . '" data-bs-toggle="tooltip" data-bs-placement="top">'
                   . '<i class="fas fa-cart-plus"></i> ' . e($texto) . '</button></form>';
        }
        return $html;
    };
    ?>
    <?php if (count($secciones) > 1): ?>
    <!-- Atajos a cada departamento -->
    <div class="d-flex flex-wrap gap-2 mb-3" id="atajos-departamentos">
        <?php foreach ($secciones as $sec): ?>
            <a class="btn btn-sm fd-btn-outline" href="#dep-<?= (int) $sec['id'] ?>">
                <?= e($sec['nombre']) ?> <span class="badge bg-secondary ms-1"><?= count($sec['items']) ?></span>
            </a>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php foreach ($secciones as $sec): ?>
    <!-- v13: un bloque por departamento -->
    <section class="mb-4 fd-dep-seccion" id="dep-<?= (int) $sec['id'] ?>">
        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3 pb-2"
             style="border-bottom:2px solid var(--fd-azul-light)">
            <h2 class="mb-0" style="font-family:var(--fuente-titulo);font-size:1.2rem;font-weight:800;color:var(--fd-azul)">
                <i class="fas fa-sitemap me-2"></i><?= e($sec['nombre']) ?>
                <span class="text-muted fw-normal" style="font-size:.85rem">(<?= e($sec['codigo']) ?>)</span>
            </h2>
            <span style="font-size:.85rem;color:var(--texto-secundario)">
                <?= count($sec['items']) ?> medicamento<?= count($sec['items']) !== 1 ? 's' : '' ?>
                · <strong><?= number_format($sec['unidades'], 0, ',', '.') ?></strong> unidades
            </span>
        </div>
        <div class="fd-product-grid">
            <?php foreach ($sec['items'] as $it):
                $p          = $it['producto'];
                $dep_cant   = $it['cant'];
                $otros_deps = $it['otros'];
                include __DIR__ . '/_tarjeta_producto.php';
            endforeach; ?>
        </div>
    </section>
    <?php endforeach; ?>
    <!-- FOOTER -->
    <div class="fd-table-footer d-flex align-items-center justify-content-between flex-wrap gap-2 mt-4" style="border-radius: var(--borde-radio-lg); background: var(--fondo-tarjeta); padding: 12px 16px; border: 1px solid rgba(30,58,138,.08);">
        <span style="font-size:.82rem;color:var(--texto-secundario)">
            Mostrando <?= $total_count ?> medicamento<?= $total_count !== 1 ? 's' : '' ?>
        </span>
        <a href="index.php?vista=productos" class="btn btn-sm fd-btn-outline" style="font-size:.78rem">
            <i class="fas fa-sync-alt me-1"></i> Actualizar
        </a>
    </div>
<?php endif; ?>

<script>
// Recalcular precios Bs. si es necesario (autoritativo desde servidor)
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('.fd-product-card__precio-bs').forEach(function(el) {
        const usdAttr = el.getAttribute('data-usd');
        const bsAttr = el.getAttribute('data-bs');
        // Ya renderizado desde servidor, los atributos son informativos
    });
});
</script>
<!-- v6: «Agregar al carrito» sin duplicados por doble clic (js/carrito_validacion.js) -->
<script src="js/carrito.js?v=<?= (int) @filemtime(__DIR__ . '/../js/carrito.js') ?>"></script>
