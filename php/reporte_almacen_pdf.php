<?php
// ============================================================
// php/reporte_almacen_pdf.php — Farmacia (v7)
// REPORTE DEL ALMACÉN en PDF: todos los medicamentos con su stock.
//
// El stock de cada medicamento es la suma de sus lotes activos
// (igual que inv_stock_total() en config/inventario.php). Si un
// medicamento todavía no tiene lotes, se usa el stock de su ficha.
// No muestra precios.
//
//   GET php/reporte_almacen_pdf.php              → todos
//   GET php/reporte_almacen_pdf.php?filtro=bajo  → solo stock bajo o agotado
//   &descargar=1                                 → como descarga
// Acceso: administradores y agregadores.
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/pdf_reporte.php';

$usuario = fd_reporte_acceso();
$solo_bajo = ($_GET['filtro'] ?? '') === 'bajo';

$filas = conexion()->query(
    'SELECT p.producto_id, p.producto_codigo, p.producto_nombre, p.presentacion, p.concentracion,
            p.producto_stock, COALESCE(p.producto_stock_minimo, ' . (int) STOCK_MINIMO . ') AS minimo,
            c.categoria_nombre,
            COUNT(l.lote_id)                                                        AS lotes_total,
            COALESCE(SUM(CASE WHEN l.lote_activo = 1 THEN l.cantidad_actual END), 0) AS stock_lotes,
            COALESCE(SUM(CASE WHEN l.lote_activo = 1 AND l.departamento_id IS NULL
                              THEN l.cantidad_actual END), 0)                       AS stock_almacen,
            COUNT(CASE WHEN l.lote_activo = 1 AND l.cantidad_actual > 0 THEN 1 END)  AS lotes_con_stock,
            MIN(CASE WHEN l.lote_activo = 1 AND l.cantidad_actual > 0 THEN l.fecha_vencimiento END) AS prox_venc
       FROM producto p
       LEFT JOIN categoria c     ON c.categoria_id = p.categoria_id
       LEFT JOIN producto_lote l ON l.producto_id  = p.producto_id
      GROUP BY p.producto_id
      ORDER BY p.producto_nombre, p.producto_codigo'
)->fetchAll();

$tabla      = [];
$unidades   = 0;
$en_almacen = 0;
$bajos      = 0;
$agotados   = 0;
$hoy        = date('Y-m-d');
foreach ($filas as $f) {
    $stock  = (int) $f['lotes_total'] > 0 ? (int) $f['stock_lotes'] : (int) $f['producto_stock'];
    // Sin lotes todavía: todo su stock está en el almacén
    $almacen = (int) $f['lotes_total'] > 0 ? (int) $f['stock_almacen'] : $stock;
    $en_almacen += $almacen;
    $minimo = (int) $f['minimo'];
    if ($stock <= 0) {
        $estado = ['Agotado', '#DC2626'];
        $agotados++;
    } elseif ($stock <= $minimo) {
        $estado = ['Stock bajo', '#EA580C'];
        $bajos++;
    } else {
        $estado = ['Disponible', '#16A34A'];
    }
    $unidades += $stock;
    if ($solo_bajo && $estado[0] === 'Disponible') continue;

    $venc = $f['prox_venc'];
    $tabla[] = [
        'celdas' => [
            count($tabla) + 1,
            $f['producto_codigo'],
            $f['producto_nombre'] . ($f['concentracion'] ? ' ' . $f['concentracion'] : ''),
            $f['presentacion'] ?: '—',
            $f['categoria_nombre'] ?: '—',
            fd_reporte_num((int) $f['lotes_con_stock']),
            fd_reporte_fecha($venc),
            fd_reporte_num($minimo),
            fd_reporte_num($almacen),
            fd_reporte_num($stock),
            $estado[0],
        ],
        'colores' => [6 => ($venc && $venc < $hoy) ? '#DC2626' : '#0F172A', 10 => $estado[1]],
    ];
}

$pdf = fd_reporte_nuevo(
    'Reporte del almacén',
    $solo_bajo ? 'Solo medicamentos con stock bajo o agotados' : 'Todos los medicamentos y su stock',
    $usuario,
    true
);

fd_reporte_indicadores($pdf, [
    ['Medicamentos', fd_reporte_num(count($filas))],
    ['En almacén', fd_reporte_num($en_almacen)],
    ['Stock total', fd_reporte_num($unidades), '#16A34A'],
    ['Con stock bajo', fd_reporte_num($bajos), $bajos ? '#EA580C' : FD_PDF_AZUL],
    ['Agotados', fd_reporte_num($agotados), $agotados ? '#DC2626' : FD_PDF_AZUL],
]);

fd_reporte_seccion($pdf, $solo_bajo ? 'Medicamentos por reponer' : 'Inventario del almacén',
    fd_reporte_num(count($tabla)) . ' medicamento' . (count($tabla) === 1 ? '' : 's'));

fd_reporte_tabla($pdf, [
    ['titulo' => '#',            'ancho' => 22,  'align' => 'C'],
    ['titulo' => 'Código',       'ancho' => 90],
    ['titulo' => 'Medicamento',  'ancho' => 150, 'negrita' => true],
    ['titulo' => 'Presentación', 'ancho' => 100],
    ['titulo' => 'Categoría',    'ancho' => 85],
    ['titulo' => 'Lotes',        'ancho' => 40,  'align' => 'C'],
    ['titulo' => 'Próx. venc.',  'ancho' => 65,  'align' => 'C'],
    ['titulo' => 'Mínimo',       'ancho' => 48,  'align' => 'R'],
    ['titulo' => 'En almacén',   'ancho' => 60,  'align' => 'R'],
    ['titulo' => 'Stock total',  'ancho' => 60,  'align' => 'R', 'negrita' => true],
    ['titulo' => 'Estado',       'ancho' => 62],
], $tabla, $solo_bajo ? 'Ningún medicamento tiene stock bajo.' : 'No hay medicamentos registrados.');

fd_reporte_parrafo($pdf,
    '"En almacén" = unidades de los lotes que aún no se trasladaron a un departamento (baja con cada traslado). '
    . '"Stock total" = suma de todos los lotes activos, en almacén y en departamentos: solo cambia con ventas, '
    . 'bajas (vencido o dañado), ajustes y entradas de mercancía. "Stock bajo" = stock total igual o menor al '
    . 'stock mínimo de su ficha. "Próx. venc." = vencimiento más cercano entre los lotes con unidades.',
    8, FD_PDF_GRIS);

fd_reporte_enviar($pdf, 'reporte_almacen_' . date('Ymd_His') . '.pdf');
