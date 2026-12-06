<?php
/**
 * php/producto_eliminar.php
 * Antes BORRABA el medicamento; ahora lo DESACTIVA (v14) con su MOTIVO
 * de baja (v18).
 *
 * El medicamento deja de aparecer en el catálogo y no se puede vender,
 * pero se conservan sus lotes, ventas y movimientos. Se puede volver a
 * activar desde Medicamentos › Desactivados, salvo que la baja haya sido
 * por pérdida/robo/vencido/dañado (la mercancía nueva entra con una
 * entrada al almacén).
 * Solo administradores. Acepta únicamente POST con CSRF válido.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/inventario.php';

exigir_login();
$u = usuario_actual();

$volver = '../index.php?vista=productos';

if (!($u['admin'] ?? false)) {
    flash('danger', 'Solo un administrador puede desactivar medicamentos.');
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

$motivo = limpiar((string) ($_POST['motivo'] ?? ''));
$resultado = producto_desactivar($id, (int) $u['id'], $motivo !== '' ? $motivo : null);

// v16: queda en la bitácora quién desactivó el medicamento y por qué
aud_registrar('medicamentos', 'desactivar',
    ($resultado['ok'] ? 'Desactivó un medicamento: ' : 'Intentó desactivar un medicamento y falló: ')
    . $resultado['mensaje'],
    [
        'referencia_id' => $id,
        'resultado'     => $resultado['ok'] ? 'exito' : 'error',
        'detalle'       => ['motivo' => $motivo ?: null],
    ]);

flash($resultado['ok'] ? 'success' : 'danger', $resultado['mensaje']);

redirigir($volver);
