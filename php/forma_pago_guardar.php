<?php
/**
 * php/forma_pago_guardar.php
 * Acciones de Gestión > Configuración > Formas de pago (tabla metodo_pago).
 * Solo administradores. POST + CSRF.
 *   accion=crear      agrega una forma de pago (el código sale del nombre)
 *   accion=editar     cambia sus datos (en las originales no cambian moneda ni efectivo)
 *   accion=activar / desactivar
 *   (v18) Ya no existe accion=eliminar: una forma de pago nunca se borra;
 *   se desactiva y queda en el historial de ventas que la usaron.
 * Siempre queda al menos una forma de pago activa.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';

exigir_login();
$volver = '../index.php?vista=formas_pago';

if (!puede_gestionar_usuarios()) {
    flash('danger', 'Solo un administrador puede cambiar las formas de pago.');
    redirigir('../index.php?vista=inicio&acceso=denegado');
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirigir($volver);
}
if (!csrf_validar($_POST['csrf'] ?? null)) {
    flash('danger', 'Token de seguridad inválido. Recarga la página e inténtalo de nuevo.');
    redirigir($volver);
}

$pdo     = conexion();
$accion  = (string) ($_POST['accion'] ?? '');
$codigo  = (string) ($_POST['codigo'] ?? '');
$metodos = metodos_pago_tabla(true);
$actual  = $metodos[$codigo] ?? null;

$activas = fn() => (int) $pdo->query('SELECT COUNT(*) FROM metodo_pago WHERE activo = 1')->fetchColumn();
$usada   = function (string $c) use ($pdo): bool {
    $st = $pdo->prepare('SELECT (SELECT COUNT(*) FROM venta_pago WHERE metodo = :a)
                              + (SELECT COUNT(*) FROM venta WHERE metodo_pago = :b OR vuelto_metodo = :c)');
    $st->execute([':a' => $c, ':b' => $c, ':c' => $c]);
    return (int) $st->fetchColumn() > 0;
};

// ── Activar / desactivar ─────────────────────────────
if (in_array($accion, ['activar', 'desactivar'], true)) {
    if (!$actual) {
        flash('warning', 'Esa forma de pago no existe.');
        redirigir($volver);
    }
    if ($accion !== 'activar' && (int) $actual['activo'] === 1 && $activas() <= 1) {
        flash('danger', 'Debe quedar al menos una forma de pago activa.');
        redirigir($volver);
    }
    if ($accion === 'desactivar' && $usada($codigo)) {
        // v18: aunque se haya usado, lo correcto es desactivar (no borrar):
        // sus ventas históricas conservan la referencia. Solo se avisa.
        flash('info', '«' . $actual['metodo_nombre'] . '» tiene ventas registradas: se desactiva '
            . '(no se ofrecerá en el cobro) y su historial queda intacto.');
    }
    $pdo->prepare('UPDATE metodo_pago SET activo = :a WHERE metodo_codigo = :c')
        ->execute([':a' => $accion === 'activar' ? 1 : 0, ':c' => $codigo]);
    aud_registrar('pagos', $accion === 'activar' ? 'reactivar' : 'desactivar',
        'Forma de pago «' . $actual['metodo_nombre'] . '» ' . ($accion === 'activar' ? 'activada' : 'desactivada') . '.');
    flash('success', '«' . $actual['metodo_nombre'] . '» ' . ($accion === 'activar' ? 'activada' : 'desactivada') . '.');
    redirigir($volver);
}

// v18: las formas de pago ya no se eliminan.
if ($accion === 'eliminar') {
    flash('warning', 'Las formas de pago ya no se eliminan: desactívala y dejará de ofrecerse en el cobro.');
    redirigir($volver);
}

if (!in_array($accion, ['crear', 'editar'], true) || ($accion === 'editar' && !$actual)) {
    flash('warning', 'Solicitud inválida.');
    redirigir($volver);
}

// ── Crear / editar ──────────────────────────────────────────
$nombre    = trim(preg_replace('/\s+/u', ' ', limpiar((string) ($_POST['nombre'] ?? ''))));
$moneda    = ($_POST['moneda'] ?? 'BS') === 'USD' ? 'USD' : 'BS';
$efectivo  = ($_POST['es_efectivo'] ?? '') === '1' ? 1 : 0;
$vuelto    = ($_POST['permite_vuelto'] ?? '') === '1' ? 1 : 0;
$ref       = ($_POST['lleva_referencia'] ?? '') === '1' ? 1 : 0;
$ref_tipo  = ($_POST['ref_tipo'] ?? '') === 'alfanumerica' ? 'alfanumerica' : 'numerica';
$ref_min   = (int) ($_POST['ref_min'] ?? 4);
$ref_max   = (int) ($_POST['ref_max'] ?? 20);
$icono     = (string) ($_POST['icono'] ?? 'fas fa-wallet');
$orden     = (int) ($_POST['orden'] ?? 100);
$activo    = ($_POST['activo'] ?? '') === '1' ? 1 : 0;

// En las originales no cambian moneda ni el tipo efectivo
if ($actual && (int) $actual['sistema'] === 1) {
    $moneda   = $actual['moneda'];
    $efectivo = (int) $actual['es_efectivo'];
}
if ($efectivo) {
    $vuelto = 1;   // el efectivo siempre puede entregar el vuelto
}

$errores = [];
if (mb_strlen($nombre) < 3 || mb_strlen($nombre) > 60) {
    $errores[] = 'El nombre debe tener de 3 a 60 caracteres.';
}
$st = $pdo->prepare('SELECT 1 FROM metodo_pago WHERE metodo_nombre = :n AND metodo_codigo <> :c');
$st->execute([':n' => $nombre, ':c' => $codigo]);
if ($st->fetchColumn()) {
    $errores[] = 'Ya existe una forma de pago con ese nombre.';
}
if ($ref && ($ref_min < 1 || $ref_max > 30 || $ref_min > $ref_max)) {
    $errores[] = 'El largo de la referencia debe estar entre 1 y 30, y el mínimo no puede pasar al máximo.';
}
if (!preg_match('/^fa[bs] fa-[a-z0-9-]{2,40}$/', $icono)) {
    $icono = 'fas fa-wallet';
}
if ($orden < 0 || $orden > 999) {
    $orden = 100;
}
if (!$activo && $actual && (int) $actual['activo'] === 1 && $activas() <= 1) {
    $errores[] = 'Debe quedar al menos una forma de pago activa.';
}
$datos = ['metodo_codigo' => $codigo, 'metodo_nombre' => $nombre, 'moneda' => $moneda, 'es_efectivo' => $efectivo,
          'permite_vuelto' => $vuelto, 'lleva_referencia' => $ref, 'ref_tipo' => $ref_tipo, 'ref_min' => $ref_min,
          'ref_max' => $ref_max, 'icono' => $icono, 'activo' => $activo, 'orden' => $orden];
if ($errores) {
    $_SESSION['forma_pago_form'] = $datos;
    flash('danger', implode(' ', $errores));
    redirigir($volver . ($accion === 'editar' ? '&editar=' . urlencode($codigo) : ''));
}

if ($accion === 'crear') {
    // Código a partir del nombre: "Binance Pay" -> BINANCE_PAY (único)
    $base = strtoupper(preg_replace('/[^A-Za-z0-9]+/', '_', (string) iconv('UTF-8', 'ASCII//TRANSLIT', $nombre)));
    $base = trim(substr($base, 0, 26), '_') ?: 'METODO';
    $codigo = $base;
    for ($i = 2; isset($metodos[$codigo]) || in_array($codigo, ['MIXTO', 'SIN_ESPECIFICAR'], true); $i++) {
        $codigo = $base . '_' . $i;
    }
    $datos['metodo_codigo'] = $codigo;
    $pdo->prepare(
        'INSERT INTO metodo_pago (metodo_codigo, metodo_nombre, moneda, es_efectivo, permite_vuelto, lleva_referencia,
                                  ref_tipo, ref_min, ref_max, icono, activo, orden, sistema)
         VALUES (:metodo_codigo, :metodo_nombre, :moneda, :es_efectivo, :permite_vuelto, :lleva_referencia,
                 :ref_tipo, :ref_min, :ref_max, :icono, :activo, :orden, 0)'
    )->execute($datos);
    aud_registrar('pagos', 'crear', 'Forma de pago «' . $nombre . '» agregada' . ($activo ? ' (activa en el cobro)' : ' (inactiva)') . '.');
    flash('success', 'Forma de pago «' . $nombre . '» agregada' . ($activo ? ' y activa en el cobro.' : ' (inactiva).'));
} else {
    $pdo->prepare(
        'UPDATE metodo_pago SET metodo_nombre = :metodo_nombre, moneda = :moneda, es_efectivo = :es_efectivo,
                permite_vuelto = :permite_vuelto, lleva_referencia = :lleva_referencia, ref_tipo = :ref_tipo,
                ref_min = :ref_min, ref_max = :ref_max, icono = :icono, activo = :activo, orden = :orden
          WHERE metodo_codigo = :metodo_codigo'
    )->execute($datos);
    aud_registrar('pagos', 'editar', 'Forma de pago «' . $nombre . '» actualizada.');
    flash('success', 'Forma de pago «' . $nombre . '» actualizada.');
}
redirigir($volver);
