<?php
// ============================================================
// php/producto_codigo_disponible.php — Farmacia (v6)
// ¿Ese código de barras ya lo usa otro medicamento?
//
// Lo consulta con fetch js/producto_codigo.js mientras se escribe
// el código en el formulario de medicamento, para avisar antes de
// guardar. Solo LEE la base de datos y responde en JSON:
//
//   GET php/producto_codigo_disponible.php?codigo=7501234567890&id=0
//     200 {"disponible": true}
//     200 {"disponible": false, "producto": {"id": 2, "nombre": "..."}}
//     401 / 403 / 405 / 422 {"error": "..."}
//
// "id" es el medicamento que se está editando (0 al crear), para
// no compararlo consigo mismo. php/producto_guardar.php repite la
// misma comprobación al guardar: este archivo solo la adelanta.
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';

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

// Mismas reglas que el formulario: sesión vigente y permiso de escritura.
// No se usa exigir_login() porque redirige al login con HTML.
$u = usuario_actual();
$vencida = isset($_SESSION['login_time'])
        && time() - $_SESSION['login_time'] > SESSION_TIMEOUT_MINUTES * 60;
if (!$u || $vencida) {
    responder_json(401, ['error' => 'La sesión venció. Vuelve a iniciar sesión.']);
}
if (!puede_gestionar_usuarios() && !puede_agregar()) {
    responder_json(403, ['error' => 'No tienes permiso para registrar medicamentos.']);
}

$codigo = trim((string) ($_GET['codigo'] ?? ''));
$id     = ctype_digit((string) ($_GET['id'] ?? '')) ? (int) $_GET['id'] : 0;

if (!preg_match('/^\d{1,13}$/', $codigo)) {
    responder_json(422, ['error' => 'El código debe tener entre 1 y 13 dígitos numéricos.']);
}

// Misma consulta que php/producto_guardar.php ("Codigo unico")
$sql = 'SELECT producto_id, producto_nombre FROM producto WHERE producto_codigo = :c';
$par = [':c' => $codigo];
if ($id > 0) {
    $sql .= ' AND producto_id <> :id';
    $par[':id'] = $id;
}
$st = conexion()->prepare($sql . ' LIMIT 1');
$st->execute($par);
$fila = $st->fetch();

if (!$fila) {
    responder_json(200, ['disponible' => true]);
}
responder_json(200, [
    'disponible' => false,
    'producto'   => [
        'id'     => (int) $fila['producto_id'],
        'nombre' => $fila['producto_nombre'],
    ],
]);
