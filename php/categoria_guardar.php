<?php
/**
 * php/categoria_guardar.php  (v5)
 * Crea o edita una categoria (administradores y agregadores).
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';

exigir_login();

$volver = '../index.php?vista=categorias';

if (!puede_gestionar_usuarios() && !puede_agregar()) {
    flash('danger', 'No tienes permisos para gestionar categorias.');
    redirigir('../index.php?vista=inicio&acceso=denegado');
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirigir($volver);
}
if (!csrf_validar($_POST['csrf'] ?? null)) {
    flash('danger', 'Token de seguridad invalido. Recarga la pagina e intentalo de nuevo.');
    redirigir($volver);
}

$id          = isset($_POST['id']) && ctype_digit((string) $_POST['id']) ? (int) $_POST['id'] : 0;
$nombre      = limpiar($_POST['categoria_nombre'] ?? '');
$descripcion = limpiar($_POST['categoria_descripcion'] ?? '');
$es_edicion  = $id > 0;
$volver_form = $es_edicion ? $volver . '&editar=' . $id : $volver . '&nueva=1';

// ── Validaciones ────────────────────────────────────────────
if ($nombre === '' || mb_strlen($nombre) > 100) {
    flash('danger', 'El nombre de la categoria es obligatorio (maximo 100 caracteres).');
    redirigir($volver_form);
}
if (mb_strlen($descripcion) > 255) {
    flash('danger', 'La descripcion no puede superar los 255 caracteres.');
    redirigir($volver_form);
}

$pdo = conexion();
try {
    // Nombre unico (sin distinguir mayusculas ni acentos, segun la colacion)
    $st = $pdo->prepare(
        'SELECT categoria_id FROM categoria WHERE categoria_nombre = :n AND categoria_id <> :id LIMIT 1'
    );
    $st->execute([':n' => $nombre, ':id' => $id]);
    if ($st->fetchColumn()) {
        flash('danger', 'Ya existe una categoria llamada "' . $nombre . '".');
        redirigir($volver_form);
    }

    if ($es_edicion) {
        $st = $pdo->prepare('SELECT 1 FROM categoria WHERE categoria_id = :id');
        $st->execute([':id' => $id]);
        if (!$st->fetchColumn()) {
            flash('warning', 'La categoria que intentas editar ya no existe.');
            redirigir($volver);
        }
        $pdo->prepare(
            'UPDATE categoria SET categoria_nombre = :n, categoria_descripcion = :d WHERE categoria_id = :id'
        )->execute([':n' => $nombre, ':d' => $descripcion ?: null, ':id' => $id]);
        aud_registrar('categorias', 'editar', 'Categoría «' . $nombre . '» actualizada.', ['referencia_id' => $id]);
        flash('success', 'Categoria "' . $nombre . '" actualizada.');
    } else {
        $pdo->prepare(
            'INSERT INTO categoria (categoria_nombre, categoria_descripcion) VALUES (:n, :d)'
        )->execute([':n' => $nombre, ':d' => $descripcion ?: null]);
        aud_registrar('categorias', 'crear', 'Categoría «' . $nombre . '» creada.',
            ['referencia_id' => (int) $pdo->lastInsertId()]);
        flash('success', 'Categoria "' . $nombre . '" creada.');
    }
} catch (PDOException $e) {
    aud_registrar('categorias', $es_edicion ? 'editar' : 'crear',
        'No se pudo guardar la categoría «' . $nombre . '»: ' . $e->getMessage(),
        ['resultado' => 'error']);
    flash('danger', 'No se pudo guardar la categoria: ' . $e->getMessage());
    redirigir($volver_form);
}

redirigir($volver);
