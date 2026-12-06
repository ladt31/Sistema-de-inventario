<?php
/**
 * php/lote_guardar.php  (v5)
 * Crea o edita una ASIGNACION (lote) de un medicamento.
 *   - Alta:    registra el lote EN EL ALMACEN y una ENTRADA de
 *              inventario (mercancia nueva: sube el stock total).
 *   - Edicion: actualiza los datos del lote; si cambia la cantidad
 *              registra un AJUSTE con el motivo indicado.
 * El lugar del lote (almacen o departamento) no se cambia aqui:
 * se mueve con un TRASLADO (php/lote_traslado.php), que no altera
 * el stock total. En ambos casos recalcula el stock del medicamento.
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
    flash('danger', 'Token de seguridad invalido. Recarga la pagina e intentalo de nuevo.');
    redirigir($volver);
}

$u = usuario_actual();

// ── Entradas ────────────────────────────────────────────────
$id           = isset($_POST['id']) && ctype_digit((string) $_POST['id']) ? (int) $_POST['id'] : 0;
$producto_id  = isset($_POST['producto_id']) && ctype_digit((string) $_POST['producto_id']) ? (int) $_POST['producto_id'] : 0;
$codigo       = limpiar($_POST['lote_codigo'] ?? '');
$venc         = limpiar($_POST['fecha_vencimiento'] ?? '');
$cantidad     = limpiar($_POST['cantidad'] ?? '');
$ubicacion    = limpiar($_POST['ubicacion'] ?? '');
$nota         = limpiar($_POST['lote_nota'] ?? '');
$motivo       = limpiar($_POST['motivo'] ?? '');
// La mercancia nueva entra al almacen; en edicion se conserva el lugar del lote
$departamento = 0;

$es_edicion  = $id > 0;
$volver_form = $es_edicion
    ? $volver . '&editar=' . $id
    : $volver . '&nuevo=1' . ($producto_id > 0 ? '&producto=' . $producto_id : '');

// ── Validaciones ────────────────────────────────────────────
$errores = [];
if ($codigo === '' || mb_strlen($codigo) > 50) {
    $errores[] = 'El codigo de lote es obligatorio (maximo 50 caracteres).';
}
if ($cantidad === '' || !ctype_digit($cantidad)) {
    $errores[] = 'La cantidad debe ser un entero mayor o igual a cero.';
}
if ($venc !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $venc)) {
    $errores[] = 'La fecha de vencimiento no tiene un formato valido.';
}
if (mb_strlen($ubicacion) > 100 || mb_strlen($nota) > 255) {
    $errores[] = 'La ubicacion o la nota superan el tamano permitido.';
}
if (!$es_edicion && $producto_id <= 0) {
    $errores[] = 'Debes seleccionar el medicamento al que pertenece el lote.';
}
// Entrada nueva: reglas de Gestión > Configuración (campos obligatorios y
// vencimiento mínimo)
if (!$es_edicion && preg_match('/^(\d{4}-\d{2}-\d{2})?$/', $venc)) {
    $errores = array_merge($errores, entrada_errores($venc, $ubicacion, $nota));
}
if (!empty($errores)) {
    foreach ($errores as $err) {
        flash('danger', $err);
    }
    redirigir($volver_form);
}
$cantidad = (int) $cantidad;

$pdo = conexion();
try {
    $pdo->beginTransaction();

    // Lote actual (en edicion el medicamento no se puede cambiar)
    $lote = null;
    if ($es_edicion) {
        $st = $pdo->prepare('SELECT * FROM producto_lote WHERE lote_id = :id FOR UPDATE');
        $st->execute([':id' => $id]);
        $lote = $st->fetch();
        if (!$lote) {
            throw new DomainException('La asignacion que intentas editar ya no existe.');
        }
        $producto_id  = (int) $lote['producto_id'];
        $departamento = (int) ($lote['departamento_id'] ?? 0);
    }

    // El medicamento debe existir (se bloquea su fila mientras se ajusta el stock)
    $st = $pdo->prepare('SELECT producto_nombre FROM producto WHERE producto_id = :p FOR UPDATE');
    $st->execute([':p' => $producto_id]);
    $producto_nombre = $st->fetchColumn();
    if ($producto_nombre === false) {
        throw new DomainException('El medicamento seleccionado no existe.');
    }

    // El departamento es opcional, pero si viene debe existir
    if ($departamento > 0) {
        $st = $pdo->prepare('SELECT 1 FROM departamentos WHERE departamento_id = :d');
        $st->execute([':d' => $departamento]);
        if (!$st->fetchColumn()) {
            throw new DomainException('El departamento seleccionado no existe.');
        }
    }

    // Codigo de lote unico para el mismo medicamento EN EL MISMO LUGAR
    // (un lote trasladado conserva su codigo en el departamento)
    $st = $pdo->prepare(
        'SELECT * FROM producto_lote
          WHERE producto_id = :p AND lote_codigo = :c AND lote_id <> :id
            AND COALESCE(departamento_id, 0) = :d
          LIMIT 1 FOR UPDATE'
    );
    $st->execute([':p' => $producto_id, ':c' => $codigo, ':id' => $id, ':d' => $departamento]);
    $existente = $st->fetch();
    if ($existente && $es_edicion) {
        throw new DomainException('"' . $producto_nombre . '" ya tiene un lote con el codigo "' . $codigo
            . '" en ' . ($departamento > 0 ? 'ese departamento' : 'el almacen') . '.');
    }
    // v12: una ENTRADA con un codigo que ya esta en el almacen es mas
    // mercancia del MISMO lote: se suma a el (el formulario lo autorrellena
    // con los datos del ultimo lote del medicamento). Debe tener el mismo
    // vencimiento y el lote no puede estar dado de baja.
    if ($existente && !$es_edicion) {
        if ((int) $existente['lote_activo'] !== 1) {
            throw new DomainException('El lote "' . $codigo . '" de "' . $producto_nombre . '" esta dado de baja. '
                . 'Reactivalo o usa otro codigo para la mercancia nueva.');
        }
        $venc_existente = (string) ($existente['fecha_vencimiento'] ?? '');
        if ($venc !== '' && $venc_existente !== '' && $venc !== $venc_existente) {
            throw new DomainException('El lote "' . $codigo . '" ya existe en el almacen y vence el '
                . date('d/m/Y', strtotime($venc_existente)) . '. Si la mercancia nueva vence en otra fecha, '
                . 'es otro lote: cambia el codigo.');
        }
    }

    $stock_antes = inv_stock_total($pdo, $producto_id);

    if ($es_edicion) {
        $pdo->prepare(
            'UPDATE producto_lote
                SET lote_codigo = :c, fecha_vencimiento = :v, cantidad_actual = :ca,
                    ubicacion = :ub, departamento_id = :d, lote_nota = :n
              WHERE lote_id = :id'
        )->execute([
            ':c'  => $codigo,
            ':v'  => $venc ?: null,
            ':ca' => $cantidad,
            ':ub' => $ubicacion ?: null,
            ':d'  => $departamento ?: null,
            ':n'  => $nota ?: null,
            ':id' => $id,
        ]);

        // Solo los lotes activos cuentan para el stock del medicamento
        $diferencia = $cantidad - (int) $lote['cantidad_actual'];
        if ($diferencia !== 0 && (int) $lote['lote_activo'] === 1) {
            inv_registrar_movimiento(
                $pdo, $producto_id, $id, 'AJUSTE',
                $diferencia, $stock_antes, $stock_antes + $diferencia,
                ($motivo !== '' ? $motivo : 'Ajuste de lote') . ' · lote ' . $codigo,
                (int) $u['id']
            );
        }
        $mensaje = 'Asignacion (lote ' . $codigo . ') de "' . $producto_nombre . '" actualizada.';
    } elseif ($existente) {
        // Se suma al lote existente del almacen
        $lote_id = (int) $existente['lote_id'];
        $pdo->prepare(
            'UPDATE producto_lote
                SET cantidad_inicial = cantidad_inicial + :c1, cantidad_actual = cantidad_actual + :c2,
                    fecha_vencimiento = COALESCE(fecha_vencimiento, :v),
                    ubicacion = COALESCE(:ub, ubicacion), lote_nota = COALESCE(:n, lote_nota)
              WHERE lote_id = :l'
        )->execute([
            ':c1' => $cantidad, ':c2' => $cantidad, ':v' => $venc ?: null,
            ':ub' => $ubicacion ?: null, ':n' => $nota ?: null, ':l' => $lote_id,
        ]);
        if ($cantidad > 0) {
            inv_registrar_movimiento(
                $pdo, $producto_id, $lote_id, 'ENTRADA',
                $cantidad, $stock_antes, $stock_antes + $cantidad,
                'Entrada al almacen (se sumo al lote existente) · lote ' . $codigo, (int) $u['id']
            );
        }
        $mensaje = 'Entrada registrada: se sumaron ' . $cantidad . ' unidad' . ($cantidad !== 1 ? 'es' : '')
                 . ' al lote ' . $codigo . ' de "' . $producto_nombre . '" en el almacen (ahora tiene '
                 . ((int) $existente['cantidad_actual'] + $cantidad) . ').';
    } else {
        $pdo->prepare(
            'INSERT INTO producto_lote
                (producto_id, lote_codigo, fecha_vencimiento, cantidad_inicial, cantidad_actual,
                 ubicacion, departamento_id, lote_nota, usuario_id)
             VALUES (:p, :c, :v, :ci, :ca, :ub, :d, :n, :u)'
        )->execute([
            ':p'  => $producto_id,
            ':c'  => $codigo,
            ':v'  => $venc ?: null,
            ':ci' => $cantidad,
            ':ca' => $cantidad,
            ':ub' => $ubicacion ?: null,
            ':d'  => $departamento ?: null,
            ':n'  => $nota ?: null,
            ':u'  => (int) $u['id'],
        ]);
        $nuevo_id = (int) $pdo->lastInsertId();

        if ($cantidad > 0) {
            inv_registrar_movimiento(
                $pdo, $producto_id, $nuevo_id, 'ENTRADA',
                $cantidad, $stock_antes, $stock_antes + $cantidad,
                'Entrada al almacen · lote ' . $codigo, (int) $u['id']
            );
        }
        $mensaje = 'Entrada registrada en el almacen: ' . $cantidad . ' unidad' . ($cantidad !== 1 ? 'es' : '')
                 . ' de "' . $producto_nombre . '" en el lote ' . $codigo
                 . '. Para pasarlas a un departamento usa "Trasladar".';
    }

    inv_sincronizar_producto($pdo, $producto_id);
    $pdo->commit();

    // v16: la entrada o el ajuste del lote queda en la bitácora
    aud_registrar('inventario', $es_edicion ? 'ajuste' : 'entrada', $mensaje, [
        'referencia_id' => $es_edicion ? $id : ($nuevo_id ?? $lote_id ?? null),
        'detalle'       => [
            'producto_id' => $producto_id,
            'lote_codigo' => $codigo,
            'cantidad'    => $cantidad,
            'vencimiento' => $venc ?: null,
            'ubicacion'   => $ubicacion ?: null,
            'nota'        => $nota ?: null,
            'motivo'      => $motivo ?: null,
        ],
    ]);

    flash('success', $mensaje);

} catch (DomainException $e) {
    // Regla de negocio incumplida: mensaje directo para el usuario
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    aud_registrar('inventario', $es_edicion ? 'ajuste' : 'entrada',
        'No se pudo guardar la asignación: ' . $e->getMessage(),
        ['resultado' => 'error', 'referencia_id' => $producto_id ?: null]);
    flash('danger', $e->getMessage());
    redirigir($volver_form);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    aud_registrar('inventario', $es_edicion ? 'ajuste' : 'entrada',
        'No se pudo guardar la asignación: ' . $e->getMessage(),
        ['resultado' => 'error', 'referencia_id' => $producto_id ?: null]);
    flash('danger', 'No se pudo guardar la asignacion: ' . $e->getMessage());
    redirigir($volver_form);
}

redirigir($volver . '&producto=' . $producto_id);
