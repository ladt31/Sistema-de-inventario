<?php
/**
 * php/lote_estado.php  (v5)
 * Cambios de estado de una ASIGNACION (lote). POST + CSRF.
 *   accion=baja      : retira el lote del inventario (vencido, danado...).
 *                      Sus unidades salen del stock con un movimiento BAJA.
 *                      Administradores y agregadores.
 *   accion=reactivar : vuelve a poner en uso un lote dado de baja.
 *                      Administradores y agregadores.
 *   (v18) Ya no existe accion=eliminar: un lote nunca se borra de la
 *   base; se da de baja con su motivo y queda en el historial.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';

exigir_login();

$volver = '../index.php?vista=asignaciones';

if (!puede_gestionar_usuarios() && !puede_agregar()) {
    flash('danger', 'No tienes permisos para gestionar asignaciones.');
    redirigir('../index.php?vista=inicio&acceso=denegado');
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirigir($volver);
}
if (!csrf_validar($_POST['csrf'] ?? null)) {
    flash('danger', 'Token de seguridad invalido.');
    redirigir($volver);
}

$u      = usuario_actual();
$accion = $_POST['accion'] ?? '';
$id     = isset($_POST['id']) && ctype_digit((string) $_POST['id']) ? (int) $_POST['id'] : 0;
$motivo = limpiar($_POST['motivo'] ?? '');

if ($accion === 'eliminar') {
    // v18: los lotes ya no se eliminan; se dan de baja con motivo.
    flash('warning', 'Los lotes ya no se eliminan: dalo de baja con su motivo y quedará en el historial.');
    redirigir($_SERVER['HTTP_REFERER'] ?? $volver);
}
if ($id <= 0 || !in_array($accion, ['baja', 'reactivar'], true)) {
    flash('warning', 'Solicitud invalida.');
    redirigir($volver);
}

$pdo = conexion();
try {
    $pdo->beginTransaction();

    $st = $pdo->prepare('SELECT * FROM producto_lote WHERE lote_id = :id FOR UPDATE');
    $st->execute([':id' => $id]);
    $lote = $st->fetch();
    if (!$lote) {
        throw new DomainException('La asignacion ya no existe.');
    }
    $producto_id = (int) $lote['producto_id'];
    $cantidad    = (int) $lote['cantidad_actual'];
    $stock_antes = inv_stock_total($pdo, $producto_id);

    // v16: nombre del medicamento para la bitacora
    $st_nombre = $pdo->prepare('SELECT producto_nombre FROM producto WHERE producto_id = :p');
    $st_nombre->execute([':p' => $producto_id]);
    $producto_nombre = (string) $st_nombre->fetchColumn();

    if ($accion === 'baja') {
        if ((int) $lote['lote_activo'] !== 1) {
            throw new DomainException('El lote ' . $lote['lote_codigo'] . ' ya estaba dado de baja.');
        }
        $pdo->prepare('UPDATE producto_lote SET lote_activo = 0 WHERE lote_id = :id')
            ->execute([':id' => $id]);
        if ($cantidad > 0) {
            inv_registrar_movimiento(
                $pdo, $producto_id, $id, 'BAJA',
                $cantidad, $stock_antes, $stock_antes - $cantidad,
                ($motivo !== '' ? $motivo : 'Baja de lote') . ' · lote ' . $lote['lote_codigo'],
                (int) $u['id']
            );
        }
        $mensaje = 'Lote ' . $lote['lote_codigo'] . ' dado de baja'
                 . ($cantidad > 0 ? ' (' . $cantidad . ' unidades retiradas del stock).' : '.');

    } elseif ($accion === 'reactivar') {
        if ((int) $lote['lote_activo'] === 1) {
            throw new DomainException('El lote ' . $lote['lote_codigo'] . ' ya esta activo.');
        }
        $pdo->prepare('UPDATE producto_lote SET lote_activo = 1 WHERE lote_id = :id')
            ->execute([':id' => $id]);
        if ($cantidad > 0) {
            inv_registrar_movimiento(
                $pdo, $producto_id, $id, 'ENTRADA',
                $cantidad, $stock_antes, $stock_antes + $cantidad,
                'Reactivacion de lote · lote ' . $lote['lote_codigo'], (int) $u['id']
            );
        }
        $mensaje = 'Lote ' . $lote['lote_codigo'] . ' reactivado.';

    }

    inv_sincronizar_producto($pdo, $producto_id);
    $pdo->commit();

    // v16: la baja o reactivacion del lote queda en la bitacora
    aud_registrar('inventario', $accion === 'baja' ? 'baja' : 'reactivar',
        $mensaje . ' · «' . $producto_nombre . '» lote ' . $lote['lote_codigo'], [
            'referencia_id' => $id,
            'detalle'       => [
                'producto_id' => $producto_id,
                'lote_codigo' => $lote['lote_codigo'],
                'cantidad'    => $cantidad,
                'accion'      => $accion,
                'motivo'      => $motivo ?: null,
            ],
        ]);

    flash('success', $mensaje);

} catch (DomainException $e) {
    // Regla de negocio incumplida: mensaje directo para el usuario
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    flash('warning', $e->getMessage());
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    flash('danger', 'No se pudo completar la operacion: ' . $e->getMessage());
}

$redir = $_SERVER['HTTP_REFERER'] ?? $volver;
redirigir($redir);
