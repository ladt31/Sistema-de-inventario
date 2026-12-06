<?php
// ============================================================
// php/entrada_datos_producto.php — Farmacia (v12)
// Datos con que se AUTORRELLENA la «Entrada de mercancía al almacén»
// al elegir un medicamento: código de lote, vencimiento, ubicación y
// cantidad de su último lote (el que se cargó al registrar el
// medicamento o la última entrada). Así no se escriben dos veces.
//
//   GET php/entrada_datos_producto.php?producto=3
//     200 {"hay_lote": true, "lote": {...}, "almacen": {...}|null, "producto": {...}}
//     401 / 403 / 404 / 422 {"error": "..."}
//
// Solo LEE. Lo usa vistas/asignaciones.php. Personal (admin / agregador).
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

$responder = function (int $estado, array $datos): void {
    http_response_code($estado);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
};

$u = usuario_actual();
$vencida = isset($_SESSION['login_time']) && time() - $_SESSION['login_time'] > SESSION_TIMEOUT_MINUTES * 60;
if (!$u || $vencida) {
    $responder(401, ['error' => 'La sesión venció. Vuelve a iniciar sesión.']);
}
if (!puede_gestionar_usuarios() && !puede_agregar()) {
    $responder(403, ['error' => 'Sin permiso.']);
}
$pid = (string) ($_GET['producto'] ?? '');
if (!ctype_digit($pid) || (int) $pid <= 0) {
    $responder(422, ['error' => 'Medicamento no válido.']);
}

$pdo = conexion();
$st  = $pdo->prepare('SELECT producto_id, producto_nombre, producto_stock, lote, fecha_vencimiento, ubicacion
                        FROM producto WHERE producto_id = :p');
$st->execute([':p' => (int) $pid]);
$prod = $st->fetch();
if (!$prod) {
    $responder(404, ['error' => 'El medicamento ya no existe.']);
}

// Último lote activo; se prefiere el del almacén (ahí entra la mercancía)
$st = $pdo->prepare(
    'SELECT lote_id, lote_codigo, fecha_vencimiento, ubicacion, cantidad_inicial, cantidad_actual,
            departamento_id, creado_en
       FROM producto_lote
      WHERE producto_id = :p AND lote_activo = 1
      ORDER BY (departamento_id IS NULL) DESC, lote_id DESC
      LIMIT 1'
);
$st->execute([':p' => (int) $pid]);
$lote = $st->fetch() ?: null;

// Cantidad de la última entrada de ese lote (si la hubo)
$ultima_entrada = null;
if ($lote) {
    $st = $pdo->prepare("SELECT cantidad FROM movimiento_inventario
                          WHERE lote_id = :l AND tipo_movimiento = 'ENTRADA' AND cantidad > 0
                          ORDER BY movimiento_id DESC LIMIT 1");
    $st->execute([':l' => $lote['lote_id']]);
    $c = $st->fetchColumn();
    $ultima_entrada = $c === false ? null : (int) $c;
}

$responder(200, [
    'hay_lote' => (bool) $lote,
    'lote'     => $lote ? [
        'codigo'          => (string) $lote['lote_codigo'],
        'vencimiento'     => $lote['fecha_vencimiento'] ?: '',
        'ubicacion'       => (string) ($lote['ubicacion'] ?? ''),
        'cantidad'        => $ultima_entrada ?? (int) $lote['cantidad_inicial'],
        'cantidad_actual' => (int) $lote['cantidad_actual'],
        'en_almacen'      => $lote['departamento_id'] === null,
        'registrado'      => $lote['creado_en'] ? date('d/m/Y', strtotime($lote['creado_en'])) : '',
    ] : null,
    // Datos de la ficha (por si el medicamento aún no tiene lotes)
    'producto' => [
        'nombre'      => $prod['producto_nombre'],
        'stock'       => (int) $prod['producto_stock'],
        'lote'        => (string) ($prod['lote'] ?? ''),
        'vencimiento' => $prod['fecha_vencimiento'] ?: '',
        'ubicacion'   => (string) ($prod['ubicacion'] ?? ''),
    ],
]);
