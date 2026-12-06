<?php
/**
 * php/producto_reactivar.php  (v14)
 * Vuelve a activar un medicamento desactivado desde
 * Medicamentos › Desactivados. Solo administradores, POST con CSRF.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/inventario.php';

exigir_login();
$u = usuario_actual();

$volver = '../index.php?vista=productos_desactivados';

if (!($u['admin'] ?? false)) {
    flash('danger', 'Solo un administrador puede reactivar medicamentos.');
    redirigir($volver);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirigir($volver);
}
if (!csrf_validar($_POST['csrf'] ?? null)) {
    flash('danger', 'Token de seguridad inválido. Recarga la página e inténtalo de nuevo.');
    redirigir($volver);
}

$id = isset($_POST['id']) && ctype_digit((string) $_POST['id']) ? (int) $_POST['id'] : 0;
if ($id <= 0) {
    flash('warning', 'Identificador de medicamento inválido.');
    redirigir($volver);
}

$resultado = producto_reactivar($id);

// v16: queda en la bitácora quién reactivó el medicamento
aud_registrar('medicamentos', 'reactivar',
    ($resultado['ok'] ? 'Reactivó un medicamento: ' : 'Intentó reactivar un medicamento y falló: ')
    . $resultado['mensaje'],
    [
        'referencia_id' => $id,
        'resultado'     => $resultado['ok'] ? 'exito' : 'error',
    ]);

flash($resultado['ok'] ? 'success' : 'danger', $resultado['mensaje']);

redirigir($volver);
