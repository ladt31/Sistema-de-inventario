<?php
/**
 * php/lote_traslado.php
 * TRASLADO de unidades de un lote entre el almacén y los
 * departamentos (o entre departamentos). POST + CSRF.
 *
 *   id        = lote de origen
 *   destino   = id del departamento, o 0 para el almacén
 *   cantidad  = unidades a mover (1..cantidad del lote)
 *   motivo    = opcional, queda en el historial
 *
 * El stock EN ALMACÉN baja (o sube si se devuelve), pero el stock
 * TOTAL del medicamento no cambia: solo cambia con ventas, bajas
 * (vencido, dañado), ajustes y entradas de mercancía.
 * La lógica está en inv_trasladar() (config/inventario.php).
 * Acceso: administradores y agregadores.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';

exigir_login();

$volver = '../index.php?vista=asignaciones';

if (!puede_gestionar_usuarios() && !puede_agregar()) {
    flash('danger', 'No tienes permisos para trasladar mercancía.');
    redirigir('../index.php?vista=inicio&acceso=denegado');
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirigir($volver);
}
if (!csrf_validar($_POST['csrf'] ?? null)) {
    flash('danger', 'Token de seguridad inválido. Recarga la página e inténtalo de nuevo.');
    redirigir($volver);
}

$id       = isset($_POST['id']) && ctype_digit((string) $_POST['id']) ? (int) $_POST['id'] : 0;
$destino  = isset($_POST['destino']) && ctype_digit((string) $_POST['destino']) ? (int) $_POST['destino'] : -1;
$cantidad = trim((string) ($_POST['cantidad'] ?? ''));
$motivo   = mb_substr(limpiar((string) ($_POST['motivo'] ?? '')), 0, 120);

$volver_form = $volver . '&trasladar=' . $id;
if ($id <= 0 || $destino < 0) {
    flash('warning', 'Elige el lote y el lugar de destino.');
    redirigir($id > 0 ? $volver_form : $volver);
}
if ($cantidad === '' || !ctype_digit($cantidad) || (int) $cantidad <= 0) {
    flash('danger', 'La cantidad a trasladar debe ser un número entero mayor que cero.');
    redirigir($volver_form);
}

$u   = usuario_actual();
$pdo = conexion();
try {
    $pdo->beginTransaction();
    $r = inv_trasladar($pdo, $id, $destino, (int) $cantidad, $motivo, (int) $u['id']);
    $pdo->commit();

    $st = $pdo->prepare('SELECT producto_id FROM producto_lote WHERE lote_id = :id');
    $st->execute([':id' => $id]);
    $producto_id = (int) $st->fetchColumn();

    // v16: el traslado queda en la bitácora (origen, destino y cantidad)
    aud_registrar('inventario', 'traslado',
        'Trasladó ' . $r['cantidad'] . ' unidad' . ($r['cantidad'] === 1 ? '' : 'es') . ' de «' . $r['producto']
        . '» (lote ' . $r['lote'] . ') de ' . $r['origen'] . ' a ' . $r['destino'],
        [
            'referencia_id' => $id,
            'detalle'       => [
                'producto_id' => $producto_id,
                'lote_codigo' => $r['lote'],
                'cantidad'    => $r['cantidad'],
                'origen'      => $r['origen'],
                'destino'     => $r['destino'],
                'motivo'      => $motivo ?: null,
            ],
        ]);

    flash('success', 'Traslado registrado: ' . $r['cantidad'] . ' unidad' . ($r['cantidad'] === 1 ? '' : 'es')
        . ' de "' . $r['producto'] . '" (lote ' . $r['lote'] . ') de ' . $r['origen'] . ' a ' . $r['destino']
        . '. El stock total no cambia.');
    redirigir($volver . '&producto=' . $producto_id);

} catch (DomainException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    aud_registrar('inventario', 'traslado', 'No se pudo trasladar: ' . $e->getMessage(), [
        'resultado' => 'error', 'referencia_id' => $id,
    ]);
    flash('danger', $e->getMessage());
    redirigir($volver_form);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    aud_registrar('inventario', 'traslado', 'No se pudo trasladar: ' . $e->getMessage(), [
        'resultado' => 'error', 'referencia_id' => $id,
    ]);
    flash('danger', 'No se pudo registrar el traslado: ' . $e->getMessage());
    redirigir($volver_form);
}
