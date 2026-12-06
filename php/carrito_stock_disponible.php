<?php
// ============================================================
// php/carrito_stock_disponible.php — Farmacia (v18)
// ¿Alcanza el stock EN EL ESTANTE de este medicamento para esa
// cantidad, descontando lo que otros cajeros tienen apartado?
//
// Lo consulta con fetch js/carrito_stock.js cada vez que cambia una
// cantidad en el carrito (y al abrir la página), para avisar antes de
// guardar. Solo LEE la base de datos y responde en JSON:
//
//   GET php/carrito_stock_disponible.php?id=3&cantidad=5
//     200 {"disponible": true,  "stock": 1000, "almacen": 50, "nombre": "acetaminofén"}
//     200 {"disponible": false, "stock": 2,    "almacen": 50, "nombre": "acetaminofén"}
//     404 {"error": "El medicamento ya no existe.", "existe": false}
//     401 / 405 / 422 {"error": "..."}
//
// v18: "stock" es lo VENDIBLE = estante menos reservas de otros cajeros;
// "almacen" es lo que queda en el almacén (referencia; hay que
// trasladarlo para venderlo). Las ventas solo descuentan del estante.
//
// php/carrito_actualizar.php repite la misma comprobación al guardar
// y php/venta_procesar.php la garantiza al vender (FOR UPDATE): este
// archivo solo la adelanta.
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/inventario.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function responder_json(int $estado, array $datos): void
{
    http_response_code($estado);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    responder_json(405, ['error' => 'Método no permitido.']);
}

// Misma regla que el carrito: sesión vigente. Cualquier usuario con
// sesión puede tener carrito, así que no hay revisión de permiso (403).
// No se usa exigir_login() porque redirige al login con HTML.
$u = usuario_actual();
$vencida = isset($_SESSION['login_time'])
        && time() - $_SESSION['login_time'] > SESSION_TIMEOUT_MINUTES * 60;
if (!$u || $vencida) {
    responder_json(401, ['error' => 'La sesión venció. Vuelve a iniciar sesión.']);
}

$id       = (string) ($_GET['id'] ?? '');   // v10: "5" o "5u" (unidad suelta)
$cantidad = (string) ($_GET['cantidad'] ?? '');

// El formato lo revisa js/carrito_validacion.js; el servidor nunca
// confía en el navegador y lo repite.
$clave_ok = carrito_leer_clave($id);
if (!$clave_ok) {
    responder_json(422, ['error' => 'El medicamento no es válido.']);
}
// Unidades de inventario por cada 1 de esta línea (paquete = N) y
// unidades que ya ocupan las otras líneas del mismo producto
$uds_linea = max(1, (int) ($_SESSION['carrito'][$id]['unidades'] ?? 1));
$otras     = carrito_unidades_producto($clave_ok[0], $id);
$id        = (string) $clave_ok[0];
if (!preg_match('/^[1-9]\d{0,3}$/', $cantidad)) {
    responder_json(422, ['error' => 'La cantidad debe ser un entero de 1 a 9999.']);
}

$pdo = conexion();

// Misma consulta de ficha que php/carrito_actualizar.php
$st = $pdo->prepare(
    'SELECT producto_nombre FROM producto WHERE producto_id = :id LIMIT 1'
);
$st->execute([':id' => (int) $id]);
$fila = $st->fetch();

if (!$fila) {
    responder_json(404, ['error' => 'El medicamento ya no existe.', 'existe' => false]);
}

// v18: vendible = estante menos lo que otros cajeros apartaron; el
// almacén se informa aparte (no se puede vender sin trasladar).
$sesion    = reserva_sesion_id();
$vendible  = reserva_disponible($pdo, (int) $id, $sesion);
$almacen   = inv_stock_almacen($pdo, (int) $id);

// "stock" se expresa en la medida de esta línea (paquetes o unidades)
$stock = intdiv(max(0, $vendible - $otras), $uds_linea);
responder_json(200, [
    'disponible' => (int) $cantidad <= $stock,
    'stock'      => $stock,
    'almacen'    => $almacen,
    'nombre'     => $fila['producto_nombre'],
]);
