<?php
// ============================================================
// php/reporte_departamentos_pdf.php — Farmacia (v7)
// REPORTE POR DEPARTAMENTOS en PDF.
//
// Cada medicamento se asigna a un departamento por LOTE (vista
// Asignaciones). Este reporte muestra, por cada departamento, su
// nombre y los medicamentos que tiene con su cantidad (suma de sus
// lotes activos en ese departamento). Al final van los lotes que no
// tienen departamento. No muestra precios.
//
//   GET php/reporte_departamentos_pdf.php         → todos los departamentos
//   GET php/reporte_departamentos_pdf.php?dep=3   → solo uno
//   &descargar=1                                  → como descarga
// Acceso: administradores y agregadores.
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/pdf_reporte.php';

$usuario = fd_reporte_acceso();
$pdo     = conexion();
$dep_id  = isset($_GET['dep']) && ctype_digit((string) $_GET['dep']) ? (int) $_GET['dep'] : 0;

// ── Departamentos ───────────────────────────────────────────
$sql = 'SELECT departamento_id, departamento_nombre, departamento_codigo, departamento_descripcion
          FROM departamentos WHERE departamento_activo = 1';
$par = [];
if ($dep_id > 0) {
    $sql .= ' AND departamento_id = :d';
    $par[':d'] = $dep_id;
}
$st = $pdo->prepare($sql . ' ORDER BY departamento_nombre');
$st->execute($par);
$departamentos = $st->fetchAll();

if ($dep_id > 0 && !$departamentos) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    exit('El departamento no existe o está inactivo.');
}

// ── Medicamentos por departamento (lotes activos) ───────────
$st = $pdo->query(
    'SELECT l.departamento_id, p.producto_id, p.producto_codigo, p.producto_nombre,
            p.concentracion, p.presentacion,
            COUNT(*)                                       AS lotes,
            COALESCE(SUM(l.cantidad_actual), 0)            AS cantidad,
            MIN(CASE WHEN l.cantidad_actual > 0 THEN l.fecha_vencimiento END) AS prox_venc
       FROM producto_lote l
       JOIN producto p ON p.producto_id = l.producto_id
      WHERE l.lote_activo = 1
      GROUP BY l.departamento_id, p.producto_id
      ORDER BY p.producto_nombre, p.producto_codigo'
);
$por_dep = [];
foreach ($st->fetchAll() as $f) {
    $por_dep[(int) $f['departamento_id']][] = $f;   // NULL → 0 = sin departamento
}

$filas_de = function (array $items): array {
    $hoy   = date('Y-m-d');
    $filas = [];
    $total = 0;
    foreach ($items as $i => $f) {
        $cant   = (int) $f['cantidad'];
        $total += $cant;
        $venc   = $f['prox_venc'];
        $filas[] = [
            'celdas' => [
                $i + 1,
                $f['producto_codigo'],
                $f['producto_nombre'] . ($f['concentracion'] ? ' ' . $f['concentracion'] : ''),
                $f['presentacion'] ?: '—',
                fd_reporte_num((int) $f['lotes']),
                fd_reporte_fecha($venc),
                fd_reporte_num($cant),
            ],
            'colores' => [5 => ($venc && $venc < $hoy) ? '#DC2626' : '#0F172A', 6 => $cant > 0 ? '#0F172A' : '#DC2626'],
        ];
    }
    if ($filas) {
        $filas[] = [
            'celdas'  => ['', '', 'Total del departamento', '', '', '', fd_reporte_num($total)],
            'negrita' => true,
            'relleno' => FD_PDF_AZUL_CLARO,
        ];
    }
    return [$filas, $total];
};

$columnas = [
    ['titulo' => '#',            'ancho' => 20,  'align' => 'C'],
    ['titulo' => 'Código',       'ancho' => 85],
    ['titulo' => 'Medicamento',  'ancho' => 165, 'negrita' => true],
    ['titulo' => 'Presentación', 'ancho' => 95],
    ['titulo' => 'Lotes',        'ancho' => 40,  'align' => 'C'],
    ['titulo' => 'Próx. venc.',  'ancho' => 63,  'align' => 'C'],
    ['titulo' => 'Cantidad',     'ancho' => 55,  'align' => 'R', 'negrita' => true],
];

// ── Resumen ─────────────────────────────────────────────────
$resumen    = [];
$total_unid = 0;
$con_stock  = 0;
foreach ($departamentos as $d) {
    $items = $por_dep[(int) $d['departamento_id']] ?? [];
    $u     = array_sum(array_map(fn($f) => (int) $f['cantidad'], $items));
    $total_unid += $u;
    if ($u > 0) $con_stock++;
    $resumen[] = [$d['departamento_codigo'], $d['departamento_nombre'], fd_reporte_num(count($items)), fd_reporte_num($u)];
}
$sin_dep = $dep_id > 0 ? [] : ($por_dep[0] ?? []);
if ($sin_dep) {
    $u = array_sum(array_map(fn($f) => (int) $f['cantidad'], $sin_dep));
    $total_unid += $u;
    $resumen[] = ['celdas' => ['—', 'En almacén (sin trasladar)', fd_reporte_num(count($sin_dep)), fd_reporte_num($u)],
                  'colores' => [1 => FD_PDF_GRIS]];
}

$pdf = fd_reporte_nuevo(
    'Reporte por departamentos',
    $dep_id > 0 ? 'Departamento: ' . $departamentos[0]['departamento_nombre'] : 'Medicamentos y cantidades por departamento',
    $usuario
);

if ($dep_id === 0) {
    fd_reporte_indicadores($pdf, [
        ['Departamentos', fd_reporte_num(count($departamentos))],
        ['Con stock', fd_reporte_num($con_stock)],
        ['Unidades asignadas', fd_reporte_num($total_unid)],
    ]);
    fd_reporte_seccion($pdf, 'Resumen');
    fd_reporte_tabla($pdf, [
        ['titulo' => 'Código',        'ancho' => 90],
        ['titulo' => 'Departamento',  'ancho' => 250, 'negrita' => true],
        ['titulo' => 'Medicamentos',  'ancho' => 90, 'align' => 'R'],
        ['titulo' => 'Unidades',      'ancho' => 93, 'align' => 'R', 'negrita' => true],
    ], $resumen, 'No hay departamentos activos.');
}

// ── Detalle de cada departamento ────────────────────────────
foreach ($departamentos as $d) {
    $items = $por_dep[(int) $d['departamento_id']] ?? [];
    [$filas, $total] = $filas_de($items);
    fd_reporte_seccion($pdf,
        $d['departamento_nombre'] . '  (' . $d['departamento_codigo'] . ')',
        fd_reporte_num(count($items)) . ' medicamento' . (count($items) === 1 ? '' : 's')
        . ' · ' . fd_reporte_num($total) . ' unidades');
    if (!empty($d['departamento_descripcion'])) {
        fd_reporte_parrafo($pdf, $d['departamento_descripcion'], 8.5, FD_PDF_GRIS);
    }
    fd_reporte_tabla($pdf, $columnas, $filas, 'Este departamento no tiene medicamentos asignados.');
}

if ($sin_dep) {
    [$filas, $total] = $filas_de($sin_dep);
    $filas[count($filas) - 1]['celdas'][2] = 'Total en almacén';
    fd_reporte_seccion($pdf, 'En almacén (sin trasladar)',
        fd_reporte_num(count($sin_dep)) . ' medicamentos · ' . fd_reporte_num($total) . ' unidades');
    fd_reporte_parrafo($pdf, 'Unidades que siguen en el almacén. Se pasan a un departamento con «Trasladar» en Gestión > Asignaciones (lotes).',
        8.5, FD_PDF_GRIS);
    fd_reporte_tabla($pdf, $columnas, $filas);
}

$nombre = $dep_id > 0 ? 'reporte_departamento_' . $departamentos[0]['departamento_codigo'] : 'reporte_departamentos';
fd_reporte_enviar($pdf, $nombre . '_' . date('Ymd_His') . '.pdf');
