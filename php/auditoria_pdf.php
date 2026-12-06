<?php
// ============================================================
// php/auditoria_pdf.php — Farmacia (v16)
// BITÁCORA DE AUDITORÍA en PDF, para auditores o entes de control.
//
//   GET php/auditoria_pdf.php?modulo=ventas&accion=venta
//                            &resultado=error&usuario_id=3
//                            &texto=ticket&desde=2026-11-01&hasta=2026-11-23
//       Acepta los mismos filtros que la pantalla Gestión › Auditoría
//       (vistas/auditoria.php); el PDF contiene lo filtrado.
//   &descargar=1 → como descarga
//
// Hoja A4 vertical con el generador propio (config/pdf_reporte.php).
// Se exportan hasta 1.000 registros (los más recientes que coincidan).
// Acceso: SOLO administradores.
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/pdf_reporte.php';

exigir_login();
if (!puede_gestionar_usuarios()) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Solo un administrador puede exportar la bitácora de auditoría.');
}
$u       = usuario_actual();
$usuario = trim(($u['nombre'] ?? '') ?: (sesion('usuario_nombre', 'Usuario')));

// ── Filtros (los mismos que la pantalla y que aud_filtros_sql) ──
$fecha_ok = fn($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';

$f_modulo    = (string) ($_GET['modulo'] ?? '');
$f_accion    = (string) ($_GET['accion'] ?? '');
$f_resultado = (string) ($_GET['resultado'] ?? '');
$f_usuario   = isset($_GET['usuario_id']) && ctype_digit((string) $_GET['usuario_id']) ? (int) $_GET['usuario_id'] : 0;
$f_texto     = trim(limpiar((string) ($_GET['texto'] ?? '')));
$f_desde     = $fecha_ok($_GET['desde'] ?? '');
$f_hasta     = $fecha_ok($_GET['hasta'] ?? '');
if ($f_desde !== '' && $f_hasta !== '' && $f_desde > $f_hasta) {
    [$f_desde, $f_hasta] = [$f_hasta, $f_desde];
}

$filtros = [
    'modulo'     => $f_modulo,
    'accion'     => $f_accion,
    'resultado'  => $f_resultado,
    'usuario_id' => $f_usuario,
    'texto'      => $f_texto,
    'desde'      => $f_desde,
    'hasta'      => $f_hasta,
];

$total = aud_total($filtros);
$filas = aud_consulta($filtros, 1000, 0);

// ── Resumen del rango/filtros para el encabezado ────────────
$desc_filtros = [];
if ($f_desde !== '' && $f_hasta !== '') {
    $desc_filtros[] = 'Del ' . fd_reporte_fecha($f_desde) . ' al ' . fd_reporte_fecha($f_hasta);
} elseif ($f_desde !== '') {
    $desc_filtros[] = 'Desde el ' . fd_reporte_fecha($f_desde);
} elseif ($f_hasta !== '') {
    $desc_filtros[] = 'Hasta el ' . fd_reporte_fecha($f_hasta);
}
if ($f_modulo !== '' && isset(aud_modulos()[$f_modulo])) {
    $desc_filtros[] = 'Módulo: ' . aud_modulo_etiqueta($f_modulo);
}
if ($f_accion !== '' && isset(aud_acciones()[$f_accion])) {
    $desc_filtros[] = 'Acción: ' . aud_accion_etiqueta($f_accion);
}
if (in_array($f_resultado, ['exito', 'aviso', 'error'], true)) {
    $desc_filtros[] = 'Resultado: ' . aud_resultado_etiqueta($f_resultado)[0];
}
if ($f_usuario > 0) {
    $nombre_u = '';
    foreach (aud_usuarios_bitacora() as $ub) {
        if ((int) $ub['usuario_id'] === $f_usuario) {
            $nombre_u = $ub['nombre'];
            break;
        }
    }
    $desc_filtros[] = 'Usuario: ' . ($nombre_u !== '' ? $nombre_u : '#' . $f_usuario);
}
if ($f_texto !== '') {
    $desc_filtros[] = 'Texto: «' . $f_texto . '»';
}
$texto_filtros = $desc_filtros ? implode(' · ', $desc_filtros) : 'Todos los registros';

// ── Indicadores ─────────────────────────────────────────────
$ids_usuarios = array_filter(array_map('intval', array_column($filas, 'usuario_id')));
$n_usuarios   = count(array_unique($ids_usuarios));
$n_fallos     = count(array_filter($filas, fn($f) => $f['resultado'] === 'error'));

$pdf = fd_reporte_nuevo(
    'Auditoría',
    fd_reporte_num($total) . ' registro' . ($total !== 1 ? 's' : ''),
    $usuario,
    false,
    'Bitácora de auditoría del sistema',
    'Documento de auditoría · Uso interno'
);

fd_reporte_indicadores($pdf, [
    ['Registros',   fd_reporte_num($total)],
    ['Usuarios',    fd_reporte_num($n_usuarios)],
    ['Con fallo',   fd_reporte_num($n_fallos), $n_fallos > 0 ? '#DC2626' : '#16A34A'],
]);

fd_reporte_parrafo($pdf, 'Filtros aplicados: ' . $texto_filtros . '.');
if ($total > count($filas)) {
    fd_reporte_parrafo($pdf, 'Se exportan los ' . fd_reporte_num(count($filas))
        . ' registros más recientes de ' . fd_reporte_num($total) . '.');
}

// ── Tabla ───────────────────────────────────────────────────
fd_reporte_seccion($pdf, 'Movimientos registrados', 'Más recientes primero');

$columnas = [
    ['titulo' => 'Fecha',        'ancho' => 80],
    ['titulo' => 'Usuario',      'ancho' => 88],
    ['titulo' => 'Rol',          'ancho' => 42],
    ['titulo' => 'Módulo',       'ancho' => 54],
    ['titulo' => 'Acción',       'ancho' => 58],
    ['titulo' => 'Descripción',  'ancho' => 112],
    ['titulo' => 'IP',           'ancho' => 45],
    ['titulo' => 'Res.',         'ancho' => 44, 'align' => 'C'],
];

$res_corto = ['exito' => 'OK', 'aviso' => 'Aviso', 'error' => 'Falló'];
$filas_pdf = [];
foreach ($filas as $f) {
    [, $color] = aud_resultado_etiqueta($f['resultado']);
    $filas_pdf[] = [
        'celdas' => [
            date('d/m/Y h:i a', strtotime($f['creado_en'])),
            $f['usuario_nombre'],
            $f['usuario_rol'],
            aud_modulo_etiqueta($f['modulo']),
            aud_accion_etiqueta($f['accion']),
            $f['descripcion'],
            $f['ip'],
            $res_corto[$f['resultado']] ?? 'OK',
        ],
        'colores' => [7 => $color],
    ];
}

fd_reporte_tabla($pdf, $columnas, $filas_pdf, 'Sin registros en el período filtrado.', 8);

fd_reporte_enviar($pdf, 'auditoria_' . date('Ymd_Hi') . '.pdf');
