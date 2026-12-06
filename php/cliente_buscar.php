<?php
// ============================================================
// php/cliente_buscar.php — Farmacia (v17)
// Busca un cliente en el directorio por su cédula/RIF, para
// autocompletar el nombre en la pantalla de cobro.
//
//   GET php/cliente_buscar.php?documento=V-12345678
//   → {"encontrado": true,  "nombre": "María González", "compras": 3,
//      "ultima_compra": "2026-11-23 10:30:00"}
//   → {"encontrado": false}  (también con documento inválido)
//
// El documento se normaliza con normalizar_documento() antes de
// buscar: «v-12.345.678» encuentra a «V-12345678».
// Requiere sesión iniciada.
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (!usuario_actual()) {
    http_response_code(401);
    echo json_encode(['encontrado' => false, 'mensaje' => 'Sesión vencida.']);
    exit;
}

$documento = normalizar_documento((string) ($_GET['documento'] ?? ''));
if ($documento === null) {
    echo json_encode(['encontrado' => false]);
    exit;
}

try {
    $st = conexion()->prepare(
        'SELECT cliente_nombre, compras, ultima_compra
           FROM clientes
          WHERE cliente_documento = :doc
          LIMIT 1'
    );
    $st->execute([':doc' => $documento]);
    $fila = $st->fetch();
    if (!$fila) {
        echo json_encode(['encontrado' => false]);
        exit;
    }
    echo json_encode([
        'encontrado'    => true,
        'nombre'        => $fila['cliente_nombre'],
        'compras'       => (int) $fila['compras'],
        'ultima_compra' => $fila['ultima_compra'],
    ], JSON_UNESCAPED_UNICODE);
} catch (\Exception $e) {
    error_log('cliente_buscar: ' . $e->getMessage());
    echo json_encode(['encontrado' => false]);
}
