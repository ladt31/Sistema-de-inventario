<?php
/**
 * vistas/asignaciones.php  (v5)
 * ASIGNACIONES (lotes) de los medicamentos.
 *
 * Aqui vive el INVENTARIO: cada fila es un lote de un medicamento con
 * su vencimiento, cantidad, ubicacion y lugar. La ficha del
 * medicamento (vista Productos) solo describe QUE es el producto.
 *
 * Lugar de un lote: ALMACEN (sin departamento) o un DEPARTAMENTO.
 *   - La mercancia nueva entra al almacen (php/lote_guardar.php).
 *   - "Trasladar" mueve unidades entre almacen y departamentos
 *     (php/lote_traslado.php): baja el stock en almacen, pero el
 *     stock TOTAL no cambia.
 *   - El stock total solo cambia con ventas, bajas, ajustes y entradas.
 *
 * Acceso: administradores y agregadores.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';

$es_admin = puede_gestionar_usuarios();
if (!$es_admin && !puede_agregar()) {
    redirigir('index.php?vista=inicio&acceso=denegado');
}

$pdo = conexion();

// ── Filtros ─────────────────────────────────────────────────
$busqueda    = limpiar($_GET['q'] ?? '');
$f_producto  = isset($_GET['producto']) && ctype_digit((string) $_GET['producto']) ? (int) $_GET['producto'] : 0;
$f_depto     = isset($_GET['dep']) && ctype_digit((string) $_GET['dep']) ? (int) $_GET['dep'] : 0;
$f_almacen   = ($_GET['dep'] ?? '') === 'almacen';   // solo lotes en el almacen
$estados     = [
    'vigente'    => 'Vigentes',
    'por_vencer' => 'Por vencer (' . LOTE_DIAS_POR_VENCER . ' días)',
    'vencido'    => 'Vencidos',
    'agotado'    => 'Agotados',
    'baja'       => 'Dados de baja',
];
$f_estado = isset($estados[$_GET['estado'] ?? '']) ? $_GET['estado'] : '';

$where  = [];
$params = [];
if ($busqueda !== '') {
    $where[] = '(p.producto_nombre LIKE :q1 OR p.producto_codigo LIKE :q2 OR l.lote_codigo LIKE :q3)';
    $params[':q1'] = $params[':q2'] = $params[':q3'] = '%' . $busqueda . '%';
}
if ($f_producto > 0) {
    $where[] = 'l.producto_id = :prod';
    $params[':prod'] = $f_producto;
}
if ($f_depto > 0) {
    $where[] = 'l.departamento_id = :dep';
    $params[':dep'] = $f_depto;
} elseif ($f_almacen) {
    $where[] = 'l.departamento_id IS NULL';
}
$limite_por_vencer = date('Y-m-d', strtotime('+' . LOTE_DIAS_POR_VENCER . ' days'));
switch ($f_estado) {
    case 'baja':
        $where[] = 'l.lote_activo = 0';
        break;
    case 'vencido':
        $where[] = 'l.lote_activo = 1 AND l.fecha_vencimiento IS NOT NULL AND l.fecha_vencimiento < CURDATE()';
        break;
    case 'agotado':
        $where[] = 'l.lote_activo = 1 AND l.cantidad_actual <= 0
                    AND (l.fecha_vencimiento IS NULL OR l.fecha_vencimiento >= CURDATE())';
        break;
    case 'por_vencer':
        $where[] = 'l.lote_activo = 1 AND l.cantidad_actual > 0
                    AND l.fecha_vencimiento >= CURDATE() AND l.fecha_vencimiento <= :lim';
        $params[':lim'] = $limite_por_vencer;
        break;
    case 'vigente':
        $where[] = 'l.lote_activo = 1 AND l.cantidad_actual > 0
                    AND (l.fecha_vencimiento IS NULL OR l.fecha_vencimiento > :lim)';
        $params[':lim'] = $limite_por_vencer;
        break;
}

// Reparto de cada lote entre lugares (mismo medicamento y mismo código):
//   - en un lote del almacén: cuánto de ese lote ya está en departamentos
//   - en un lote de departamento: cuánto de ese lote queda en el almacén
$sql = 'SELECT l.*, p.producto_nombre, p.producto_codigo, p.concentracion,
               c.categoria_nombre, d.departamento_nombre,
               (SELECT GROUP_CONCAT(CONCAT(d2.departamento_nombre, \': \', l2.cantidad_actual)
                                    ORDER BY d2.departamento_nombre SEPARATOR \'|\')
                  FROM producto_lote l2
                  JOIN departamentos d2 ON d2.departamento_id = l2.departamento_id
                 WHERE l.departamento_id IS NULL AND l2.producto_id = l.producto_id
                   AND l2.lote_codigo = l.lote_codigo AND l2.lote_activo = 1
                   AND l2.cantidad_actual > 0) AS reparto_deptos,
               (SELECT COALESCE(SUM(l3.cantidad_actual), 0)
                  FROM producto_lote l3
                 WHERE l.departamento_id IS NOT NULL AND l3.producto_id = l.producto_id
                   AND l3.lote_codigo = l.lote_codigo AND l3.departamento_id IS NULL
                   AND l3.lote_activo = 1) AS mismo_lote_almacen
          FROM producto_lote l
          JOIN producto p            ON p.producto_id = l.producto_id
          LEFT JOIN categoria c      ON c.categoria_id = p.categoria_id
          LEFT JOIN departamentos d  ON d.departamento_id = l.departamento_id'
     . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
     . ' ORDER BY l.lote_activo DESC,
                  (l.fecha_vencimiento IS NULL) ASC, l.fecha_vencimiento ASC, p.producto_nombre ASC
         LIMIT 300';
$st = $pdo->prepare($sql);
$st->execute($params);
$lotes = $st->fetchAll();

// ── Indicadores generales (sin filtros) ─────────────────────
$kpi = $pdo->query(
    "SELECT COUNT(*)                                                             AS lotes,
            COALESCE(SUM(cantidad_actual), 0)                                    AS unidades,
            COALESCE(SUM(CASE WHEN departamento_id IS NULL THEN cantidad_actual END), 0) AS almacen,
            COALESCE(SUM(fecha_vencimiento IS NOT NULL AND fecha_vencimiento < CURDATE()
                         AND cantidad_actual > 0), 0)                            AS vencidos,
            COALESCE(SUM(fecha_vencimiento >= CURDATE()
                         AND fecha_vencimiento <= DATE_ADD(CURDATE(), INTERVAL " . (int) LOTE_DIAS_POR_VENCER . " DAY)
                         AND cantidad_actual > 0), 0)                            AS por_vencer
       FROM producto_lote
      WHERE lote_activo = 1"
)->fetch();

// ── Catalogos para filtros y formulario ─────────────────────
$medicamentos = $pdo->query(
    'SELECT p.producto_id, p.producto_nombre, p.producto_codigo, p.concentracion, p.producto_stock,
            (SELECT COALESCE(SUM(l.cantidad_actual), 0) FROM producto_lote l
              WHERE l.producto_id = p.producto_id AND l.lote_activo = 1
                AND l.departamento_id IS NULL) AS stock_almacen
       FROM producto p ORDER BY p.producto_nombre'
)->fetchAll();
$departamentos = $pdo->query(
    'SELECT departamento_id, departamento_nombre FROM departamentos
      WHERE departamento_activo = 1 ORDER BY departamento_nombre'
)->fetchAll();

// ── Formulario (nuevo / editar) ─────────────────────────────
$editar_id    = isset($_GET['editar']) && ctype_digit((string) $_GET['editar']) ? (int) $_GET['editar'] : 0;
$mostrar_form = $editar_id > 0 || !empty($_GET['nuevo']);
$form = [
    'lote_id' => 0, 'producto_id' => $f_producto, 'lote_codigo' => '', 'fecha_vencimiento' => '',
    'cantidad_actual' => '', 'cantidad_inicial' => 0, 'ubicacion' => '', 'departamento_id' => 0,
    'lote_nota' => '', 'lote_activo' => 1,
];
if ($editar_id > 0) {
    $st = $pdo->prepare('SELECT * FROM producto_lote WHERE lote_id = :id');
    $st->execute([':id' => $editar_id]);
    $fila = $st->fetch();
    if ($fila) {
        $form = array_merge($form, $fila);
    } else {
        $editar_id    = 0;
        $mostrar_form = false;
    }
}

// Reglas de la entrada de mercancía (Gestión > Configuración): campos
// obligatorios, vencimiento mínimo y valores propuestos para lo nuevo
$reglas = entrada_reglas();
$es_entrada = $editar_id === 0;
if ($es_entrada) {
    if ($form['ubicacion'] === '' && $reglas['ubic_def'] !== '') {
        $form['ubicacion'] = $reglas['ubic_def'];
    }
    if ($form['lote_codigo'] === '' && $reglas['lote_prefijo'] !== '') {
        $form['lote_codigo'] = $reglas['lote_prefijo'] . date('Ymd');
    }
}
$venc_min = ($es_entrada && $reglas['venc_min_dias'] !== null)
    ? date('Y-m-d', strtotime('+' . $reglas['venc_min_dias'] . ' days')) : '';
// v12: ubicaciones ya usadas, para elegirlas de una lista y no escribirlas distinto
$ubicaciones_usadas = $pdo->query(
    "SELECT DISTINCT TRIM(ubicacion) AS u FROM producto_lote WHERE ubicacion IS NOT NULL AND TRIM(ubicacion) <> ''
     UNION SELECT DISTINCT TRIM(ubicacion) FROM producto WHERE ubicacion IS NOT NULL AND TRIM(ubicacion) <> ''
     ORDER BY 1"
)->fetchAll(PDO::FETCH_COLUMN);
// Puede cambiar las reglas de entrada: solo el administrador
$puede_reglas = puede_gestionar_usuarios();
$reglas_form  = $_SESSION['reglas_form'] ?? null;
unset($_SESSION['reglas_form']);
if ($reglas_form) {
    $reglas_vista = $reglas_form;
} else {
    $reglas_vista = $reglas;
}

// ── Formulario de TRASLADO ──────────────────────────────────
$trasladar_id = isset($_GET['trasladar']) && ctype_digit((string) $_GET['trasladar']) ? (int) $_GET['trasladar'] : 0;
$traslado     = null;
if ($trasladar_id > 0) {
    $st = $pdo->prepare(
        'SELECT l.*, p.producto_nombre, p.producto_codigo, d.departamento_nombre
           FROM producto_lote l
           JOIN producto p ON p.producto_id = l.producto_id
           LEFT JOIN departamentos d ON d.departamento_id = l.departamento_id
          WHERE l.lote_id = :id AND l.lote_activo = 1'
    );
    $st->execute([':id' => $trasladar_id]);
    $traslado = $st->fetch() ?: null;
    if ($traslado) {
        $mostrar_form = false;   // un formulario a la vez
        if ($f_producto === 0) {
            $f_producto = (int) $traslado['producto_id'];
        }
    }
}

// Medicamento filtrado (para el encabezado contextual)
$producto_filtrado = null;
foreach ($medicamentos as $m) {
    if ((int) $m['producto_id'] === $f_producto) {
        $producto_filtrado = $m;
        break;
    }
}
$hay_filtros = $busqueda !== '' || $f_producto > 0 || $f_depto > 0 || $f_almacen || $f_estado !== '';
// v13: registrar un medicamento nuevo (?medicamento=nuevo)
$nuevo_medicamento = ($_GET['medicamento'] ?? '') === 'nuevo';
if ($nuevo_medicamento) {
    $mostrar_form = false;
}
$url_nuevo   = 'index.php?vista=asignaciones&nuevo=1' . ($f_producto > 0 ? '&producto=' . $f_producto : '');
?>

<div class="d-flex align-items-center justify-content-between flex-wrap gap-3 mb-4">
    <div>
        <h1 class="fd-section-title mb-1">
            <i class="fas fa-boxes-stacked me-2"></i> Asignaciones (lotes)
        </h1>
        <p class="fd-section-subtitle mb-0">
            Inventario por lote: vencimiento, cantidad, ubicación y lugar (almacén o departamento).
            <?php if ($producto_filtrado): ?>
                <br>Mostrando los lotes de <strong><?= e($producto_filtrado['producto_nombre']) ?></strong>
                · en almacén: <strong><?= (int) $producto_filtrado['stock_almacen'] ?></strong>
                · en departamentos: <strong><?= (int) $producto_filtrado['producto_stock'] - (int) $producto_filtrado['stock_almacen'] ?></strong>
                · stock total: <strong><?= (int) $producto_filtrado['producto_stock'] ?></strong>
            <?php endif; ?>
        </p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a class="btn fd-btn-outline px-3 py-2" href="index.php?vista=productos">
            <i class="fas fa-capsules me-2"></i> Medicamentos
        </a>
        <a class="btn fd-btn-outline px-3 py-2" href="index.php?vista=entradas">
            <i class="fas fa-clock-rotate-left me-2"></i> Historial de entradas
        </a>
        <?php if (!$nuevo_medicamento): ?>
        <a class="btn fd-btn-outline px-3 py-2" href="index.php?vista=asignaciones&amp;medicamento=nuevo">
            <i class="fas fa-pills me-2"></i> Nuevo medicamento
        </a>
        <?php endif; ?>
        <?php if (!$mostrar_form || $nuevo_medicamento): ?>
        <a class="btn fd-btn-primary px-4 py-2" href="<?= e($url_nuevo) ?>">
            <i class="fas fa-plus me-2"></i> Entrada al almacén
        </a>
        <?php endif; ?>
    </div>
</div>

<?php if ($nuevo_medicamento):
    // v13: REGISTRAR UN MEDICAMENTO NUEVO se hace aquí (antes en Productos).
    // Es la misma ficha de vistas/producto_form.php, con su primer lote; al
    // guardarla se vuelve a esta pantalla con los lotes del medicamento.
    $en_asignaciones = true;
    echo render_flash();   // errores del último intento de guardar
    include __DIR__ . '/producto_form.php';
    return;   // en este modo no se muestra el resto de Asignaciones
endif; ?>

<?= render_flash(); ?>

<!-- ══════════ INDICADORES ══════════ -->
<div class="row g-3 mb-4">
    <?php
    // Stock en almacén: baja con los traslados. Stock total: solo con
    // ventas, bajas, ajustes y entradas (un traslado no lo cambia).
    $tarjetas = [
        ['Stock en almacén',      (int) $kpi['almacen'],                        'var(--fd-azul)', 'almacen'],
        ['En departamentos',      (int) $kpi['unidades'] - (int) $kpi['almacen'], '#7C3AED', ''],
        ['Stock total',           (int) $kpi['unidades'],                       'var(--fd-verde-medio)', ''],
        ['Lotes activos',         (int) $kpi['lotes'],                          'var(--texto-secundario)', ''],
        ['Lotes por vencer',      (int) $kpi['por_vencer'],                     '#EA580C', 'por_vencer'],
        ['Lotes vencidos',        (int) $kpi['vencidos'],                       '#DC2626', 'vencido'],
    ];
    foreach ($tarjetas as [$titulo, $valor, $color, $estado_link]): ?>
    <div class="col-6 col-md-4 col-xl-2">
        <div class="card border-0 shadow-sm h-100" style="border-radius:var(--borde-radio-lg);background:var(--fondo-tarjeta);border-left:4px solid <?= $color ?> !important">
            <div class="card-body py-3">
                <div style="font-size:.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.4px;color:var(--texto-secundario)"><?= $titulo ?></div>
                <div style="font-family:var(--fuente-titulo);font-size:1.7rem;font-weight:800;color:<?= $color ?>">
                    <?= number_format($valor, 0, ',', '.') ?>
                </div>
                <?php if ($estado_link === 'almacen' && $valor > 0): ?>
                    <a href="index.php?vista=asignaciones&dep=almacen" style="font-size:.78rem">Ver lotes</a>
                <?php elseif ($estado_link !== '' && $valor > 0): ?>
                    <a href="index.php?vista=asignaciones&estado=<?= $estado_link ?>" style="font-size:.78rem">Ver lotes</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<?php if ($traslado):
    $origen_dep = (int) ($traslado['departamento_id'] ?? 0);
    $origen_nom = $origen_dep > 0 ? $traslado['departamento_nombre'] : 'Almacén';
?>
<!-- ══════════ TRASLADO ══════════ -->
<div class="fd-form-card mb-4" id="form-traslado">
    <div class="fd-form-card__header">
        <h2 class="fd-form-card__title">
            <i class="fas fa-right-left me-2"></i> Trasladar mercancía
        </h2>
        <p class="fd-form-card__subtitle">
            Mueve unidades del lote <strong><?= e($traslado['lote_codigo']) ?></strong> de
            <strong><?= e($traslado['producto_nombre']) ?></strong>, hoy en <strong><?= e($origen_nom) ?></strong>
            (<?= (int) $traslado['cantidad_actual'] ?> unidades).
            El stock en almacén cambia; el stock total del medicamento no.
        </p>
    </div>
    <div class="fd-form-card__body">
        <?php if ((int) $traslado['cantidad_actual'] <= 0): ?>
            <div class="alert alert-warning mb-0">Este lote no tiene unidades para trasladar.</div>
        <?php else: ?>
        <form method="POST" action="php/lote_traslado.php">
            <?= csrf_input() ?>
            <input type="hidden" name="id" value="<?= (int) $traslado['lote_id'] ?>">
            <div class="row g-3">
                <div class="col-md-5">
                    <label class="form-label fw-semibold" for="tr_destino">Trasladar a *</label>
                    <select class="form-select" id="tr_destino" name="destino" required>
                        <option value="">Seleccionar...</option>
                        <?php if ($origen_dep > 0): ?>
                            <option value="0">Almacén (devolver)</option>
                        <?php endif; ?>
                        <?php foreach ($departamentos as $d):
                            if ((int) $d['departamento_id'] === $origen_dep) continue; ?>
                            <option value="<?= (int) $d['departamento_id'] ?>"><?= e($d['departamento_nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold" for="tr_cantidad">Cantidad *</label>
                    <input class="form-control" type="number" id="tr_cantidad" name="cantidad" required
                           data-validar="traslado" data-validar-param-lote="<?= (int) $traslado['lote_id'] ?>" data-validar-campo-destino="#tr_destino"
                           min="1" max="<?= (int) $traslado['cantidad_actual'] ?>" step="1"
                           value="<?= (int) $traslado['cantidad_actual'] ?>">
                    <div class="form-text">Máximo <?= (int) $traslado['cantidad_actual'] ?>.</div>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold" for="tr_motivo">Motivo (opcional)</label>
                    <input class="form-control" type="text" id="tr_motivo" name="motivo" maxlength="120"
                           placeholder="Ej: Reposición de estante">
                </div>
            </div>
            <div class="d-flex gap-3 flex-wrap pt-3 mt-3" style="border-top:1px solid var(--borde-color)">
                <button type="submit" class="btn fd-btn-primary px-4 py-2">
                    <i class="fas fa-right-left me-2"></i> Registrar traslado
                </button>
                <a class="btn fd-btn-outline px-4 py-2"
                   href="index.php?vista=asignaciones&producto=<?= (int) $traslado['producto_id'] ?>">Cancelar</a>
            </div>
        </form>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<?php if ($mostrar_form): ?>
<!-- ══════════ FORMULARIO ══════════ -->
<div class="fd-form-card mb-4">
    <div class="fd-form-card__header">
        <h2 class="fd-form-card__title">
            <i class="fas fa-box me-2"></i>
            <?= $editar_id > 0 ? 'Editar lote' : 'Entrada de mercancía al almacén' ?>
        </h2>
        <p class="fd-form-card__subtitle">
            <?= $editar_id > 0
                ? 'Si cambias la cantidad se registra un ajuste de inventario (por ejemplo, unidades dañadas).'
                : 'Mercancía nueva (compra): entra al almacén y se suma al stock total. Luego usa «Trasladar» para pasarla a un departamento.' ?>
        </p>
    </div>
    <div class="fd-form-card__body">
        <?php if (empty($medicamentos)): ?>
            <div class="alert alert-warning mb-0">
                Primero debes <a href="index.php?vista=asignaciones&amp;medicamento=nuevo">registrar un medicamento</a>.
            </div>
        <?php else: ?>
        <form method="POST" action="php/lote_guardar.php" id="form-lote"
              <?php if ($es_entrada): ?>
              data-url-datos="php/entrada_datos_producto.php"
              data-ubic-def="<?= e($reglas['ubic_def']) ?>"
              data-lote-def="<?= e($reglas['lote_prefijo'] !== '' ? $reglas['lote_prefijo'] . date('Ymd') : '') ?>"
              <?php endif; ?>>
            <?= csrf_input() ?>
            <input type="hidden" name="id" value="<?= (int) $form['lote_id'] ?>">
            <?php if ($es_entrada): ?>
            <div class="alert alert-info py-2 px-3" id="entrada-autorrelleno" style="display:none;font-size:.88rem" aria-live="polite"></div>
            <?php endif; ?>

            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label fw-semibold" for="lote_producto">Medicamento *</label>
                    <?php if ($editar_id > 0): ?>
                        <?php foreach ($medicamentos as $m) {
                            if ((int) $m['producto_id'] === (int) $form['producto_id']) { ?>
                                <input class="form-control" type="text" id="lote_producto" disabled
                                       value="<?= e($m['producto_nombre'] . ' · ' . $m['producto_codigo']) ?>">
                        <?php } } ?>
                        <div class="form-text">El medicamento de un lote no se puede cambiar.</div>
                    <?php else: ?>
                        <select class="form-select" id="lote_producto" name="producto_id" required>
                            <option value="">Seleccionar...</option>
                            <?php foreach ($medicamentos as $m): ?>
                                <option value="<?= (int) $m['producto_id'] ?>"
                                    <?= (int) $form['producto_id'] === (int) $m['producto_id'] ? 'selected' : '' ?>>
                                    <?= e($m['producto_nombre']) ?>
                                    <?= !empty($m['concentracion']) ? '· ' . e($m['concentracion']) : '' ?>
                                    (<?= e($m['producto_codigo']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    <?php endif; ?>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold" for="lote_codigo">Código de lote *</label>
                    <input class="form-control" type="text" id="lote_codigo" name="lote_codigo"
                           value="<?= e($form['lote_codigo']) ?>" maxlength="50" required autocomplete="off"
                           placeholder="Ej: L-202610"
                           data-validar="lote" <?= $es_entrada && $form['lote_codigo'] !== '' ? 'data-auto="1"' : '' ?>
                           <?= $es_entrada ? 'data-validar-campo-producto="#lote_producto" data-validar-param-entrada="1" data-validar-campo-venc="#lote_venc"'
                                           : 'data-validar-param-producto="' . (int) $form['producto_id'] . '"' ?>
                           data-validar-param-lugar="<?= (int) $form['departamento_id'] ?>"
                           data-validar-param-excluir="<?= (int) $form['lote_id'] ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold" for="lote_venc">
                        Fecha de vencimiento<?= $es_entrada && $reglas['req_venc'] ? ' *' : '' ?>
                    </label>
                    <input class="form-control" type="date" id="lote_venc" name="fecha_vencimiento"
                           value="<?= e((string) $form['fecha_vencimiento']) ?>"
                           <?= $es_entrada ? 'data-validar="vencimiento"' : '' ?>
                           <?= $es_entrada && $reglas['req_venc'] ? 'required' : '' ?>
                           <?= $venc_min !== '' ? 'min="' . $venc_min . '"' : '' ?>>
                    <?php if ($venc_min !== ''): ?>
                        <div class="form-text">Desde el <?= date('d/m/Y', strtotime($venc_min)) ?> (regla de entrada).</div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="row g-3 mt-1">
                <div class="col-md-3">
                    <label class="form-label fw-semibold" for="lote_cantidad">
                        <?= $editar_id > 0 ? 'Cantidad actual *' : 'Cantidad que ingresa *' ?>
                    </label>
                    <input class="form-control" type="number" id="lote_cantidad" name="cantidad"
                           value="<?= e((string) $form['cantidad_actual']) ?>" min="0" step="1" required
                           placeholder="0">
                    <?php if ($editar_id > 0): ?>
                        <div class="form-text">Ingresó con <?= (int) $form['cantidad_inicial'] ?> unidades.</div>
                    <?php endif; ?>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold" for="lote_ubicacion">
                        Ubicación<?= $es_entrada && $reglas['req_ubic'] ? ' *' : '' ?>
                    </label>
                    <input class="form-control" type="text" id="lote_ubicacion" name="ubicacion" data-validar="ubicacion"
                           value="<?= e((string) $form['ubicacion']) ?>" maxlength="100" list="lista-ubicaciones"
                           <?= $es_entrada && $form['ubicacion'] !== '' ? 'data-auto="1"' : '' ?>
                           placeholder="Ej: Estante A2" <?= $es_entrada && $reglas['req_ubic'] ? 'required' : '' ?>>
                    <datalist id="lista-ubicaciones">
                        <?php foreach ($ubicaciones_usadas as $ub): ?><option value="<?= e($ub) ?>"><?php endforeach; ?>
                    </datalist>
                </div>
                <div class="col-md-5">
                    <?php
                    $lugar = 'Almacén';
                    foreach ($departamentos as $d) {
                        if ((int) $form['departamento_id'] === (int) $d['departamento_id']) $lugar = $d['departamento_nombre'];
                    }
                    ?>
                    <label class="form-label fw-semibold" for="lote_lugar">Lugar</label>
                    <input class="form-control" type="text" id="lote_lugar" disabled value="<?= e($lugar) ?>">
                    <div class="form-text">
                        <?= $editar_id > 0
                            ? 'Para mover unidades a otro lugar usa «Trasladar» en el listado.'
                            : 'La mercancía nueva siempre entra al almacén.' ?>
                    </div>
                </div>
            </div>

            <div class="row g-3 mt-1">
                <div class="col-md-<?= $editar_id > 0 ? '6' : '12' ?>">
                    <label class="form-label fw-semibold" for="lote_nota">
                        Nota<?= $es_entrada && $reglas['req_nota'] ? ' *' : '' ?>
                    </label>
                    <input class="form-control" type="text" id="lote_nota" name="lote_nota"
                           value="<?= e((string) $form['lote_nota']) ?>" maxlength="255"
                           placeholder="Ej: Factura de compra 000123" <?= $es_entrada && $reglas['req_nota'] ? 'required' : '' ?>>
                </div>
                <?php if ($editar_id > 0): ?>
                <div class="col-md-6">
                    <label class="form-label fw-semibold" for="lote_motivo">Motivo del ajuste de cantidad</label>
                    <input class="form-control" type="text" id="lote_motivo" name="motivo" maxlength="150"
                           placeholder="Ej: Conteo físico, unidad dañada...">
                    <div class="form-text">Solo se usa si modificas la cantidad.</div>
                </div>
                <?php endif; ?>
            </div>

            <div class="d-flex gap-3 flex-wrap pt-3 mt-3" style="border-top:1px solid var(--borde-color)">
                <button type="submit" class="btn fd-btn-primary px-4 py-2">
                    <i class="fas fa-save me-2"></i>
                    <?= $editar_id > 0 ? 'Guardar cambios' : 'Registrar entrada' ?>
                </button>
                <a class="btn fd-btn-outline px-4 py-2"
                   href="index.php?vista=asignaciones<?= $f_producto > 0 ? '&producto=' . $f_producto : '' ?>">Cancelar</a>
            </div>
        </form>

        <?php if ($es_entrada): $rv = $reglas_vista; ?>
        <!-- v12: REGLAS DE ENTRADA (antes en Gestión > Configuración) -->
        <details class="mt-4 fd-reglas-entrada" id="reglas-entrada" <?= $reglas_form ? 'open' : '' ?>
                 style="border:1px solid var(--borde-color);border-radius:var(--borde-radio);padding:.75rem 1rem;background:var(--fondo-input)">
            <summary class="fw-bold" style="cursor:pointer;color:var(--fd-azul)">
                <i class="fas fa-sliders-h me-2"></i> Reglas de entrada
                <span class="fw-normal text-muted" style="font-size:.82rem">
                    · Obligatorios: <?= e(implode(', ', array_filter([
                        'código y cantidad',
                        $reglas['req_venc'] ? 'vencimiento' : '',
                        $reglas['req_ubic'] ? 'ubicación' : '',
                        $reglas['req_nota'] ? 'nota' : '',
                    ]))) ?>
                    <?= $reglas['venc_min_dias'] !== null ? '· vencimiento mínimo ' . (int) $reglas['venc_min_dias'] . ' días' : '' ?>
                </span>
            </summary>
            <?php if ($puede_reglas): ?>
            <form method="POST" action="php/entrada_reglas_guardar.php" class="mt-3" id="form-reglas-entrada">
                <?= csrf_input() ?>
                <input type="hidden" name="producto" value="<?= (int) $f_producto ?>">
                <p class="form-text mt-0 mb-3">
                    Reglas de este formulario «Entrada al almacén» y de la corrección de entradas.
                    El código de lote y la cantidad siempre son obligatorios.
                </p>
                <span class="form-label fw-semibold d-block">Campos obligatorios</span>
                <?php foreach (['req_venc' => 'Fecha de vencimiento', 'req_ubic' => 'Ubicación', 'req_nota' => 'Nota (por ejemplo, la factura de compra)'] as $clave => $etq): ?>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="<?= $clave ?>" id="re-<?= $clave ?>" value="1"
                               <?= !empty($rv[$clave]) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="re-<?= $clave ?>"><?= e($etq) ?></label>
                    </div>
                <?php endforeach; ?>
                <div class="row g-3 mt-1">
                    <div class="col-md-4">
                        <label class="form-label fw-semibold" for="re-venc-min">Vencimiento mínimo (días)</label>
                        <input class="form-control" type="number" id="re-venc-min" name="venc_min_dias" min="0" max="3650" step="1"
                               value="<?= $rv['venc_min_dias'] === null ? '' : e((string) $rv['venc_min_dias']) ?>" placeholder="Sin mínimo">
                        <div class="form-text">Vacío: sin mínimo. 0: no se aceptan productos vencidos. 180: deben vencer en 6 meses o más.</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold" for="re-ubic-def">Ubicación por defecto</label>
                        <input class="form-control" type="text" id="re-ubic-def" name="ubic_def" maxlength="100" list="lista-ubicaciones"
                               value="<?= e((string) $rv['ubic_def']) ?>" placeholder="Ej: Depósito principal">
                        <div class="form-text">Se escribe sola si el medicamento aún no tiene lotes.</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold" for="re-lote-pref">Prefijo del código de lote</label>
                        <input class="form-control" type="text" id="re-lote-pref" name="lote_prefijo" maxlength="20"
                               value="<?= e((string) $rv['lote_prefijo']) ?>" placeholder="Ej: L-"
                               pattern="[A-Za-z0-9\-_.]{0,20}" title="Letras, números y - _ . (máximo 20)">
                        <div class="form-text">Si lo pones, se propone «prefijo + fecha» (ej. L-<?= date('Ymd') ?>) cuando el medicamento no tiene lotes.</div>
                    </div>
                </div>
                <div class="mt-3">
                    <button type="submit" class="btn btn-sm fd-btn-primary px-3">
                        <i class="fas fa-save me-1"></i> Guardar reglas
                    </button>
                </div>
            </form>
            <?php else: ?>
                <p class="form-text mt-2 mb-0">
                    Ubicación por defecto: <?= $reglas['ubic_def'] !== '' ? e($reglas['ubic_def']) : '—' ?>
                    · Prefijo del lote: <?= $reglas['lote_prefijo'] !== '' ? e($reglas['lote_prefijo']) : '—' ?>.
                    Solo un administrador puede cambiar estas reglas.
                </p>
            <?php endif; ?>
        </details>
        <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<!-- ══════════ FILTROS ══════════ -->
<div class="fd-filter-bar mb-3">
    <form method="GET" action="index.php">
        <input type="hidden" name="vista" value="asignaciones">
        <div class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label fw-semibold" for="as-q">Buscar</label>
                <input class="form-control" type="text" id="as-q" name="q" value="<?= e($busqueda) ?>"
                       placeholder="Medicamento, código o lote...">
            </div>
            <div class="col-md-3">
                <label class="form-label fw-semibold" for="as-prod">Medicamento</label>
                <select class="form-select" id="as-prod" name="producto">
                    <option value="0">Todos</option>
                    <?php foreach ($medicamentos as $m): ?>
                        <option value="<?= (int) $m['producto_id'] ?>" <?= $f_producto === (int) $m['producto_id'] ? 'selected' : '' ?>>
                            <?= e($m['producto_nombre']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label fw-semibold" for="as-estado">Estado</label>
                <select class="form-select" id="as-estado" name="estado">
                    <option value="">Todos</option>
                    <?php foreach ($estados as $clave => $etiqueta): ?>
                        <option value="<?= $clave ?>" <?= $f_estado === $clave ? 'selected' : '' ?>><?= e($etiqueta) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label fw-semibold" for="as-dep">Lugar</label>
                <select class="form-select" id="as-dep" name="dep">
                    <option value="0">Todos</option>
                    <option value="almacen" <?= $f_almacen ? 'selected' : '' ?>>Almacén</option>
                    <?php foreach ($departamentos as $d): ?>
                        <option value="<?= (int) $d['departamento_id'] ?>" <?= $f_depto === (int) $d['departamento_id'] ? 'selected' : '' ?>>
                            <?= e($d['departamento_nombre']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn fd-btn-primary flex-grow-1">Filtrar</button>
                <?php if ($hay_filtros): ?>
                <a class="btn fd-btn-outline" href="index.php?vista=asignaciones" title="Quitar filtros">✕</a>
                <?php endif; ?>
            </div>
        </div>
    </form>
</div>

<!-- ══════════ LISTADO ══════════ -->
<div class="fd-table-card">
    <?php if (empty($lotes)): ?>
        <div class="text-center py-5">
            <h5 style="font-weight:700;opacity:.6">No hay asignaciones</h5>
            <p class="text-muted mb-3">
                <?= $hay_filtros ? 'Ningún lote coincide con los filtros.' : 'Aún no se ha registrado ningún lote.' ?>
            </p>
            <a href="<?= e($url_nuevo) ?>" class="btn fd-btn-primary">Registrar entrada al almacén</a>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table fd-table mb-0">
                <thead>
                    <tr>
                        <th>Medicamento</th>
                        <th>Lote</th>
                        <th>Vencimiento</th>
                        <th class="text-center">Estado</th>
                        <th class="text-end">Cantidad</th>
                        <th>Ubicación</th>
                        <th>Lugar</th>
                        <th class="text-end">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($lotes as $l):
                    $estado = inv_estado_lote($l);
                    $activo = (int) $l['lote_activo'] === 1;
                ?>
                    <tr style="<?= $activo ? '' : 'opacity:.6' ?>">
                        <td>
                            <a href="index.php?vista=asignaciones&producto=<?= (int) $l['producto_id'] ?>"
                               class="fw-bold text-decoration-none" style="color:var(--texto-principal)"
                               title="Ver todos los lotes de este medicamento">
                                <?= e($l['producto_nombre']) ?>
                            </a>
                            <div style="font-size:.75rem;color:var(--texto-secundario)">
                                <?= e($l['producto_codigo']) ?>
                                <?= !empty($l['categoria_nombre']) ? ' · ' . e($l['categoria_nombre']) : '' ?>
                            </div>
                        </td>
                        <td>
                            <code style="font-size:.82rem;background:var(--fondo-input);padding:3px 8px;border-radius:6px;color:var(--fd-azul);font-weight:700">
                                <?= e($l['lote_codigo']) ?>
                            </code>
                            <?php if (!empty($l['lote_nota'])): ?>
                                <div style="font-size:.72rem;color:var(--texto-secundario);max-width:200px"><?= e($l['lote_nota']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?= !empty($l['fecha_vencimiento'])
                                ? e(date('d/m/Y', strtotime($l['fecha_vencimiento'])))
                                : '<span style="color:var(--texto-secundario)">Sin fecha</span>' ?>
                        </td>
                        <td class="text-center">
                            <span class="badge" style="background:<?= $estado['color'] ?>;color:#fff"><?= e($estado['etiqueta']) ?></span>
                        </td>
                        <td class="text-end">
                            <span class="fw-bold" style="font-size:1rem"><?= (int) $l['cantidad_actual'] ?></span>
                            <span style="font-size:.75rem;color:var(--texto-secundario)">/ <?= (int) $l['cantidad_inicial'] ?></span>
                            <?php if (!empty($l['reparto_deptos'])): ?>
                                <!-- Lote del almacén: dónde está el resto de este lote -->
                                <div style="font-size:.72rem;color:#7C3AED;line-height:1.35;margin-top:2px"
                                     title="Unidades de este mismo lote que están en departamentos">
                                    <?php foreach (explode('|', $l['reparto_deptos']) as $reparto): ?>
                                        <div><i class="fas fa-arrow-right me-1"></i><?= e($reparto) ?></div>
                                    <?php endforeach; ?>
                                </div>
                            <?php elseif (!empty($l['departamento_id']) && (int) $l['mismo_lote_almacen'] > 0): ?>
                                <!-- Lote de departamento: lo que queda de este lote en el almacén -->
                                <div style="font-size:.72rem;color:#3B82F6;margin-top:2px"
                                     title="Unidades de este mismo lote que siguen en el almacén">
                                    <i class="fas fa-warehouse me-1"></i>Almacén: <?= (int) $l['mismo_lote_almacen'] ?>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td><?= e($l['ubicacion'] ?? '') ?: '<span style="color:var(--texto-secundario)">—</span>' ?></td>
                        <td>
                            <?php if (!empty($l['departamento_id'])): ?>
                                <?= e($l['departamento_nombre'] ?? '') ?>
                            <?php else: ?>
                                <span class="badge" style="background:#2563EB;color:#fff">
                                    <i class="fas fa-warehouse me-1"></i> Almacén
                                </span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end">
                            <div class="d-inline-flex gap-1 flex-wrap justify-content-end">
                                <?php if ($activo && (int) $l['cantidad_actual'] > 0): ?>
                                <a class="btn btn-sm fd-btn-primary"
                                   href="index.php?vista=asignaciones&trasladar=<?= (int) $l['lote_id'] ?>&producto=<?= (int) $l['producto_id'] ?>#form-traslado"
                                   title="Mover unidades entre el almacén y los departamentos">
                                    Trasladar
                                </a>
                                <?php endif; ?>
                                <a class="btn btn-sm fd-btn-outline"
                                   href="index.php?vista=asignaciones&editar=<?= (int) $l['lote_id'] ?>&producto=<?= (int) $l['producto_id'] ?>">
                                    Editar
                                </a>
                                <?php if ($activo): ?>
                                <form method="POST" action="php/lote_estado.php" class="m-0 fd-form-baja">
                                    <?= csrf_input() ?>
                                    <input type="hidden" name="accion" value="baja">
                                    <input type="hidden" name="id" value="<?= (int) $l['lote_id'] ?>">
                                    <input type="hidden" name="motivo" value="">
                                    <button type="submit" class="btn btn-sm btn-outline-warning"
                                            data-lote="<?= e($l['lote_codigo']) ?>"
                                            data-unidades="<?= (int) $l['cantidad_actual'] ?>"
                                            title="Retirar este lote del inventario">
                                        Dar de baja
                                    </button>
                                </form>
                                <?php else: ?>
                                <form method="POST" action="php/lote_estado.php" class="m-0">
                                    <?= csrf_input() ?>
                                    <input type="hidden" name="accion" value="reactivar">
                                    <input type="hidden" name="id" value="<?= (int) $l['lote_id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-success">Reactivar</button>
                                </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div class="fd-table-footer d-flex align-items-center justify-content-between flex-wrap gap-2">
            <span style="font-size:.82rem;color:var(--texto-secundario)">
                Mostrando <?= count($lotes) ?> lote<?= count($lotes) !== 1 ? 's' : '' ?><?= count($lotes) >= 300 ? ' (máximo 300; usa los filtros para acotar)' : '' ?>
            </span>
            <span style="font-size:.82rem;color:var(--texto-secundario)">
                Las ventas descuentan primero del lote que vence antes. Un traslado no cambia el stock total.
            </span>
        </div>
    <?php endif; ?>
</div>

<script>
// v12: AUTORRELLENO de la entrada. Al elegir el medicamento se traen
// (fetch) el código de lote, el vencimiento, la ubicación y la cantidad
// de su último lote —los que se escribieron al registrarlo—, para no
// escribirlos dos veces. Solo se pisan los campos vacíos o los que puso
// el propio sistema; lo que el usuario escribió no se toca.
(function () {
    const form = document.getElementById('form-lote');
    if (!form || !form.dataset.urlDatos) return;
    const sel   = document.getElementById('lote_producto');
    const aviso = document.getElementById('entrada-autorrelleno');
    const campos = {
        codigo:      document.getElementById('lote_codigo'),
        vencimiento: document.getElementById('lote_venc'),
        ubicacion:   document.getElementById('lote_ubicacion'),
        cantidad:    document.getElementById('lote_cantidad'),
    };
    // Lo que el usuario escribe deja de ser "automático"
    Object.values(campos).forEach(function (c) {
        if (!c) return;
        c.addEventListener('input', function (ev) { if (ev.isTrusted) c.dataset.auto = '0'; });
    });
    const libre = c => c && (c.value.trim() === '' || c.dataset.auto === '1' || c.value === '0');
    const poner = function (c, valor) {
        if (!c || valor === '' || valor === null || valor === undefined || !libre(c)) return false;
        c.value = valor;
        c.dataset.auto = '1';
        c.dispatchEvent(new Event('input', { bubbles: true }));
        c.dispatchEvent(new Event('change', { bubbles: true }));
        return true;
    };
    const mostrar = function (html, clase) {
        aviso.className = 'alert py-2 px-3 ' + (clase || 'alert-info');
        aviso.innerHTML = html;
        aviso.style.display = html ? '' : 'none';
    };
    const esc = t => String(t).replace(/[&<>"']/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));
    let controlador = null;

    async function cargar() {
        const id = sel.value;
        if (!id) { mostrar(''); return; }
        if (controlador) controlador.abort();
        controlador = new AbortController();
        mostrar('<i class="fas fa-spinner fa-spin me-1"></i> Buscando los datos del medicamento…');
        try {
            const r = await fetch(form.dataset.urlDatos + '?producto=' + encodeURIComponent(id),
                { headers: { 'Accept': 'application/json' }, credentials: 'same-origin', signal: controlador.signal });
            const d = await r.json();
            if (!r.ok) { mostrar(esc(d.error || 'No se pudieron traer los datos.'), 'alert-warning'); return; }
            const l = d.lote, p = d.producto;
            // Lo que se rellenó solo con el medicamento anterior se borra;
            // si este no trae dato, quedan los valores por defecto de las reglas
            Object.entries(campos).forEach(function ([k, c]) {
                if (c && c.dataset.auto === '1') {
                    c.value = k === 'codigo' ? (form.dataset.loteDef || '') : (k === 'ubicacion' ? (form.dataset.ubicDef || '') : '');
                }
            });
            const fuente = l || { codigo: p.lote, vencimiento: p.vencimiento, ubicacion: p.ubicacion, cantidad: '' };
            const puestos = [];
            if (poner(campos.codigo, fuente.codigo)) puestos.push('código de lote');
            if (poner(campos.vencimiento, fuente.vencimiento)) puestos.push('vencimiento');
            if (poner(campos.ubicacion, fuente.ubicacion)) puestos.push('ubicación');
            if (l && l.cantidad > 0 && poner(campos.cantidad, String(l.cantidad))) puestos.push('cantidad');
            if (l) {
                mostrar('<i class="fas fa-magic me-1"></i> ' + (puestos.length ? 'Se rellenó ' + esc(puestos.join(', ')) : 'Datos')
                    + ' con el lote <strong>' + esc(l.codigo) + '</strong>'
                    + (l.registrado ? ' (registrado el ' + esc(l.registrado) + ')' : '')
                    + (l.en_almacen ? ', que tiene ' + l.cantidad_actual + ' unidades en el almacén' : '') + '. '
                    + 'Si es más mercancía de ese lote, la cantidad <strong>se sumará</strong> a él. '
                    + 'Si es una compra con otro vencimiento, cambia el código y la fecha.');
            } else if (puestos.length) {
                mostrar('<i class="fas fa-magic me-1"></i> Se rellenó ' + esc(puestos.join(', ')) + ' con los datos de la ficha del medicamento.');
            } else {
                mostrar('Este medicamento aún no tiene lotes: escribe los datos de la mercancía.', 'alert-light border');
            }
        } catch (e) {
            if (e.name !== 'AbortError') mostrar('No se pudieron traer los datos del medicamento; escríbelos a mano.', 'alert-warning');
        }
    }
    sel.addEventListener('change', cargar);
    if (sel.value) cargar();   // llegó con el medicamento ya elegido
})();

// "Dar de baja": pedir el motivo y confirmar antes de enviar
document.querySelectorAll('.fd-form-baja').forEach(function (form) {
    form.addEventListener('submit', function (ev) {
        const btn      = form.querySelector('button[type=submit]');
        const unidades = parseInt(btn.dataset.unidades, 10) || 0;
        const motivo   = prompt(
            'Vas a dar de baja el lote ' + btn.dataset.lote +
            (unidades > 0 ? ' (' + unidades + ' unidades saldrán del stock)' : '') +
            '.\n\nEscribe el motivo (vencido, dañado, devolución...):',
            'Vencido'
        );
        if (motivo === null) {
            ev.preventDefault();
            return;
        }
        form.querySelector('input[name=motivo]').value = motivo;
    });
});
</script>
