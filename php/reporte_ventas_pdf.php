<?php
// ============================================================
// php/reporte_ventas_pdf.php — Farmacia
// REPORTE FISCAL DE VENTAS en PDF, pensado para que lo lean el
// SENIAT, un contador o cualquier ente de control venezolano.
//
//   GET php/reporte_ventas_pdf.php?periodo=mensual&fecha=2026-10-28
//       periodo = diario  → solo ese día
//               = semanal → semana de lunes a domingo que contiene la fecha
//               = mensual → mes completo de la fecha (período de imposición del IVA)
//               = anual   → año completo, resumido por mes
//       fecha   = AAAA-MM-DD (por defecto, hoy)
//   &descargar=1 → como descarga
//
// Contenido:
//   - Datos del contribuyente (config/config.php: EMPRESA_*).
//   - Resumen fiscal: ventas exentas, base imponible y débito fiscal (IVA).
//   - Ventas por día (semanal, mensual) o por mes (anual).
//   - Libro de ventas: una línea por operación (diario, semanal, mensual).
//   - Cobros por forma de pago y cobros en divisas (información IGTF).
//   - Notas, base legal y firmas.
// Montos en bolívares (moneda de curso legal), con la tasa de cada
// venta; el USD es solo referencial. Las ventas ANULADAS no suman.
//
// Hoja carta en vertical. Los datos fiscales (RIF, domicilio, tipo de
// contribuyente, categorías con IVA) salen de Gestión > Configuración
// (empresa_datos()); si no se han guardado, de config/config.php.
// IVA (v10): cada línea de venta guarda su % de IVA y el precio ya lo
// incluye. Las ventas de antes no lo guardaron: para ellas se usa el
// IVA configurado hoy para su categoría (v12).
// Acceso: administradores y agregadores.
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/pdf_reporte.php';

exigir_login();
if (!puede_gestionar_usuarios() && !puede_agregar()) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('No tienes permiso para generar reportes de ventas.');
}
$u       = usuario_actual();
$usuario = trim(($u['nombre'] ?? '') ?: (sesion('usuario_nombre', 'Usuario')));

// ── Período ─────────────────────────────────────────────────
$periodo = in_array($_GET['periodo'] ?? '', ['diario', 'semanal', 'mensual', 'anual'], true) ? $_GET['periodo'] : 'diario';
$fecha   = (string) ($_GET['fecha'] ?? '');
$dt      = preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) ? DateTime::createFromFormat('!Y-m-d', $fecha) : false;
if (!$dt || $dt->format('Y-m-d') !== $fecha) {
    $dt = new DateTime('today');
}

$dias_semana = [1 => 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];
$meses       = [1 => 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio',
                'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];

switch ($periodo) {
    case 'semanal':
        $ini = (clone $dt)->modify('-' . ((int) $dt->format('N') - 1) . ' days');
        $fin = (clone $ini)->modify('+6 days');
        $subtitulo = 'Semana del ' . $ini->format('d/m/Y') . ' al ' . $fin->format('d/m/Y');
        break;
    case 'mensual':
        $ini = new DateTime($dt->format('Y-m-01'));
        $fin = new DateTime($dt->format('Y-m-t'));
        $subtitulo = $meses[(int) $dt->format('n')] . ' ' . $dt->format('Y');
        break;
    case 'anual':
        $ini = new DateTime($dt->format('Y') . '-01-01');
        $fin = new DateTime($dt->format('Y') . '-12-31');
        $subtitulo = 'Año ' . $dt->format('Y');
        break;
    default:
        $ini = clone $dt;
        $fin = clone $dt;
        $subtitulo = $dias_semana[(int) $dt->format('N')] . ' ' . $dt->format('d/m/Y');
}
$titulo = 'Reporte de ventas ' . $periodo;
$desde  = $ini->format('Y-m-d') . ' 00:00:00';
$hasta  = $fin->format('Y-m-d') . ' 23:59:59';

// Datos fiscales: Gestión > Configuración (o, si no hay, config.php)
$emp       = empresa_datos();
$alicuota  = (float) IVA_ALICUOTA_GENERAL;
$especial  = $emp['especial'];

$pdo = conexion();
$w = fn(string $s = '', string $estado = "v.estado <> 'ANULADA'") =>
    "v.fecha BETWEEN :ini$s AND :fin$s AND $estado";
$rango = fn(string $s = '') => [":ini$s" => $desde, ":fin$s" => $hasta];

// ── Ventas del período ──────────────────────────────────────
$st = $pdo->prepare(
    'SELECT v.venta_id, v.codigo_venta, v.fecha, v.total_usd, v.total_bs, v.tasa_cambio,
            v.cliente_nombre, v.cliente_documento
       FROM venta v
      WHERE ' . $w() . '
      ORDER BY v.fecha, v.venta_id'
);
$st->execute($rango());
$ventas = $st->fetchAll();

// v10: IVA de cada línea. Desde v10 cada línea guarda su % (iva_pct)
// y su precio ya trae el IVA. Las ventas anteriores no lo guardaron:
// para ellas se usa el IVA actual de su categoría (v12). Cada línea se
// lleva a Bs. con la tasa de su venta, repartiendo el total_bs de la
// venta en proporción.
$lineas = [];   // venta_id => [[pct, subtotal_usd], ...]
if ($ventas) {
    $st = $pdo->prepare(
        'SELECT d.venta_id, d.subtotal, d.iva_pct, p.categoria_id
           FROM venta_detalle d
           JOIN venta v         ON v.venta_id = d.venta_id
           LEFT JOIN producto p ON p.producto_id = d.producto_id
          WHERE ' . $w()
    );
    $st->execute($rango());
    foreach ($st->fetchAll() as $l) {
        $pct = $l['iva_pct'] !== null
             ? (float) $l['iva_pct']
             : categoria_iva_pct((int) $l['categoria_id']);
        $lineas[(int) $l['venta_id']][] = [$pct, (float) $l['subtotal']];
    }
}

// Montos fiscales de cada venta, en Bs.
$tot = ['ops' => 0, 'bs' => 0.0, 'usd' => 0.0, 'exento' => 0.0, 'base' => 0.0, 'iva' => 0.0,
        'ops_exentas' => 0, 'ops_gravadas' => 0];
$por_alic = [];   // "16.00" => ['ops' => n, 'base' => Bs, 'iva' => Bs]
foreach ($ventas as &$v) {
    $total = (float) $v['total_bs'];
    $ls    = $lineas[(int) $v['venta_id']] ?? [];
    $sub   = array_sum(array_column($ls, 1));
    $v['exento'] = 0.0; $v['base'] = 0.0; $v['iva'] = 0.0; $v['alics'] = [];
    if ($sub <= 0) {
        $v['exento'] = $total;   // venta sin detalle: se informa como exenta
    }
    foreach ($ls as [$pct, $subtotal]) {
        if ($sub <= 0) break;
        $monto = $total * $subtotal / $sub;
        if ($pct <= 0) {
            $v['exento'] += $monto;
            continue;
        }
        $base = $monto / (1 + $pct / 100);
        $k    = number_format($pct, 2, '.', '');
        $v['base'] += $base;
        $v['iva']  += $monto - $base;
        $v['alics'][$k] = true;
        $por_alic[$k]['base'] = ($por_alic[$k]['base'] ?? 0) + $base;
        $por_alic[$k]['iva']  = ($por_alic[$k]['iva'] ?? 0) + ($monto - $base);
    }
    foreach (array_keys($v['alics']) as $k) {
        $por_alic[$k]['ops'] = ($por_alic[$k]['ops'] ?? 0) + 1;
    }
    $v['exento'] = round($v['exento'], 2);
    $v['base']   = round($v['base'], 2);
    $v['iva']    = round($total - $v['exento'] - $v['base'], 2);

    $tot['ops']++;
    $tot['bs']     += $total;
    $tot['usd']    += (float) $v['total_usd'];
    $tot['exento'] += $v['exento'];
    $tot['base']   += $v['base'];
    $tot['iva']    += $v['iva'];
    if ($v['exento'] > 0) $tot['ops_exentas']++;
    if ($v['base'] > 0)   $tot['ops_gravadas']++;
}
unset($v);
ksort($por_alic, SORT_NUMERIC);

// Documentos anulados (se informan, no suman)
$st = $pdo->prepare('SELECT COUNT(*) AS n, COALESCE(SUM(v.total_bs), 0) AS bs FROM venta v WHERE '
    . $w('', "v.estado = 'ANULADA'"));
$st->execute($rango());
$anuladas = $st->fetch();

// ── Ventas por día (semanal, mensual) o por mes (anual) ─────
$grupos = [];
$nuevo_grupo = fn(string $etiqueta) => ['etiqueta' => $etiqueta, 'ops' => 0, 'exento' => 0.0,
                                        'base' => 0.0, 'iva' => 0.0, 'bs' => 0.0, 'usd' => 0.0];
$etiqueta_dia = fn(string $ymd) => $dias_semana[(int) date('N', strtotime($ymd))] . ' ' . date('d/m/Y', strtotime($ymd));
if ($periodo === 'semanal') {
    for ($d = clone $ini, $i = 0; $i < 7; $d->modify('+1 day'), $i++) {
        $grupos[$d->format('Y-m-d')] = $nuevo_grupo($etiqueta_dia($d->format('Y-m-d')));
    }
} elseif ($periodo === 'anual') {
    foreach ($meses as $n => $nombre) {
        $grupos[$n] = $nuevo_grupo($nombre);
    }
}
if ($periodo !== 'diario') {
    foreach ($ventas as $v) {
        $k = $periodo === 'anual' ? (int) substr($v['fecha'], 5, 2) : substr($v['fecha'], 0, 10);
        // Mensual: solo los días con ventas
        $grupos[$k] ??= $nuevo_grupo($etiqueta_dia($k));
        $grupos[$k]['ops']++;
        $grupos[$k]['exento'] += $v['exento'];
        $grupos[$k]['base']   += $v['base'];
        $grupos[$k]['iva']    += $v['iva'];
        $grupos[$k]['bs']     += (float) $v['total_bs'];
        $grupos[$k]['usd']    += (float) $v['total_usd'];
    }
}

// ── Cobros por forma de pago, en Bs. y neto de vuelto ───────
// Ventas con pagos registrados (v6) desde venta_pago; las anteriores,
// con su método único. El vuelto se resta del método con que se entregó.
// Códigos de las formas de pago en dólares (seguros: solo A-Z, 0-9 y _)
$codigos_usd = implode(', ', array_map(fn($c) => "'" . preg_replace('/[^A-Z0-9_]/', '', $c) . "'",
    array_keys(array_filter(metodos_pago_tabla(), fn($m) => $m['moneda'] === 'USD')))) ?: "''";
$metodos = [];
if ($ventas) {
    $st = $pdo->prepare(
        "SELECT metodo,
                COUNT(DISTINCT CASE WHEN bs > 0 THEN venta_id END) AS ops,
                SUM(bs) AS bs, SUM(usd) AS usd
           FROM (
                SELECT p.metodo COLLATE utf8mb4_unicode_ci AS metodo, p.venta_id,
                       CASE WHEN p.moneda = 'BS' THEN p.monto ELSE p.monto_usd * v.tasa_cambio END AS bs,
                       p.monto_usd AS usd
                  FROM venta_pago p JOIN venta v ON v.venta_id = p.venta_id
                 WHERE " . $w('1') . "
                UNION ALL
                SELECT v.metodo_pago COLLATE utf8mb4_unicode_ci, v.venta_id, v.total_bs, v.total_usd
                  FROM venta v
                 WHERE " . $w('2') . "
                   AND NOT EXISTS (SELECT 1 FROM venta_pago p2 WHERE p2.venta_id = v.venta_id)
                UNION ALL
                SELECT v.vuelto_metodo COLLATE utf8mb4_unicode_ci, v.venta_id,
                       -(CASE WHEN v.vuelto_metodo IN (" . $codigos_usd . ") OR v.vuelto_monto IS NULL
                              THEN v.vuelto_usd * v.tasa_cambio ELSE v.vuelto_monto END),
                       -v.vuelto_usd
                  FROM venta v
                 WHERE " . $w('3') . " AND v.vuelto_usd > 0 AND v.vuelto_metodo IS NOT NULL
           ) t
          GROUP BY metodo
          ORDER BY bs DESC"
    );
    $st->execute($rango('1') + $rango('2') + $rango('3'));
    $metodos = $st->fetchAll();
}
// Divisas = formas de pago en dólares (tabla metodo_pago, incluidas las agregadas)
$es_divisa = fn(string $m) => isset(metodos_pago_tabla()[$m]) && metodo_pago_moneda($m) === 'USD';
$divisas   = ['bs' => 0.0, 'usd' => 0.0];
foreach ($metodos as $m) {
    if ($es_divisa((string) $m['metodo'])) {
        $divisas['bs']  += (float) $m['bs'];
        $divisas['usd'] += (float) $m['usd'];
    }
}

// ── Productos más vendidos (información complementaria) ─────
$top = [];
if ($ventas) {
    $st = $pdo->prepare(
        'SELECT p.producto_codigo, p.producto_nombre, p.concentracion,
                SUM(COALESCE(d.unidades, d.cantidad)) AS cantidad, SUM(d.subtotal * v.tasa_cambio) AS bs
           FROM venta_detalle d
           JOIN venta v         ON v.venta_id = d.venta_id
           LEFT JOIN producto p ON p.producto_id = d.producto_id
          WHERE ' . $w() . '
          GROUP BY d.producto_id
          ORDER BY cantidad DESC, bs DESC
          LIMIT 10'
    );
    $st->execute($rango());
    $top = $st->fetchAll();
}

// ============================================================
//  PDF
// ============================================================
$bs   = fn($n) => number_format((float) $n, 2, ',', '.');
$usd  = fn($n) => moneda($n);
$fmt_alic = fn($p) => rtrim(rtrim(number_format((float) $p, 2, ',', '.'), '0'), ',') . ' %';
$alic = $fmt_alic($alicuota);
$fila_total = fn(array $celdas) => ['celdas' => $celdas, 'negrita' => true, 'relleno' => FD_PDF_AZUL_CLARO];
$seccion = 0;
$sec = function (string $t, string $detalle = '') use (&$seccion, &$pdf) {
    fd_reporte_seccion($pdf, ++$seccion . '. ' . $t, $detalle);
};

// Hoja carta (8,5 x 11 pulgadas) en vertical
$pdf = fd_reporte_nuevo($titulo, $subtitulo, $usuario, false,
    'Reporte fiscal de ventas · Libro de ventas', 'Montos en Bs.; el USD es solo referencial', 'carta');

// ── Datos del contribuyente ─────────────────────────────────
// Cada fila tiene uno (ancho completo) o dos pares etiqueta: valor
$falta = 'Falta: Gestión > Configuración';
$datos = [
    [['Razón social', $emp['nombre']]],
    [['RIF', $emp['rif'] !== '' ? $emp['rif'] : $falta],
     ['Contribuyente', $especial ? 'Sujeto pasivo especial' : 'Ordinario']],
    [['Domicilio fiscal', $emp['domicilio'] !== '' ? $emp['domicilio'] : $falta]],
    [['Período', 'Del ' . $ini->format('d/m/Y') . ' al ' . $fin->format('d/m/Y')],
     ['Moneda', 'Bolívares (Bs.), tasa BCV']],
];
$alto_dato = 15;
$etq_w     = 82;
$caja_h    = count($datos) * $alto_dato + 10;
$x0        = $pdf->margen;
$pdf->rect($x0, $pdf->y, $pdf->anchoUtil(), $caja_h, '#FFFFFF', FD_PDF_BORDE);
$pdf->rect($x0, $pdf->y, 4, $caja_h, FD_PDF_AZUL);
foreach ($datos as $i => $pares) {
    $col_w = ($pdf->anchoUtil() - 8) / count($pares);
    foreach ($pares as $c => [$etq, $val]) {
        $yy = $pdf->y + 5 + $i * $alto_dato;
        $xx = $x0 + 8 + $c * $col_w;
        $pdf->fuente(true, 8.5);
        $pdf->celda($xx, $yy, $etq_w, $alto_dato, $etq . ':', 'L', FD_PDF_GRIS);
        $pdf->fuente(false, 9);
        $pdf->celda($xx + $etq_w, $yy, $col_w - $etq_w - 6, $alto_dato, $val, 'L',
            $val === $falta ? '#DC2626' : '#0F172A');
    }
}
$pdf->y += $caja_h + 10;

// Seis indicadores en dos filas de tres (caben en la hoja vertical)
fd_reporte_indicadores($pdf, [
    ['Operaciones',            fd_reporte_num($tot['ops'])],
    ['Total ventas (Bs.)',     $bs($tot['bs']), '#16A34A'],
    ['Equivalente (USD ref.)', $usd($tot['usd'])],
]);
fd_reporte_indicadores($pdf, [
    ['Ventas exentas (Bs.)',    $bs($tot['exento'])],
    ['Base imponible (Bs.)',    $bs($tot['base'])],
    ['IVA débito fiscal (Bs.)', $bs($tot['iva'])],
]);

// 1. Resumen fiscal
$sec('Resumen fiscal del período', 'Datos para la declaración del IVA');
fd_reporte_tabla($pdf, [
    ['titulo' => 'Concepto',          'ancho' => 238, 'negrita' => true],
    ['titulo' => 'Operaciones',       'ancho' => 62,  'align' => 'R'],
    ['titulo' => 'Base / monto Bs.',  'ancho' => 92,  'align' => 'R'],
    ['titulo' => 'Alícuota',          'ancho' => 52,  'align' => 'C'],
    ['titulo' => 'IVA Bs.',           'ancho' => 96,  'align' => 'R'],
], [
    ['Ventas exentas (medicamentos, art. 18 num. 3 LIVA)',
        fd_reporte_num($tot['ops_exentas']), $bs($tot['exento']), 'Exenta', '—'],
    ...array_map(fn($k, $a) => ['Ventas gravadas, alícuota ' . (
            (float) $k === (float) IVA_ALICUOTA_GENERAL ? 'general'
            : ((float) $k === (float) IVA_ALICUOTA_REDUCIDA ? 'reducida'
            : ((float) $k === (float) IVA_ALICUOTA_ADICIONAL ? 'general + adicional' : 'especial'))),
        fd_reporte_num((int) $a['ops']), $bs($a['base']), $fmt_alic($k), $bs($a['iva'])],
        array_keys($por_alic), array_values($por_alic)),
    ...($por_alic ? [] : [['Ventas gravadas', '0', $bs(0), $alic, $bs(0)]]),
    $fila_total(['Total ventas (exentas + base imponible)',
        fd_reporte_num($tot['ops']), $bs($tot['exento'] + $tot['base']), '', $bs($tot['iva'])]),
    $fila_total(['Total facturado, IVA incluido', '', $bs($tot['bs']), '', '']),
    ['celdas'  => ['Documentos anulados (informativo, no suman)', fd_reporte_num((int) $anuladas['n']),
                   $bs($anuladas['bs']), '—', '—'],
     'colores' => array_fill(0, 5, FD_PDF_GRIS)],
], 'No hay registros.', 8);

// 2. Ventas por día / por mes
if ($periodo !== 'diario') {
    $anual = $periodo === 'anual';
    $filas = [];
    foreach ($grupos as $g) {
        $filas[] = [
            'celdas'  => [$g['etiqueta'], fd_reporte_num($g['ops']), $bs($g['exento']), $bs($g['base']),
                          $bs($g['iva']), $bs($g['bs']), $usd($g['usd'])],
            'colores' => $g['ops'] === 0 ? array_fill(0, 7, '#94A3B8') : [],
        ];
    }
    if ($filas) {
        $filas[] = $fila_total([$anual ? 'Total año' : 'Total período', fd_reporte_num($tot['ops']),
            $bs($tot['exento']), $bs($tot['base']), $bs($tot['iva']), $bs($tot['bs']), $usd($tot['usd'])]);
    }
    $sec($anual ? 'Ventas por mes (períodos de imposición)' : 'Ventas por día',
        $periodo === 'mensual' ? 'Solo días con operaciones' : $subtitulo);
    fd_reporte_tabla($pdf, [
        ['titulo' => $anual ? 'Mes' : 'Día', 'ancho' => 104, 'negrita' => true],
        ['titulo' => 'Operaciones',   'ancho' => 60, 'align' => 'R'],
        ['titulo' => 'Exentas Bs.',   'ancho' => 80, 'align' => 'R'],
        ['titulo' => 'Base imp. Bs.', 'ancho' => 76, 'align' => 'R'],
        ['titulo' => 'IVA Bs.',       'ancho' => 66, 'align' => 'R'],
        ['titulo' => 'Total Bs.',     'ancho' => 88, 'align' => 'R', 'negrita' => true],
        ['titulo' => 'USD (ref.)',    'ancho' => 66, 'align' => 'R'],
    ], $filas, 'No hay ventas en este período.', 8);
}

// 3. Libro de ventas (detalle por operación)
if ($periodo !== 'anual') {
    $sec('Libro de ventas: detalle',
        fd_reporte_num($tot['ops']) . ' operaci' . ($tot['ops'] === 1 ? 'ón' : 'ones') . ' · montos en Bs.');
    $filas = [];
    foreach ($ventas as $i => $v) {
        $filas[] = [
            $i + 1,
            date('d/m/Y', strtotime($v['fecha'])),
            $v['codigo_venta'] ?: 'FAC-' . str_pad((string) $v['venta_id'], 5, '0', STR_PAD_LEFT),
            $v['cliente_documento'] ?: '—',
            $v['cliente_nombre'] ?: 'Consumidor final',
            $bs($v['total_bs']),
            $bs($v['exento']),
            $bs($v['base']),
            $v['base'] > 0 ? implode(' / ', array_map(fn($k) => rtrim(rtrim($k, '0'), '.') . '%', array_keys($v['alics']))) : 'Exenta',
            $bs($v['iva']),
            $bs($v['tasa_cambio']),
        ];
    }
    if ($filas) {
        $filas[] = $fila_total(['', 'Totales', '', '', '', $bs($tot['bs']), $bs($tot['exento']),
            $bs($tot['base']), '', $bs($tot['iva']), '']);
    }
    // 11 columnas en hoja vertical: letra de 7 pt (el USD va en los totales)
    fd_reporte_tabla($pdf, [
        ['titulo' => 'N°',             'ancho' => 20, 'align' => 'C'],
        ['titulo' => 'Fecha',          'ancho' => 44, 'align' => 'C'],
        ['titulo' => 'N° factura',     'ancho' => 55],
        ['titulo' => 'RIF / C.I.',     'ancho' => 52],
        ['titulo' => 'Nombre o razón social', 'ancho' => 92],
        ['titulo' => 'Total c/IVA',    'ancho' => 54, 'align' => 'R', 'negrita' => true],
        ['titulo' => 'Exentas',        'ancho' => 50, 'align' => 'R'],
        ['titulo' => 'Base imp.',      'ancho' => 50, 'align' => 'R'],
        ['titulo' => 'Alíc.',          'ancho' => 32, 'align' => 'C'],
        ['titulo' => 'IVA',            'ancho' => 44, 'align' => 'R'],
        ['titulo' => 'Tasa BCV',       'ancho' => 46, 'align' => 'R'],
    ], $filas, 'No hay operaciones en este período.', 7);
} else {
    fd_reporte_parrafo($pdf, 'El detalle por operación (libro de ventas) se presenta por período de imposición: '
        . 'genere el reporte mensual de cada mes.', 8.5, FD_PDF_GRIS);
}

// 4. Cobros por forma de pago
$sec('Cobros por forma de pago', 'En Bs., descontando el vuelto entregado');
$suma = array_sum(array_map(fn($m) => (float) $m['bs'], $metodos));
$filas = [];
foreach ($metodos as $m) {
    $cod = (string) $m['metodo'];
    $filas[] = [
        metodo_pago_etiqueta($cod),
        $es_divisa($cod) ? 'Divisa (USD)' : (in_array($cod, ['SIN_ESPECIFICAR', 'MIXTO'], true) ? '—' : 'Bolívares'),
        fd_reporte_num((int) $m['ops']),
        $bs($m['bs']),
        $usd($m['usd']),
        $suma > 0 ? number_format((float) $m['bs'] * 100 / $suma, 1, ',', '.') . ' %' : '—',
    ];
}
if ($filas) {
    $filas[] = $fila_total(['Total cobrado', '', '', $bs($suma),
        $usd(array_sum(array_map(fn($m) => (float) $m['usd'], $metodos))), '100 %']);
}
fd_reporte_tabla($pdf, [
    ['titulo' => 'Forma de pago',     'ancho' => 136, 'negrita' => true],
    ['titulo' => 'Moneda de cobro',   'ancho' => 84],
    ['titulo' => 'Operaciones',       'ancho' => 60, 'align' => 'R'],
    ['titulo' => 'Monto Bs.',         'ancho' => 96, 'align' => 'R', 'negrita' => true],
    ['titulo' => 'Equiv. USD (ref.)', 'ancho' => 90, 'align' => 'R'],
    ['titulo' => '% del total',       'ancho' => 74, 'align' => 'R'],
], $filas, 'No hay cobros en este período.', 8);

fd_reporte_parrafo($pdf,
    'Cobros recibidos en divisas (formas de pago en dólares): Bs. ' . $bs($divisas['bs'])
    . ' (' . $usd($divisas['usd']) . '). '
    . ($especial
        ? 'Como sujeto pasivo especial, la empresa actúa como agente de percepción del IGTF sobre los pagos en divisas '
          . '(Providencia SNAT/2022/000013). Este sistema no registra el IGTF percibido: verifíquelo con sus facturas.'
        : 'La percepción del IGTF corresponde a los sujetos pasivos especiales designados como agentes '
          . '(Providencia SNAT/2022/000013); este monto se muestra solo como información.'),
    8.5, '#334155');

// 5. Productos más vendidos
$sec('Información complementaria: productos más vendidos', 'Top ' . count($top) . ' por unidades');
$filas = [];
foreach ($top as $i => $p) {
    $filas[] = [
        $i + 1,
        $p['producto_codigo'] ?? '—',
        trim(($p['producto_nombre'] ?? 'Producto eliminado') . ' ' . ($p['concentracion'] ?? '')),
        fd_reporte_num((int) $p['cantidad']),
        $bs($p['bs']),
    ];
}
fd_reporte_tabla($pdf, [
    ['titulo' => '#',           'ancho' => 22,  'align' => 'C'],
    ['titulo' => 'Código',      'ancho' => 90],
    ['titulo' => 'Medicamento', 'ancho' => 248, 'negrita' => true],
    ['titulo' => 'Unidades',    'ancho' => 70,  'align' => 'R'],
    ['titulo' => 'Vendido Bs.', 'ancho' => 110, 'align' => 'R'],
], $filas, 'No se vendieron productos en este período.', 8);

// 6. Notas y base legal
$sec('Notas y base legal');
$notas = [
    '1. Montos expresados en bolívares (Bs.), moneda de curso legal. Cada operación se convirtió con la tasa de cambio '
    . 'oficial (BCV) registrada al momento de la venta; el equivalente en USD es solo referencial.',
    '2. Cada producto tiene su IVA (exento, reducido ' . $fmt_alic(IVA_ALICUOTA_REDUCIDA) . ', general ' . $alic
    . ', general + adicional ' . $fmt_alic(IVA_ALICUOTA_ADICIONAL) . ', uno personalizado o el de su categoría). '
    . 'El precio cobrado incluye el IVA: la base imponible es el monto entre (1 + alícuota) y el IVA es la diferencia. '
    . 'Cada categoría tiene su IVA en Gestión > Configuración (los medicamentos, exentos según la Ley del IVA art. 18 '
    . 'num. 3). Las ventas registradas antes de que se guardara el IVA de cada línea usan el IVA actual de su categoría.',
    '3. Las ventas sin RIF o cédula del comprador se registran como "Consumidor final". '
    . 'Los documentos anulados se informan aparte y no suman en los totales.',
    '4. Base legal de referencia: Código Orgánico Tributario (deberes formales); Ley que establece el Impuesto al Valor '
    . 'Agregado y su Reglamento (libro de ventas); Providencia Administrativa SNAT/2011/00071 (normas de facturación); '
    . 'Ley de Impuesto a las Grandes Transacciones Financieras y Providencia SNAT/2022/000013.',
    '5. Reporte generado por el sistema administrativo interno como soporte de control. No sustituye las facturas ni el '
    . 'libro de ventas emitidos por los medios autorizados por el SENIAT (máquina fiscal, imprenta autorizada o '
    . 'sistema de facturación homologado). El sistema no asigna número de control fiscal.',
];
foreach ($notas as $nota) {
    fd_reporte_parrafo($pdf, $nota, 8.5, '#334155');
}

// Firmas
$pdf->asegurarEspacio(56);
$pdf->y += 26;
$firmas = [['Elaborado por', $usuario], ['Revisado por', ''], ['Contador Público', 'C.P.C. N°']];
$ancho  = ($pdf->anchoUtil() - 2 * 40) / 3;
foreach ($firmas as $i => [$cargo, $detalle]) {
    $x = $pdf->margen + $i * ($ancho + 40);
    $pdf->linea($x, $pdf->y, $x + $ancho, $pdf->y, '#334155', 0.8);
    $pdf->fuente(true, 8.5);
    $pdf->celda($x, $pdf->y + 2, $ancho, 13, $cargo, 'C', '#0F172A');
    $pdf->fuente(false, 8);
    $pdf->celda($x, $pdf->y + 14, $ancho, 12, $detalle, 'C', FD_PDF_GRIS);
}
$pdf->y += 30;

fd_reporte_enviar($pdf, 'reporte_ventas_' . $periodo . '_' . $ini->format('Ymd') . '.pdf');
