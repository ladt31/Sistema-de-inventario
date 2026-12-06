<?php
/**
 * php/categoria_activar.php  (v18)
 * REACTIVA una categoría deshabilitada (solo administradores, POST + CSRF).
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';

exigir_login();

$volver = '../index.php?vista=categorias';

if (!puede_gestionar_usuarios()) {
    flash('danger', 'Solo un administrador puede reactivar categorías.');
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
    if ((int) $fila['categoria_activo'] === 1) {
        flash('info', '«' . $fila['categoria_nombre'] . '» ya estaba activa.');
        redirigir($volver);
    }

    $pdo->prepare('UPDATE categoria SET categoria_activo = 1 WHERE categoria_id = :id')->execute([':id' => $id]);
    aud_registrar('categorias', 'reactivar', 'Categoría «' . $fila['categoria_nombre'] . '» reactivada.',
        ['referencia_id' => $id]);
    flash('success', 'Categoría «' . $fila['categoria_nombre'] . '» reactivada.');
} catch (PDOException $e) {
    flash('danger', 'No se pudo reactivar la categoría: ' . $e->getMessage());
}

redirigir($volver);
