<?php
// ============================================================
// ticket.php — Farmacia (v5)
// Ticket de venta imprimible.
//
//   ticket.php?id=12              → ticket térmico de 80 mm
//   ticket.php?id=12&f=58         → ticket térmico de 58 mm
//   ticket.php?id=12&f=carta      → hoja estándar (carta / A4)
//   ...&imprimir=1                → abre el diálogo de impresión solo
//
// Es una página independiente (sin el menú del panel) para que la
// impresora reciba únicamente el ticket.
// Acceso: empleados ven cualquier venta; un cliente solo las suyas.
// ============================================================

require_once __DIR__ . '/../config/helpers.php';

requiereLogin();

$id = isset($_GET['id']) && ctype_digit((string) $_GET['id']) ? (int) $_GET['id'] : 0;

$formatos = [
    '80'    => ['nombre' => 'Térmica 80 mm', 'ancho' => '80mm',  'pagina' => '80mm auto', 'margen' => '0'],
    '58'    => ['nombre' => 'Térmica 58 mm', 'ancho' => '58mm',  'pagina' => '58mm auto', 'margen' => '0'],
    'carta' => ['nombre' => 'Hoja estándar', 'ancho' => '190mm', 'pagina' => 'letter',    'margen' => '12mm'],
];
$f       = isset($formatos[$_GET['f'] ?? '']) ? (string) $_GET['f'] : '80';
$formato = $formatos[$f];
$auto    = !empty($_GET['imprimir']);

$pdo        = conexion();
$u          = usuario_actual();
$es_empleado = puede_gestionar_usuarios() || puede_agregar();

// ── Venta ───────────────────────────────────────────────────
$venta = null;
if ($id > 0) {
    $st = $pdo->prepare(
        'SELECT v.*, u.usuario_nombre, u.usuario_apellido
           FROM venta v
           LEFT JOIN usuario u ON u.usuario_id = v.usuario_id
          WHERE v.venta_id = :id'
    );
    $st->execute([':id' => $id]);
    $venta = $st->fetch() ?: null;
}
// Un cliente no puede ver tickets ajenos (se responde igual que si no existiera)
if ($venta && !$es_empleado && (int) $venta['usuario_id'] !== (int) $u['id']) {
    $venta = null;
}

$detalle = [];
if ($venta) {
    $st = $pdo->prepare(
        'SELECT d.cantidad, d.precio_unitario, d.subtotal, d.modo, d.unidades, d.iva_pct,
                p.producto_nombre, p.concentracion, p.presentacion
           FROM venta_detalle d
           LEFT JOIN producto p ON p.producto_id = d.producto_id
          WHERE d.venta_id = :id
          ORDER BY d.detalle_id'
    );
    $st->execute([':id' => $id]);
    $detalle = $st->fetchAll();
}

// v6: formas de pago de la venta (vacío en ventas sin método registrado)
$pagos = $venta ? (pagos_de_ventas([$id])[$id] ?? []) : [];
$tiene_vuelto = $venta && (float) ($venta['vuelto_usd'] ?? 0) > 0 && !empty($venta['vuelto_metodo']);

$codigo   = $venta ? ($venta['codigo_venta'] ?: 'FAC-' . str_pad((string) $venta['venta_id'], 5, '0', STR_PAD_LEFT)) : '';
$tasa     = $venta ? (float) $venta['tasa_cambio'] : 0.0;
$unidades = array_sum(array_map(fn($d) => (int) $d['cantidad'], $detalle));
// v10: etiqueta de la línea (paquete / unidad suelta) y desglose del IVA.
// El precio de cada línea ya incluye su IVA; aquí se separa base e impuesto.
// Las ventas de antes de v10 no guardaron el IVA: no se desglosan.
$modo_txt = function (array $d): string {
    if (($d['modo'] ?? '') === 'paquete') {
        $n = (int) $d['cantidad'] > 0 ? intdiv((int) $d['unidades'], (int) $d['cantidad']) : 0;
        return ' (paquete' . ($n > 1 ? ' x' . $n : '') . ')';
    }
    return ($d['modo'] ?? '') === 'unidad' ? ' (unidad)' : '';
};
$iva_desglose = [];   // pct => ['base' => ..., 'iva' => ...]
foreach ($detalle as $d) {
    if ($d['iva_pct'] === null) { $iva_desglose = []; break; }
    $pct  = (float) $d['iva_pct'];
    $k    = number_format($pct, 2, '.', '');
    $base = round((float) $d['subtotal'] / (1 + $pct / 100), 2);
    $iva_desglose[$k]['base'] = ($iva_desglose[$k]['base'] ?? 0) + $base;
    $iva_desglose[$k]['iva']  = ($iva_desglose[$k]['iva'] ?? 0) + ((float) $d['subtotal'] - $base);
}
ksort($iva_desglose, SORT_NUMERIC);
$pct_txt = fn(string $k) => rtrim(rtrim($k, '0'), '.') . '%';
$usd      = fn($n) => '$' . number_format((float) $n, 2, '.', ',');
$bs       = fn($n) => 'Bs. ' . number_format((float) $n, 2, ',', '.');
$url      = fn(string $formato_id, bool $imprimir = false) =>
    'ticket.php?id=' . $id . '&f=' . $formato_id . ($imprimir ? '&imprimir=1' : '');
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php $emp = empresa_datos(); // Gestión > Configuración (o config.php) ?>
    <title><?= $venta ? 'Ticket ' . e($codigo) : 'Ticket no encontrado' ?> · <?= e($emp['nombre']) ?></title>
    <style>
        /* El tamaño de página lo decide el formato elegido */
        @page { size: <?= $formato['pagina'] ?>; margin: <?= $formato['margen'] ?>; }

        * { box-sizing: border-box; }
        html, body { margin: 0; padding: 0; }
        body {
            background: #E2E8F0;
            color: #000;
            font-family: 'Courier New', Courier, monospace;
            font-size: <?= $f === '58' ? '11px' : '12.5px' ?>;
            line-height: 1.35;
        }

        /* ── Barra de acciones (solo en pantalla) ── */
        .barra {
            font-family: system-ui, -apple-system, 'Segoe UI', Arial, sans-serif;
            background: #1E3A8A; color: #fff;
            padding: 10px 16px;
            display: flex; flex-wrap: wrap; gap: 8px; align-items: center; justify-content: center;
        }
        .barra a, .barra button {
            font: inherit; font-size: 14px; font-weight: 600;
            padding: 8px 14px; border-radius: 8px; border: 1px solid rgba(255,255,255,.45);
            background: transparent; color: #fff; text-decoration: none; cursor: pointer;
        }
        .barra .principal { background: #F5C400; color: #1E293B; border-color: #F5C400; }
        .barra .activo    { background: rgba(255,255,255,.22); }
        .barra .sep       { flex-basis: 100%; height: 0; }
        .aviso {
            font-family: system-ui, -apple-system, 'Segoe UI', Arial, sans-serif;
            max-width: 420px; margin: 40px auto; padding: 24px; background: #fff;
            border-radius: 12px; text-align: center;
        }

        /* ── Ticket ── */
        .ticket {
            width: <?= $formato['ancho'] ?>;
            max-width: 100%;
            margin: 18px auto;
            padding: <?= $f === 'carta' ? '10mm' : '4mm 3mm 6mm' ?>;
            background: #fff;
            box-shadow: 0 6px 24px rgba(0,0,0,.18);
        }
        .centro  { text-align: center; }
        .derecha { text-align: right; }
        .negrita { font-weight: 700; }
        .empresa { font-size: 1.35em; font-weight: 700; letter-spacing: .5px; }
        .linea   { border: 0; border-top: 1px dashed #000; margin: 6px 0; }
        .fila    { display: flex; justify-content: space-between; gap: 8px; }
        .fila > span:last-child { text-align: right; white-space: nowrap; }
        .item           { margin: 4px 0; }
        .item__nombre   { font-weight: 700; word-break: break-word; }
        .item__detalle  { font-weight: 400; }
        .total  { font-size: 1.25em; font-weight: 700; }
        .pie    { margin-top: 8px; }

        /* Formato hoja estándar: tabla en lugar de líneas apiladas */
        table.items { width: 100%; border-collapse: collapse; margin: 6px 0; }
        table.items th, table.items td { padding: 4px 6px; border-bottom: 1px solid #999; text-align: left; }
        table.items th { border-bottom: 2px solid #000; }
        table.items .num { text-align: right; white-space: nowrap; }

        @media print {
            body { background: #fff; }
            .barra, .aviso-pantalla { display: none !important; }
            .ticket { margin: 0; box-shadow: none; width: <?= $f === 'carta' ? '100%' : $formato['ancho'] ?>; }
        }
    </style>
</head>
<body>

<?php if (!$venta): ?>
    <div class="aviso">
        <h2 style="margin-top:0">Ticket no encontrado</h2>
        <p>La venta no existe o no tienes permiso para verla.</p>
        <p><a href="index.php?vista=ventas_listado">← Volver al historial</a></p>
    </div>
<?php else: ?>

    <!-- Acciones (no se imprimen) -->
    <div class="barra">
        <button type="button" class="principal" onclick="window.print()">🖨 Imprimir</button>
        <?php foreach ($formatos as $fid => $fdef): ?>
            <a href="<?= e($url((string) $fid)) ?>" class="<?= (string) $fid === $f ? 'activo' : '' ?>"><?= e($fdef['nombre']) ?></a>
        <?php endforeach; ?>
        <a href="index.php?vista=ventas_listado">← Historial</a>
        <a href="index.php?vista=productos">Nueva venta</a>
    </div>

    <div class="ticket">
        <!-- Encabezado -->
        <div class="centro">
            <div class="empresa"><?= e(mb_strtoupper($emp['nombre'])) ?></div>
            <?php if ($emp['rif'] !== ''): ?><div>RIF: <?= e($emp['rif']) ?></div><?php endif; ?>
            <?php if ($emp['domicilio'] !== ''): ?><div><?= e($emp['domicilio']) ?></div><?php endif; ?>
            <?php if ($emp['telefono'] !== ''): ?><div>Tel: <?= e($emp['telefono']) ?></div><?php endif; ?>
        </div>

        <hr class="linea">
        <div class="centro negrita">TICKET DE VENTA</div>
        <div class="fila"><span>N.º</span><span class="negrita"><?= e($codigo) ?></span></div>
        <div class="fila"><span>Fecha</span><span><?= e(date('d/m/Y H:i', strtotime($venta['fecha']))) ?></span></div>
        <div class="fila">
            <span>Atendido por</span>
            <span><?= e(trim(($venta['usuario_nombre'] ?? '') . ' ' . ($venta['usuario_apellido'] ?? '')) ?: '—') ?></span>
        </div>
        <!-- v6: sin datos del cliente la factura es genérica -->
        <div class="fila"><span>Cliente</span><span><?= e(($venta['cliente_nombre'] ?? '') ?: 'GENÉRICO') ?></span></div>
        <?php if (!empty($venta['cliente_documento'])): ?>
            <div class="fila"><span>C.I. / RIF</span><span><?= e($venta['cliente_documento']) ?></span></div>
        <?php endif; ?>
        <hr class="linea">

        <!-- Detalle -->
        <?php if ($f === 'carta'): ?>
            <table class="items">
                <thead>
                    <tr>
                        <th>Descripción</th>
                        <th class="num">Cant.</th>
                        <th class="num">P. unit.</th>
                        <th class="num">Subtotal $</th>
                        <th class="num">Subtotal Bs.</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($detalle as $d): ?>
                    <tr>
                        <td>
                            <?= e($d['producto_nombre'] ?? 'Producto eliminado') ?>
                            <?= !empty($d['concentracion']) ? ' ' . e($d['concentracion']) : '' ?><?= e($modo_txt($d)) ?>
                        </td>
                        <td class="num"><?= (int) $d['cantidad'] ?></td>
                        <td class="num"><?= $usd($d['precio_unitario']) ?></td>
                        <td class="num"><?= $usd($d['subtotal']) ?></td>
                        <td class="num"><?= $bs((float) $d['subtotal'] * $tasa) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        <?php else: ?>
            <?php foreach ($detalle as $d): ?>
                <div class="item">
                    <div class="item__nombre">
                        <?= e($d['producto_nombre'] ?? 'Producto eliminado') ?>
                        <?php if (!empty($d['concentracion'])): ?>
                            <span class="item__detalle"><?= e($d['concentracion']) ?></span>
                        <?php endif; ?>
                        <span class="item__detalle"><?= e($modo_txt($d)) ?></span>
                    </div>
                    <div class="fila">
                        <span><?= (int) $d['cantidad'] ?> x <?= $usd($d['precio_unitario']) ?></span>
                        <span><?= $usd($d['subtotal']) ?></span>
                    </div>
                    <div class="derecha"><?= $bs((float) $d['subtotal'] * $tasa) ?></div>
                </div>
            <?php endforeach; ?>
            <hr class="linea">
        <?php endif; ?>

        <!-- Totales -->
        <div class="fila"><span>Artículos</span><span><?= (int) $unidades ?></span></div>
        <?php foreach ($iva_desglose as $k => $v): ?>
            <?php if ((float) $k <= 0): ?>
                <div class="fila"><span>Exento (E)</span><span><?= $usd($v['base']) ?></span></div>
            <?php else: ?>
                <div class="fila"><span>Base imponible <?= e($pct_txt($k)) ?></span><span><?= $usd($v['base']) ?></span></div>
                <div class="fila"><span>IVA <?= e($pct_txt($k)) ?></span><span><?= $usd($v['iva']) ?></span></div>
            <?php endif; ?>
        <?php endforeach; ?>
        <div class="fila"><span>Total USD</span><span class="negrita"><?= $usd($venta['total_usd']) ?></span></div>
        <div class="fila"><span>Tasa del día</span><span><?= $bs($tasa) ?></span></div>
        <hr class="linea">
        <div class="fila total"><span>TOTAL</span><span><?= $bs($venta['total_bs']) ?></span></div>
        <hr class="linea">

        <!-- Pago -->
        <?php if ($pagos): ?>
            <!-- v6: una línea por cada método con que se cobró -->
            <div class="negrita">Forma de pago</div>
            <?php foreach ($pagos as $p): ?>
                <div class="fila">
                    <span><?= e(metodo_pago_etiqueta($p['metodo'])) ?></span>
                    <span><?= e(monto_moneda($p['monto'], $p['moneda'])) ?></span>
                </div>
                <?php if (!empty($p['referencia'])): ?>
                    <div class="fila"><span>&nbsp;&nbsp;Ref.</span><span><?= e($p['referencia']) ?></span></div>
                <?php endif; ?>
            <?php endforeach; ?>
            <?php if ($tiene_vuelto): ?>
                <hr class="linea">
                <div class="fila negrita">
                    <span>VUELTO</span>
                    <span><?= e(monto_moneda($venta['vuelto_monto'], metodo_pago_moneda($venta['vuelto_metodo']))) ?></span>
                </div>
                <div class="fila">
                    <span>Entregado en</span>
                    <span><?= e(metodo_pago_etiqueta($venta['vuelto_metodo'])) ?></span>
                </div>
                <?php if (!empty($venta['vuelto_referencia'])): ?>
                    <div class="fila"><span>&nbsp;&nbsp;Ref.</span><span><?= e($venta['vuelto_referencia']) ?></span></div>
                <?php endif; ?>
                <hr class="linea">
            <?php endif; ?>
        <?php else: ?>
            <div class="fila"><span>Forma de pago</span><span><?= e(metodo_pago_etiqueta($venta['metodo_pago'] ?? null)) ?></span></div>
            <?php if (!empty($venta['referencia_pago'])): ?>
                <div class="fila"><span>Referencia</span><span><?= e($venta['referencia_pago']) ?></span></div>
            <?php endif; ?>
        <?php endif; ?>
        <div class="fila"><span>Estado</span><span><?= e($venta['estado']) ?></span></div>

        <!-- Pie -->
        <div class="centro pie">
            <?php if (TICKET_PIE !== ''): ?><div class="negrita"><?= e(TICKET_PIE) ?></div><?php endif; ?>
            <div>Conserve este ticket para cambios o reclamos.</div>
        </div>
    </div>

    <?php if ($auto): ?>
    <script>
        // Abrir el diálogo de impresión en cuanto el ticket esté dibujado
        window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 250); });
    </script>
    <?php endif; ?>
<?php endif; ?>

</body>
</html>
