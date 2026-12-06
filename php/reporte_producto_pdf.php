<?php
// ============================================================
// php/reporte_producto_pdf.php — Farmacia (v7)
// FICHA DE STOCK de un medicamento en PDF.
//
// Muestra los datos del medicamento (sin precios), su stock total,
// el detalle de sus lotes (departamento, ubicación, vencimiento y
// cantidad) y sus últimos movimientos de inventario.
//
//   GET php/reporte_producto_pdf.php?id=3   (&descargar=1)
// Acceso: administradores y agregadores.
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/pdf_reporte.php';

$usuario = fd_reporte_acceso();
$pdo     = conexion();
$id      = isset($_GET['id']) && ctype_digit((string) $_GET['id']) ? (int) $_GET['id'] : 0;

$st = $pdo->prepare(
    'SELECT p.*, c.categoria_nombre
       FROM producto p LEFT JOIN categoria c ON c.categoria_id = p.categoria_id
      WHERE p.producto_id = :id'
);
$st->execute([':id' => $id]);
$p = $st->fetch();
if (!$p) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('El medicamento no existe.');
}

$lotes  = inv_lotes_de_producto($pdo, $id);
$activos = array_filter($lotes, fn($l) => (int) $l['lote_activo'] === 1);
$stock  = $lotes ? array_sum(array_map(fn($l) => (int) $l['cantidad_actual'], $activos)) : (int) $p['producto_stock'];
$minimo = (int) ($p['producto_stock_minimo'] ?? STOCK_MINIMO);
[$estado, $color] = $stock <= 0 ? ['Agotado', '#DC2626']
    : ($stock <= $minimo ? ['Stock bajo', '#EA580C'] : ['Disponible', '#16A34A']);

$st = $pdo->prepare(
    'SELECT m.fecha_movimiento, m.tipo_movimiento, m.cantidad, m.stock_anterior, m.stock_nuevo, m.motivo,
            l.lote_codigo
       FROM movimiento_inventario m
       LEFT JOIN producto_lote l ON l.lote_id = m.lote_id
      WHERE m.producto_id = :id
      ORDER BY m.fecha_movimiento DESC, m.movimiento_id DESC
      LIMIT 15'
);
$st->execute([':id' => $id]);
$movimientos = $st->fetchAll();

$pdf = fd_reporte_nuevo('Ficha de stock', $p['producto_nombre'], $usuario);

// ── Datos del medicamento ───────────────────────────────────
fd_reporte_seccion($pdf, $p['producto_nombre'] . ($p['concentracion'] ? ' ' . $p['concentracion'] : ''),
    'Código ' . $p['producto_codigo']);

$datos = [
    ['Presentación',       $p['presentacion']],
    ['Categoría',          $p['categoria_nombre']],
    ['Principio activo',   $p['principio_activo']],
    ['Laboratorio',        $p['laboratorio']],
    ['Vía',                $p['via_administracion']],
    ['Registro sanitario', $p['registro_sanitario']],
    ['Ubicación (ficha)',  $p['ubicacion']],
    ['Condiciones',        trim(((int) $p['requiere_receta'] ? 'Requiere receta. ' : '')
                              . ((int) $p['requiere_refrigeracion'] ? 'Refrigerado.' : '')) ?: 'Ninguna'],
];
$colW = $pdf->anchoUtil() / 2;
foreach (array_chunk($datos, 2) as $par) {
    $pdf->asegurarEspacio(18);
    foreach ($par as $k => [$etq, $val]) {
        $x = $pdf->margen + $k * $colW;
        $pdf->fuente(true, 8.5);
        $pdf->celda($x, $pdf->y, 110, 16, $etq, 'L', FD_PDF_GRIS);
        $pdf->fuente(false, 9);
        $pdf->celda($x + 110, $pdf->y, $colW - 110, 16, (string) ($val ?: '—'));
    }
    $pdf->linea($pdf->margen, $pdf->y + 16, $pdf->margen + $pdf->anchoUtil(), $pdf->y + 16, '#E2E8F0', 0.4);
    $pdf->y += 17;
}
$pdf->y += 10;

// En almacén: lotes sin departamento (baja con los traslados).
// Stock total: solo cambia con ventas, bajas, ajustes y entradas.
$almacen = $lotes
    ? array_sum(array_map(fn($l) => empty($l['departamento_id']) ? (int) $l['cantidad_actual'] : 0, $activos))
    : $stock;
fd_reporte_indicadores($pdf, [
    ['Stock total',      fd_reporte_num($stock), $color],
    ['En almacén',       fd_reporte_num($almacen)],
    ['En departamentos', fd_reporte_num($stock - $almacen)],
]);
fd_reporte_indicadores($pdf, [
    ['Stock mínimo',  fd_reporte_num($minimo)],
    ['Lotes activos', fd_reporte_num(count($activos))],
    ['Estado',        $estado, $color],
]);

// ── Lotes ───────────────────────────────────────────────────
$filas = [];
foreach ($lotes as $l) {
    $e = inv_estado_lote($l);
    $filas[] = [
        'celdas' => [
            $l['lote_codigo'],
            $l['departamento_nombre'] ?: 'Almacén',
            $l['ubicacion'] ?: '—',
            fd_reporte_fecha($l['fecha_vencimiento']),
            $e['etiqueta'],
            fd_reporte_num((int) $l['cantidad_actual']),
        ],
        'colores' => [1 => $l['departamento_nombre'] ? '#0F172A' : FD_PDF_GRIS, 4 => $e['color']],
    ];
}
if ($filas) {
    $filas[] = ['celdas' => ['', '', '', '', 'Total activo', fd_reporte_num($stock)],
                'negrita' => true, 'relleno' => FD_PDF_AZUL_CLARO];
}
fd_reporte_seccion($pdf, 'Lotes del medicamento', fd_reporte_num(count($lotes)) . ' lote' . (count($lotes) === 1 ? '' : 's'));
fd_reporte_tabla($pdf, [
    ['titulo' => 'Lote',         'ancho' => 80, 'negrita' => true],
    ['titulo' => 'Lugar',        'ancho' => 120],
    ['titulo' => 'Ubicación',    'ancho' => 110],
    ['titulo' => 'Vencimiento',  'ancho' => 70, 'align' => 'C'],
    ['titulo' => 'Estado',       'ancho' => 70],
    ['titulo' => 'Cantidad',     'ancho' => 73, 'align' => 'R', 'negrita' => true],
], $filas, 'Este medicamento no tiene lotes registrados.');

// ── Movimientos ─────────────────────────────────────────────
$filas = [];
foreach ($movimientos as $m) {
    $filas[] = [
        date('d/m/Y H:i', strtotime($m['fecha_movimiento'])),
        $m['tipo_movimiento'],
        fd_reporte_num((int) $m['cantidad']),
        fd_reporte_num((int) $m['stock_anterior']) . ' a ' . fd_reporte_num((int) $m['stock_nuevo']),
        $m['lote_codigo'] ?: '—',
        $m['motivo'] ?: '—',
    ];
}
fd_reporte_seccion($pdf, 'Últimos movimientos', 'hasta 15');
fd_reporte_tabla($pdf, [
    ['titulo' => 'Fecha',    'ancho' => 80],
    ['titulo' => 'Tipo',     'ancho' => 70, 'negrita' => true],
    ['titulo' => 'Cantidad', 'ancho' => 50, 'align' => 'R'],
    ['titulo' => 'Stock',    'ancho' => 75, 'align' => 'C'],
    ['titulo' => 'Lote',     'ancho' => 65],
    ['titulo' => 'Motivo',   'ancho' => 183],
], $filas, 'Sin movimientos registrados.');

fd_reporte_enviar($pdf, 'ficha_stock_' . $p['producto_codigo'] . '_' . date('Ymd') . '.pdf');
