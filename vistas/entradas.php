<?php
/**
 * vistas/entradas.php
 * HISTORIAL DE ENTRADAS de mercancía y su CORRECCIÓN.
 *
 * Lista cada entrada registrada (movimiento ENTRADA de un lote: entrada
 * al almacén o registro inicial al crear el medicamento) y permite
 * corregir la cantidad recibida, el código de lote, el vencimiento y la
 * nota. Cada corrección pide un motivo y queda en la tabla
 * entrada_correccion (antes / después, quién y cuándo); si cambia la
 * cantidad, además se registra un AJUSTE en el inventario.
 * La corrección la guarda php/entrada_corregir.php.
 *
 * Acceso: administradores y agregadores.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';

if (!puede_gestionar_usuarios() && !puede_agregar()) {
    redirigir('index.php?vista=inicio&acceso=denegado');
}
$pdo = conexion();

// v18: mismo plazo que php/entrada_corregir.php
if (!defined('ENTRADA_CORRECCION_DIAS')) {
    define('ENTRADA_CORRECCION_DIAS', 7);
}

// ── Filtros ─────────────────────────────────────────────────
$fecha_ok   = fn($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';
$f_producto = isset($_GET['producto']) && ctype_digit((string) $_GET['producto']) ? (int) $_GET['producto'] : 0;
$f_desde    = $fecha_ok($_GET['desde'] ?? '');
$f_hasta    = $fecha_ok($_GET['hasta'] ?? '');
$f_texto    = limpiar($_GET['q'] ?? '');

// Entradas = movimientos ENTRADA con lote (no las reactivaciones de lotes)
$where  = ["m.tipo_movimiento = 'ENTRADA'", 'm.lote_id IS NOT NULL', "m.motivo NOT LIKE 'Reactivacion%'"];
$params = [];
if ($f_producto > 0) { $where[] = 'm.producto_id = :p';            $params[':p'] = $f_producto; }
if ($f_desde !== '') { $where[] = 'm.fecha_movimiento >= :d';      $params[':d'] = $f_desde . ' 00:00:00'; }
if ($f_hasta !== '') { $where[] = 'm.fecha_movimiento <= :h';      $params[':h'] = $f_hasta . ' 23:59:59'; }
if ($f_texto !== '') {
    $where[] = '(l.lote_codigo LIKE :t1 OR l.lote_nota LIKE :t2 OR p.producto_nombre LIKE :t3)';
    $params[':t1'] = $params[':t2'] = $params[':t3'] = '%' . $f_texto . '%';
}

// Cantidad vigente de cada entrada = la de su última corrección (o la original)
$sql_entradas = 'SELECT m.movimiento_id, m.producto_id, m.lote_id, m.cantidad, m.fecha_movimiento, m.motivo,
            p.producto_nombre, p.producto_codigo, p.concentracion,
            l.lote_codigo, l.fecha_vencimiento, l.lote_nota, l.ubicacion, l.cantidad_actual, l.lote_activo,
            l.departamento_id, d.departamento_nombre,
            u.usuario_nombre, u.usuario_apellido,
            (SELECT c.cantidad_despues FROM entrada_correccion c WHERE c.movimiento_id = m.movimiento_id
              ORDER BY c.correccion_id DESC LIMIT 1) AS cantidad_corregida,
            (SELECT COUNT(*) FROM entrada_correccion c2 WHERE c2.movimiento_id = m.movimiento_id) AS correcciones
       FROM movimiento_inventario m
       JOIN producto p            ON p.producto_id = m.producto_id
       JOIN producto_lote l       ON l.lote_id = m.lote_id
       LEFT JOIN departamentos d  ON d.departamento_id = l.departamento_id
       LEFT JOIN usuario u        ON u.usuario_id = m.usuario_id
      WHERE ';
$st = $pdo->prepare($sql_entradas . implode(' AND ', $where) . ' ORDER BY m.fecha_movimiento DESC, m.movimiento_id DESC LIMIT 200');
$st->execute($params);
$entradas = $st->fetchAll();

$medicamentos = $pdo->query('SELECT producto_id, producto_nombre FROM producto ORDER BY producto_nombre')->fetchAll();

// ── Entrada a corregir ──────────────────────────────────────
$corregir_id = isset($_GET['corregir']) && ctype_digit((string) $_GET['corregir']) ? (int) $_GET['corregir'] : 0;
$entrada = null;
$historial = [];
if ($corregir_id > 0) {
    $st = $pdo->prepare($sql_entradas . "m.movimiento_id = :id AND m.tipo_movimiento = 'ENTRADA' AND m.lote_id IS NOT NULL");
    $st->execute([':id' => $corregir_id]);
    $entrada = $st->fetch() ?: null;
    if ($entrada) {
        $st = $pdo->prepare(
            'SELECT c.*, u.usuario_nombre, u.usuario_apellido FROM entrada_correccion c
               LEFT JOIN usuario u ON u.usuario_id = c.usuario_id
              WHERE c.movimiento_id = :id ORDER BY c.correccion_id DESC'
        );
        $st->execute([':id' => $corregir_id]);
        $historial = $st->fetchAll();
    }
}
$previo = $_SESSION['entrada_form'] ?? null;
unset($_SESSION['entrada_form']);

$reglas  = entrada_reglas();
$vigente = fn(array $e) => $e['cantidad_corregida'] !== null ? (int) $e['cantidad_corregida'] : (int) $e['cantidad'];
$quien   = fn(array $r) => trim(($r['usuario_nombre'] ?? '') . ' ' . ($r['usuario_apellido'] ?? '')) ?: '—';
$fecha   = fn(?string $f) => $f ? date('d/m/Y', strtotime($f)) : 'Sin fecha';
$hay_filtros = $f_producto > 0 || $f_desde !== '' || $f_hasta !== '' || $f_texto !== '';
?>

<div class="d-flex align-items-center justify-content-between flex-wrap gap-3 mb-4">
    <div>
        <h1 class="fd-section-title mb-1">
            <i class="fas fa-clock-rotate-left me-2"></i> Historial de entradas
        </h1>
        <p class="fd-section-subtitle mb-0">
            Mercancía que entró al inventario. Si una entrada se registró mal, usa «Corregir»: cada cambio pide un motivo y queda guardado.
        </p>
    </div>
    <a class="btn fd-btn-outline px-3 py-2" href="index.php?vista=asignaciones">
        <i class="fas fa-boxes-stacked me-2"></i> Asignaciones (lotes)
    </a>
</div>

<?= render_flash(); ?>

<?php if ($corregir_id > 0 && !$entrada): ?>
    <div class="alert alert-warning">Esa entrada no existe o no se puede corregir.</div>
<?php endif; ?>

<?php if ($entrada):
    $cant_vigente = $vigente($entrada);
    $salieron     = max(0, $cant_vigente - (int) $entrada['cantidad_actual']);
    $minimo       = $salieron;   // no se puede bajar de lo que ya salió del lote
    $v = [
        'cantidad' => $previo['cantidad'] ?? $cant_vigente,
        'codigo'   => $previo['codigo']   ?? $entrada['lote_codigo'],
        'venc'     => $previo['venc']     ?? (string) $entrada['fecha_vencimiento'],
        'nota'     => $previo['nota']     ?? (string) $entrada['lote_nota'],
        'motivo'   => $previo['motivo']   ?? '',
    ];
    $venc_min = $reglas['venc_min_dias'] !== null ? date('Y-m-d', strtotime('+' . $reglas['venc_min_dias'] . ' days')) : '';
?>
<!-- ══════════ CORREGIR ENTRADA ══════════ -->
<div class="fd-form-card mb-4" id="form-correccion">
    <div class="fd-form-card__header">
        <h2 class="fd-form-card__title"><i class="fas fa-pen-to-square me-2"></i> Corregir entrada</h2>
        <p class="fd-form-card__subtitle">
            <?= e($entrada['producto_nombre']) ?> · lote <strong><?= e($entrada['lote_codigo']) ?></strong>
            · registrada el <?= e(date('d/m/Y H:i', strtotime($entrada['fecha_movimiento']))) ?> por <?= e($quien($entrada)) ?>
            con <?= (int) $entrada['cantidad'] ?> unidades<?= $entrada['cantidad_corregida'] !== null ? ' (hoy figura con ' . $cant_vigente . ')' : '' ?>.
        </p>
    </div>
    <div class="fd-form-card__body">
        <?php if ((int) $entrada['lote_activo'] !== 1): ?>
            <div class="alert alert-warning">El lote está dado de baja: solo se pueden corregir el código, el vencimiento y la nota. Reactívalo para corregir la cantidad.</div>
        <?php endif; ?>
        <form method="POST" action="php/entrada_corregir.php">
            <?= csrf_input() ?>
            <input type="hidden" name="id" value="<?= (int) $entrada['movimiento_id'] ?>">
            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label fw-semibold" for="ec_cantidad">Cantidad recibida *</label>
                    <input class="form-control" type="number" id="ec_cantidad" name="cantidad" required step="1"
                           min="<?= $minimo ?>" value="<?= (int) $v['cantidad'] ?>"
                           <?= (int) $entrada['lote_activo'] !== 1 ? 'readonly' : '' ?>>
                    <div class="form-text">
                        Quedan <?= (int) $entrada['cantidad_actual'] ?> en el lote<?= $salieron > 0 ? '; ya salieron ' . $salieron . ' (vendidas, trasladadas o ajustadas), así que el mínimo es ' . $minimo : '' ?>.
                    </div>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold" for="ec_codigo">Código de lote *</label>
                    <input class="form-control" type="text" id="ec_codigo" name="lote_codigo" required maxlength="50"
                           value="<?= e($v['codigo']) ?>" autocomplete="off"
                           data-validar="lote" data-validar-param-producto="<?= (int) $entrada['producto_id'] ?>"
                           data-validar-param-lugar="<?= (int) $entrada['departamento_id'] ?>"
                           data-validar-param-excluir="<?= (int) $entrada['lote_id'] ?>">
                    <div class="form-text">Solo cambia este lote (los trasladados conservan su código).</div>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold" for="ec_venc">Vencimiento<?= $reglas['req_venc'] ? ' *' : '' ?></label>
                    <input class="form-control" type="date" id="ec_venc" name="fecha_vencimiento" data-validar="vencimiento" value="<?= e($v['venc']) ?>"
                           <?= $reglas['req_venc'] ? 'required' : '' ?> <?= $venc_min !== '' ? 'min="' . $venc_min . '"' : '' ?>>
                </div>
                <div class="col-md-3">
                    <label class="form-label fw-semibold" for="ec_nota">Nota<?= $reglas['req_nota'] ? ' *' : '' ?></label>
                    <input class="form-control" type="text" id="ec_nota" name="lote_nota" maxlength="255" value="<?= e($v['nota']) ?>"
                           <?= $reglas['req_nota'] ? 'required' : '' ?>>
                </div>
                <div class="col-12">
                    <label class="form-label fw-semibold" for="ec_motivo">Motivo de la corrección *</label>
                    <input class="form-control" type="text" id="ec_motivo" name="motivo" required minlength="5" maxlength="150"
                           value="<?= e($v['motivo']) ?>" placeholder="Ej: La factura decía 48 cajas, no 50">
                </div>
            </div>
            <div class="d-flex gap-3 flex-wrap pt-3 mt-3" style="border-top:1px solid var(--borde-color)">
                <button type="submit" class="btn fd-btn-primary px-4 py-2"><i class="fas fa-save me-2"></i> Guardar corrección</button>
                <a class="btn fd-btn-outline px-4 py-2" href="index.php?vista=entradas">Cancelar</a>
            </div>
        </form>

        <?php if ($historial): ?>
        <h3 class="h6 fw-bold mt-4 mb-2">Correcciones anteriores de esta entrada</h3>
        <div class="table-responsive">
            <table class="table table-sm mb-0" style="font-size:.85rem">
                <thead><tr><th>Fecha</th><th>Quién</th><th>Cambios</th><th>Motivo</th></tr></thead>
                <tbody>
                <?php foreach ($historial as $h):
                    $cambios = [];
                    if ((int) $h['cantidad_antes'] !== (int) $h['cantidad_despues']) $cambios[] = 'Cantidad: ' . (int) $h['cantidad_antes'] . ' → ' . (int) $h['cantidad_despues'];
                    if ($h['lote_antes'] !== $h['lote_despues']) $cambios[] = 'Lote: ' . $h['lote_antes'] . ' → ' . $h['lote_despues'];
                    if ($h['venc_antes'] !== $h['venc_despues']) $cambios[] = 'Vencimiento: ' . $fecha($h['venc_antes']) . ' → ' . $fecha($h['venc_despues']);
                    if ((string) $h['nota_antes'] !== (string) $h['nota_despues']) $cambios[] = 'Nota cambiada';
                ?>
                    <tr>
                        <td><?= e(date('d/m/Y H:i', strtotime($h['creado_en']))) ?></td>
                        <td><?= e($quien($h)) ?></td>
                        <td><?= e(implode(' · ', $cambios) ?: '—') ?></td>
                        <td><?= e($h['motivo']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<!-- ══════════ FILTROS ══════════ -->
<div class="fd-filter-bar mb-3">
    <form method="GET" action="index.php">
        <input type="hidden" name="vista" value="entradas">
        <div class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label fw-semibold" for="en-prod">Medicamento</label>
                <select class="form-select" id="en-prod" name="producto">
                    <option value="0">Todos</option>
                    <?php foreach ($medicamentos as $m): ?>
                        <option value="<?= (int) $m['producto_id'] ?>" <?= $f_producto === (int) $m['producto_id'] ? 'selected' : '' ?>><?= e($m['producto_nombre']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label fw-semibold" for="en-desde">Desde</label>
                <input class="form-control" type="date" id="en-desde" name="desde" value="<?= e($f_desde) ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label fw-semibold" for="en-hasta">Hasta</label>
                <input class="form-control" type="date" id="en-hasta" name="hasta" value="<?= e($f_hasta) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label fw-semibold" for="en-q">Buscar</label>
                <input class="form-control" type="text" id="en-q" name="q" value="<?= e($f_texto) ?>" placeholder="Lote, nota o medicamento">
            </div>
            <div class="col-md-2 d-flex gap-2">
                <button type="submit" class="btn fd-btn-primary flex-grow-1">Filtrar</button>
                <?php if ($hay_filtros): ?><a class="btn fd-btn-outline" href="index.php?vista=entradas" title="Quitar filtros">✕</a><?php endif; ?>
            </div>
        </div>
    </form>
</div>

<!-- ══════════ LISTADO ══════════ -->
<div class="fd-table-card">
    <?php if (!$entradas): ?>
        <div class="text-center py-5"><h5 style="font-weight:700;opacity:.6">No hay entradas</h5>
            <p class="text-muted mb-0"><?= $hay_filtros ? 'Ninguna entrada coincide con los filtros.' : 'Aún no se ha registrado mercancía.' ?></p></div>
    <?php else: ?>
    <div class="table-responsive">
        <table class="table fd-table mb-0">
            <thead><tr>
                <th>Fecha</th><th>Medicamento</th><th>Lote</th><th>Vencimiento</th>
                <th class="text-end">Cantidad recibida</th><th>Registró</th><th>Nota</th><th class="text-end">Acción</th>
            </tr></thead>
            <tbody>
            <?php foreach ($entradas as $en): $cv = $vigente($en); ?>
                <tr>
                    <td style="white-space:nowrap"><?= e(date('d/m/Y H:i', strtotime($en['fecha_movimiento']))) ?></td>
                    <td><span class="fw-bold"><?= e($en['producto_nombre']) ?></span>
                        <div style="font-size:.75rem;color:var(--texto-secundario)"><?= e($en['producto_codigo']) ?></div></td>
                    <td><code style="font-weight:700"><?= e($en['lote_codigo']) ?></code>
                        <div style="font-size:.72rem;color:var(--texto-secundario)"><?= e($en['departamento_nombre'] ?? 'Almacén') ?></div></td>
                    <td><?= e($fecha($en['fecha_vencimiento'])) ?></td>
                    <td class="text-end">
                        <span class="fw-bold"><?= $cv ?></span>
                        <?php if ($en['cantidad_corregida'] !== null): ?>
                            <div style="font-size:.72rem;color:#B45309">corregida (registró <?= (int) $en['cantidad'] ?>) · <?= (int) $en['correcciones'] ?> cambio<?= (int) $en['correcciones'] === 1 ? '' : 's' ?></div>
                        <?php elseif ((int) $en['correcciones'] > 0): ?>
                            <div style="font-size:.72rem;color:#B45309"><?= (int) $en['correcciones'] ?> corrección<?= (int) $en['correcciones'] === 1 ? '' : 'es' ?></div>
                        <?php endif; ?>
                    </td>
                    <td><?= e($quien($en)) ?></td>
                    <td style="max-width:220px;font-size:.82rem"><?= e((string) $en['lote_nota']) ?: '<span style="color:var(--texto-secundario)">—</span>' ?></td>
                    <td class="text-end">
                        <?php $dias_entrada = (int) floor((time() - strtotime((string) $en['fecha_movimiento'])) / 86400); ?>
                        <?php if ($dias_entrada <= ENTRADA_CORRECCION_DIAS): ?>
                            <a class="btn btn-sm fd-btn-primary" href="index.php?vista=entradas&corregir=<?= (int) $en['movimiento_id'] ?>#form-correccion">Corregir</a>
                        <?php else: ?>
                            <button class="btn btn-sm fd-btn-outline" disabled
                                    title="Entrada del <?= e(date('d/m/Y', strtotime((string) $en['fecha_movimiento']))) ?> (hace <?= $dias_entrada ?> días): pasó el plazo de <?= (int) ENTRADA_CORRECCION_DIAS ?> días. Usa bajas o entradas nuevas.">
                                Corregir
                            </button>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="fd-table-footer" style="font-size:.82rem;color:var(--texto-secundario)">
        Mostrando <?= count($entradas) ?> entrada<?= count($entradas) === 1 ? '' : 's' ?><?= count($entradas) >= 200 ? ' (máximo 200; usa los filtros)' : '' ?>.
    </div>
    <?php endif; ?>
</div>
