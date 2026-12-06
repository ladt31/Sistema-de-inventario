<?php
/**
 * php/categoria_eliminar.php  (v18)
 * DESHABILITA una categoría (solo administradores, POST + CSRF).
 *
 * Las categorías ya no se eliminan: se desactivan y dejan de ofrecerse
 * en los selectores, pero se conserva el historial de los medicamentos
 * que las usan. La vuelve a activar php/categoria_activar.php.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';

exigir_login();

$volver = '../index.php?vista=categorias';

if (!puede_gestionar_usuarios()) {
    flash('danger', 'Solo un administrador puede deshabilitar categorías.');
    redirigir($volver);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirigir($volver);
}
if (!csrf_validar($_POST['csrf'] ?? null)) {
    flash('danger', 'Token de seguridad inválido.');
    redirigir($volver);
}

$id = isset($_POST['id']) && ctype_digit((string) $_POST['id']) ? (int) $_POST['id'] : 0;
if ($id <= 0) {
    flash('warning', 'Identificador inválido.');
    redirigir($volver);
}

$pdo = conexion();
try {
    $st = $pdo->prepare('SELECT categoria_nombre, categoria_activo FROM categoria WHERE categoria_id = :id');
    $st->execute([':id' => $id]);
    $fila = $st->fetch();
    if (!$fila) {
        flash('warning', 'La categoría ya no existe.');
        redirigir($volver);
    }
    if ((int) $fila['categoria_activo'] === 0) {
        flash('info', '«' . $fila['categoria_nombre'] . '» ya estaba deshabilitada.');
        redirigir($volver);
    }

    $pdo->prepare('UPDATE categoria SET categoria_activo = 0 WHERE categoria_id = :id')->execute([':id' => $id]);
    aud_registrar('categorias', 'desactivar', 'Categoría «' . $fila['categoria_nombre'] . '» deshabilitada '
        . '(sigue en el historial de sus medicamentos).', ['referencia_id' => $id]);
    flash('success', 'Categoría «' . $fila['categoria_nombre'] . '» deshabilitada. '
        . 'Sigue en el historial de sus medicamentos; reactivarla está en el listado.');
} catch (PDOException $e) {
    flash('danger', 'No se pudo deshabilitar la categoría: ' . $e->getMessage());
}

redirigir($volver);
