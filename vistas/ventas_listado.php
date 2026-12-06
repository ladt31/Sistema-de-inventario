<?php
/**
 * vistas/ventas_listado.php
 * Listado de ventas registradas.
 *
 * v5: filtros para busqueda y auditoria (rango de fechas, categoria,
 * metodo de pago, usuario y texto), totales del resultado y acceso
 * al ticket imprimible de cada venta.
 *
 * v6: pagos mixtos (monto de cada metodo) y vuelto con el
 * administrador que lo autorizo.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';

exigir_login();

$es_empleado = puede_gestionar_usuarios() || puede_agregar();
$u   = usuario_actual();
$pdo = conexion();

// ── Filtros recibidos por GET ───────────────────────────────
$fecha_ok = fn($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';

$f_desde   = $fecha_ok($_GET['desde'] ?? '');
$f_hasta   = $fecha_ok($_GET['hasta'] ?? '');
$f_cat     = isset($_GET['cat']) && ctype_digit((string) $_GET['cat']) ? (int) $_GET['cat'] : 0;
$f_usuario = isset($_GET['usuario']) && ctype_digit((string) $_GET['usuario']) ? (int) $_GET['usuario'] : 0;
$f_metodo  = isset(metodos_pago(true)[$_GET['metodo'] ?? '']) ? (string) $_GET['metodo'] : '';
$f_texto   = limpiar($_GET['q'] ?? '');

// Si el rango viene invertido se corrige en lugar de devolver vacio
if ($f_desde !== '' && $f_hasta !== '' && $f_desde > $f_hasta) {
    [$f_desde, $f_hasta] = [$f_hasta, $f_desde];
}
// Un cliente solo ve sus propias compras: el filtro de usuario no aplica
if (!$es_empleado) {
    $f_usuario = 0;
}

// ── WHERE compartido por el listado y los totales ───────────
$where  = [];
$params = [];

if (!$es_empleado) {
    $where[] = 'v.usuario_id = :uid';
    $params[':uid'] = $u['id'];
}
if ($f_desde !== '') {
    $where[] = 'v.fecha >= :desde';
    $params[':desde'] = $f_desde . ' 00:00:00';
}
if ($f_hasta !== '') {
    $where[] = 'v.fecha <= :hasta';
    $params[':hasta'] = $f_hasta . ' 23:59:59';
}
if ($f_usuario > 0) {
    $where[] = 'v.usuario_id = :vend';
    $params[':vend'] = $f_usuario;
}
if ($f_metodo !== '') {
    // v6: tambien las ventas mixtas que incluyen ese metodo
    $where[] = '(v.metodo_pago = :metodo OR EXISTS (SELECT 1 FROM venta_pago fp
                  WHERE fp.venta_id = v.venta_id AND fp.metodo = :metodo_p))';
    $params[':metodo'] = $params[':metodo_p'] = $f_metodo;
}
if ($f_cat > 0) {
    // Ventas que incluyen al menos un producto de la categoria
    $where[] = 'EXISTS (SELECT 1 FROM venta_detalle dc
                          JOIN producto pc ON pc.producto_id = dc.producto_id
                         WHERE dc.venta_id = v.venta_id AND pc.categoria_id = :cat)';
    $params[':cat'] = $f_cat;
}
if ($f_texto !== '') {
    $where[] = '(v.codigo_venta LIKE :t1 OR v.cliente_nombre LIKE :t2
                 OR v.cliente_documento LIKE :t3 OR v.referencia_pago LIKE :t4
                 OR EXISTS (SELECT 1 FROM venta_pago tp
                             WHERE tp.venta_id = v.venta_id AND tp.referencia LIKE :t5))';
    $params[':t1'] = $params[':t2'] = $params[':t3'] = $params[':t4'] = $params[':t5'] = '%' . $f_texto . '%';
}
$sql_where = $where ? ' WHERE ' . implode(' AND ', $where) : '';

// ── Listado ─────────────────────────────────────────────────
$stmt = $pdo->prepare(
    'SELECT v.*, u.usuario_nombre, u.usuario_apellido,
            a.usuario_nombre AS autoriza_nombre, a.usuario_apellido AS autoriza_apellido,
            (SELECT COALESCE(SUM(d.cantidad), 0) FROM venta_detalle d WHERE d.venta_id = v.venta_id) AS unidades
       FROM venta v
       LEFT JOIN usuario u ON u.usuario_id = v.usuario_id
       LEFT JOIN usuario a ON a.usuario_id = v.vuelto_autorizado_por'
    . $sql_where .
    ' ORDER BY v.fecha DESC, v.venta_id DESC LIMIT 200'
);
$stmt->execute($params);
$ventas = $stmt->fetchAll();

// v6: formas de pago de las ventas listadas (una consulta para todas)
$pagos_por_venta = pagos_de_ventas(array_column($ventas, 'venta_id'));
$texto_vuelto = fn(array $v): string =>
    monto_moneda($v['vuelto_monto'], metodo_pago_moneda((string) $v['vuelto_metodo']))
    . ' en ' . metodo_pago_etiqueta($v['vuelto_metodo']);

// ── Totales de TODO el resultado filtrado (no solo las 200 filas) ──
$stmt = $pdo->prepare(
    'SELECT COUNT(*) AS ventas,
            COALESCE(SUM(v.total_usd), 0) AS total_usd,
            COALESCE(SUM(v.total_bs), 0)  AS total_bs
       FROM venta v' . $sql_where
);
$stmt->execute($params);
$totales = $stmt->fetch();

// Con filtro de categoria: cuanto se vendio SOLO de esa categoria
$total_categoria = null;
if ($f_cat > 0) {
    $stmt = $pdo->prepare(
        'SELECT COALESCE(SUM(d.subtotal), 0)
           FROM venta v
           JOIN venta_detalle d ON d.venta_id = v.venta_id
           JOIN producto p      ON p.producto_id = d.producto_id AND p.categoria_id = :cat_linea'
        . $sql_where
    );
    $stmt->execute($params + [':cat_linea' => $f_cat]);
    $total_categoria = (float) $stmt->fetchColumn();
}

// ── Catalogos de los filtros ────────────────────────────────
$categorias = listar_categorias();
$vendedores = [];
if ($es_empleado) {
    $vendedores = $pdo->query(
        'SELECT DISTINCT u.usuario_id, u.usuario_nombre, u.usuario_apellido
           FROM venta v
           JOIN usuario u ON u.usuario_id = v.usuario_id
          ORDER BY u.usuario_nombre, u.usuario_apellido'
    )->fetchAll();
}

$hay_filtros = $f_desde !== '' || $f_hasta !== '' || $f_cat > 0 || $f_usuario > 0
            || $f_metodo !== '' || $f_texto !== '';

// Atajos de rango de fechas
$hoy    = date('Y-m-d');
$atajos = [
    'Hoy'             => [$hoy, $hoy],
    'Últimos 7 días'  => [date('Y-m-d', strtotime('-6 days')), $hoy],
    'Este mes'        => [date('Y-m-01'), $hoy],
    'Mes anterior'    => [date('Y-m-01', strtotime('first day of last month')), date('Y-m-t', strtotime('last day of last month'))],
];
// URL que conserva los demas filtros al cambiar el rango
$url_rango = function (string $desde, string $hasta) use ($f_cat, $f_usuario, $f_metodo, $f_texto): string {
    return 'index.php?' . http_build_query(array_filter([
        'vista' => 'ventas_listado', 'desde' => $desde, 'hasta' => $hasta,
        'cat' => $f_cat ?: null, 'usuario' => $f_usuario ?: null,
        'metodo' => $f_metodo ?: null, 'q' => $f_texto ?: null,
    ], fn($v) => $v !== null));
};

// Venta recien procesada: se ofrece imprimir su ticket
$ticket_nuevo = isset($_GET['ticket']) && ctype_digit((string) $_GET['ticket']) ? (int) $_GET['ticket'] : 0;
// v6: si esa venta lleva vuelto, se le recuerda al cajero
$vuelto_nuevo = '';
foreach ($ventas as $v) {
    if ($ticket_nuevo === (int) $v['venta_id'] && (float) $v['vuelto_usd'] > 0 && !empty($v['vuelto_metodo'])) {
        $vuelto_nuevo = $texto_vuelto($v);
    }
}
?>

<div class="d-flex align-items-center justify-content-between flex-wrap gap-3 mb-4">
    <div>
        <h1 class="fd-section-title mb-1">
            <i class="fas fa-file-invoice-dollar me-2"></i> <?= $es_empleado ? 'Historial de Ventas' : 'Mis Compras' ?>
        </h1>
        <p class="fd-section-subtitle mb-0">
            <?= $es_empleado ? 'Registro de todas las ventas procesadas.' : 'Registro de las compras que has realizado en nuestra farmacia.' ?>
        </p>
    </div>
    <?php if ($es_empleado): ?>
    <!-- Reporte PDF del total de ventas: diario, semanal o anual -->
    <form class="fd-filter-bar d-flex align-items-end flex-wrap gap-2 mb-0" style="padding:12px 14px"
          action="php/reporte_ventas_pdf.php" method="GET" target="_blank">
        <div>
            <label class="form-label fw-semibold mb-1" for="rv-periodo" style="font-size:.8rem">
                <i class="fas fa-file-pdf me-1"></i> Reporte de ventas
            </label>
            <select class="form-select form-select-sm" id="rv-periodo" name="periodo">
                <option value="diario">Diario</option>
                <option value="semanal">Semanal</option>
                <option value="mensual">Mensual</option>
                <option value="anual">Anual</option>
            </select>
        </div>
        <div>
            <label class="form-label fw-semibold mb-1" for="rv-fecha" style="font-size:.8rem">Fecha</label>
            <input class="form-control form-control-sm" type="date" id="rv-fecha" name="fecha"
                   value="<?= e($hoy) ?>" required
                   title="Diario: ese día. Semanal: la semana (lunes a domingo) de esa fecha. Mensual: el mes de esa fecha. Anual: el año de esa fecha.">
        </div>
        <button type="submit" class="btn btn-sm fd-btn-primary">
            <i class="fas fa-print me-1"></i> Imprimir PDF
        </button>
        <button type="submit" class="btn btn-sm fd-btn-outline" name="descargar" value="1" formtarget="_self"
                title="Descargar el PDF">
            <i class="fas fa-download"></i>
        </button>
    </form>
    <?php endif; ?>
</div>

<?= render_flash(); ?>

<?php if ($ticket_nuevo > 0): ?>
<!-- v5: acceso directo al ticket de la venta que se acaba de registrar -->
<div class="alert alert-success d-flex align-items-center justify-content-between flex-wrap gap-2" role="alert">
    <div>
        <strong>Venta registrada.</strong> ¿Deseas imprimir el ticket?
        <?php if ($vuelto_nuevo !== ''): ?>
            <div class="mt-1" style="font-size:1.1rem">
                <i class="fas fa-hand-holding-usd me-1"></i>
                Vuelto a entregar: <strong><?= e($vuelto_nuevo) ?></strong>
            </div>
        <?php endif; ?>
    </div>
    <div class="d-flex gap-2 flex-wrap">
        <a class="btn btn-sm btn-success" target="_blank" rel="noopener"
           href="ticket.php?id=<?= $ticket_nuevo ?>&f=80&imprimir=1">Imprimir ticket (80 mm)</a>
        <a class="btn btn-sm btn-outline-success" target="_blank" rel="noopener"
           href="ticket.php?id=<?= $ticket_nuevo ?>&f=58&imprimir=1">58 mm</a>
        <a class="btn btn-sm btn-outline-success" target="_blank" rel="noopener"
           href="ticket.php?id=<?= $ticket_nuevo ?>&f=carta&imprimir=1">Hoja estándar</a>
    </div>
</div>
<?php endif; ?>

<!-- ══════════ FILTROS (v5) ══════════ -->
<div class="fd-filter-bar mb-3">
    <form method="GET" action="index.php">
        <input type="hidden" name="vista" value="ventas_listado">
        <div class="row g-3 align-items-end">
            <div class="col-6 col-md-2">
                <label class="form-label fw-semibold" for="v-desde">Desde</label>
                <input class="form-control" type="date" id="v-desde" name="desde" value="<?= e($f_desde) ?>">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label fw-semibold" for="v-hasta">Hasta</label>
                <input class="form-control" type="date" id="v-hasta" name="hasta" value="<?= e($f_hasta) ?>">
            </div>
            <div class="col-md-<?= $es_empleado ? '2' : '3' ?>">
                <label class="form-label fw-semibold" for="v-cat">Categoría</label>
                <select class="form-select" id="v-cat" name="cat">
                    <option value="0">Todas</option>
                    <?php foreach ($categorias as $cat): ?>
                        <option value="<?= (int) $cat['categoria_id'] ?>" <?= $f_cat === (int) $cat['categoria_id'] ? 'selected' : '' ?>>
                            <?= e($cat['categoria_nombre']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-<?= $es_empleado ? '2' : '3' ?>">
                <label class="form-label fw-semibold" for="v-metodo">Método de pago</label>
                <select class="form-select" id="v-metodo" name="metodo">
                    <option value="">Todos</option>
                    <?php foreach (metodos_pago(true) as $mp_codigo => $mp_etiqueta): ?>
                        <option value="<?= e($mp_codigo) ?>" <?= $f_metodo === $mp_codigo ? 'selected' : '' ?>>
                            <?= e($mp_etiqueta) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if ($es_empleado): ?>
            <div class="col-md-2">
                <label class="form-label fw-semibold" for="v-usuario">Usuario</label>
                <select class="form-select" id="v-usuario" name="usuario">
                    <option value="0">Todos</option>
                    <?php foreach ($vendedores as $ven): ?>
                        <option value="<?= (int) $ven['usuario_id'] ?>" <?= $f_usuario === (int) $ven['usuario_id'] ? 'selected' : '' ?>>
                            <?= e(trim($ven['usuario_nombre'] . ' ' . $ven['usuario_apellido'])) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            <div class="col-md-2">
                <label class="form-label fw-semibold" for="v-q">Buscar</label>
                <input class="form-control" type="text" id="v-q" name="q" value="<?= e($f_texto) ?>"
                       placeholder="Código, cliente, ref...">
            </div>
        </div>

        <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mt-3">
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <span style="font-size:.8rem;color:var(--texto-secundario);font-weight:600">Rango rápido:</span>
                <?php foreach ($atajos as $etiqueta => [$a_desde, $a_hasta]):
                    $activo = $f_desde === $a_desde && $f_hasta === $a_hasta;
                ?>
                    <a class="btn btn-sm <?= $activo ? 'fd-btn-primary' : 'fd-btn-outline' ?>"
                       href="<?= e($url_rango($a_desde, $a_hasta)) ?>"><?= e($etiqueta) ?></a>
                <?php endforeach; ?>
            </div>
            <div class="d-flex gap-2">
                <?php if ($hay_filtros): ?>
                <a class="btn fd-btn-outline" href="index.php?vista=ventas_listado">
                    <i class="fas fa-times me-1"></i> Limpiar
                </a>
                <?php endif; ?>
                <button type="submit" class="btn fd-btn-primary px-4">
                    <i class="fas fa-filter me-2"></i> Filtrar
                </button>
            </div>
        </div>
    </form>
</div>

<!-- ══════════ TOTALES DEL RESULTADO ══════════ -->
<div class="row g-3 mb-3">
    <?php
    $resumen = [
        [$es_empleado ? 'Ventas' : 'Compras', number_format((int) $totales['ventas'], 0, ',', '.'), 'var(--fd-azul)'],
        ['Total USD', '$' . number_format((float) $totales['total_usd'], 2), 'var(--fd-verde-medio)'],
        ['Total Bs.', 'Bs. ' . number_format((float) $totales['total_bs'], 2, ',', '.'), 'var(--fd-azul)'],
    ];
    if ($total_categoria !== null) {
        $resumen[] = ['Solo esta categoría', '$' . number_format($total_categoria, 2), '#EA580C'];
    }
    $col = $total_categoria !== null ? 'col-6 col-lg-3' : 'col-12 col-md-4';
    foreach ($resumen as [$titulo, $valor, $color]): ?>
    <div class="<?= $col ?>">
        <div class="card border-0 shadow-sm h-100" style="border-radius:var(--borde-radio-lg);background:var(--fondo-tarjeta)">
            <div class="card-body py-3">
                <div style="font-size:.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.4px;color:var(--texto-secundario)">
                    <?= e($titulo) ?><?= $hay_filtros ? ' (filtrado)' : '' ?>
                </div>
                <div style="font-family:var(--fuente-titulo);font-size:1.45rem;font-weight:800;color:<?= $color ?>"><?= e($valor) ?></div>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<div class="fd-table-card">
    <?php if (empty($ventas)): ?>
        <div class="text-center py-5">
            <i class="fas fa-receipt d-block mx-auto mb-3" style="font-size:3rem;opacity:.15"></i>
            <h5 style="font-weight:700;opacity:.6">No hay registros</h5>
            <?php if ($hay_filtros): ?>
                <p class="text-muted mb-3">Ninguna venta coincide con los filtros seleccionados.</p>
                <a class="btn fd-btn-outline" href="index.php?vista=ventas_listado">Quitar filtros</a>
            <?php else: ?>
                <p class="text-muted mb-3"><?= $es_empleado ? 'Aún no se ha procesado ninguna venta en el sistema.' : 'Aún no has realizado ninguna compra con nosotros.' ?></p>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table fd-table mb-0">
                <thead>
                    <tr>
                        <th>Código</th>
                        <th>Fecha</th>
                        <th>Vendedor</th>
                        <th>Cliente</th>
                        <th>Método de pago</th>
                        <th class="text-center">Unid.</th>
                        <th class="text-end">Total USD</th>
                        <th class="text-end">Total Bs.</th>
                        <th class="text-center">Estado</th>
                        <th class="text-end">Ticket</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($ventas as $v): ?>
                    <tr <?= $ticket_nuevo === (int) $v['venta_id'] ? 'style="background:rgba(22,163,74,.08)"' : '' ?>>
                        <td>
                            <code style="font-size:.85rem;background:var(--fondo-input);padding:4px 8px;border-radius:6px;font-weight:bold;color:var(--fd-azul)">
                                <?= e($v['codigo_venta'] ?? 'FAC-'.str_pad($v['venta_id'], 5, '0', STR_PAD_LEFT)) ?>
                            </code>
                        </td>
                        <td><?= e(date('d-m-Y H:i', strtotime($v['fecha']))) ?></td>
                        <td><?= e($v['usuario_nombre'] ?? 'Desconocido') ?></td>
                        <td>
                            <?php if (!empty($v['cliente_nombre']) || !empty($v['cliente_documento'])): ?>
                                <?= e($v['cliente_nombre'] ?? '') ?>
                                <?php if (!empty($v['cliente_documento'])): ?>
                                    <div style="font-size:.75rem;color:var(--texto-secundario)"><?= e($v['cliente_documento']) ?></div>
                                <?php endif; ?>
                            <?php else: ?>
                                <span style="color:var(--texto-secundario)">Genérico</span>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php $pagos_v = $pagos_por_venta[(int) $v['venta_id']] ?? []; ?>
                            <?php if (count($pagos_v) > 1 || (float) $v['vuelto_usd'] > 0): ?>
                                <!-- v6: pago mixto o con vuelto, se detalla cada monto -->
                                <?php foreach ($pagos_v as $p): ?>
                                    <div style="white-space:nowrap">
                                        <?= e(metodo_pago_etiqueta($p['metodo'])) ?>:
                                        <strong><?= e(monto_moneda($p['monto'], $p['moneda'])) ?></strong>
                                    </div>
                                    <?php if (!empty($p['referencia'])): ?>
                                        <div style="font-size:.75rem;color:var(--texto-secundario)">Ref: <?= e($p['referencia']) ?></div>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                                <?php if ((float) $v['vuelto_usd'] > 0 && !empty($v['vuelto_metodo'])): ?>
                                    <div style="font-size:.78rem;color:#B45309;font-weight:600">
                                        Vuelto: <?= e($texto_vuelto($v)) ?>
                                    </div>
                                    <div style="font-size:.72rem;color:var(--texto-secundario)">
                                        Autorizó: <?= e(trim(($v['autoriza_nombre'] ?? '') . ' ' . ($v['autoriza_apellido'] ?? '')) ?: '—') ?>
                                    </div>
                                <?php endif; ?>
                            <?php else: ?>
                                <?= e(metodo_pago_etiqueta($v['metodo_pago'] ?? null)) ?>
                                <?php if (!empty($v['referencia_pago'])): ?>
                                    <div style="font-size:.75rem;color:var(--texto-secundario)">Ref: <?= e($v['referencia_pago']) ?></div>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                        <td class="text-center"><?= (int) $v['unidades'] ?></td>
                        <td class="text-end">
                            <span style="font-weight:700;color:var(--fd-verde)">$<?= number_format($v['total_usd'], 2) ?></span>
                        </td>
                        <td class="text-end" style="color:var(--texto-secundario)">
                            Bs. <?= number_format($v['total_bs'], 2, ',', '.') ?>
                            <div style="font-size:.72rem">Tasa <?= number_format((float) $v['tasa_cambio'], 2, ',', '.') ?></div>
                        </td>
                        <td class="text-center">
                            <span class="badge" style="background:var(--fd-verde-medio);color:#fff">
                                <?= e($v['estado']) ?>
                            </span>
                        </td>
                        <td class="text-end">
                            <a class="btn btn-sm fd-btn-outline" target="_blank" rel="noopener"
                               href="ticket.php?id=<?= (int) $v['venta_id'] ?>"
                               title="Ver e imprimir el ticket de esta venta">
                                <i class="fas fa-print me-1"></i> Ticket
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ((int) $totales['ventas'] > count($ventas)): ?>
        <div class="fd-table-footer" style="font-size:.82rem;color:var(--texto-secundario)">
            Mostrando las <?= count($ventas) ?> ventas más recientes de <?= (int) $totales['ventas'] ?>.
            Los totales de arriba incluyen todas; usa los filtros para acotar el listado.
        </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
