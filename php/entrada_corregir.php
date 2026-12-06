<?php
/**
 * php/entrada_corregir.php
 * CORRIGE una entrada de mercancía ya registrada (vista Historial de entradas).
 *
 *   id          movimiento ENTRADA que se corrige
 *   cantidad    cantidad recibida correcta
 *   lote_codigo, fecha_vencimiento, lote_nota   datos correctos del lote
 *   motivo      obligatorio (5 a 150 caracteres)
 *
 * Reglas:
 *   - La cantidad no puede bajar de lo que ya salió del lote (vendido,
 *     trasladado o ajustado): el lote nunca queda en negativo.
 *   - Lote dado de baja: solo se corrigen código, vencimiento y nota.
 *   - El código sigue siendo único para el medicamento en ese lugar.
 *   - Se aplican las reglas de Gestión > Configuración (vencimiento
 *     mínimo, campos obligatorios).
 *   - Se guarda una fila en entrada_correccion (antes / después) y, si
 *     cambia la cantidad, un AJUSTE en movimiento_inventario.
 * Acceso: administradores y agregadores. POST + CSRF.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';

exigir_login();
$volver = '../index.php?vista=entradas';

// v18: una entrada solo se puede corregir durante un plazo prudente
// (7 días). Después el ajuste ya no tiene sentido contable: cualquier
// diferencia se resuelve con bajas/ajustes nuevos, que también quedan
// en el historial.
if (!defined('ENTRADA_CORRECCION_DIAS')) {
    define('ENTRADA_CORRECCION_DIAS', 7);
}

if (!puede_gestionar_usuarios() && !puede_agregar()) {
    flash('danger', 'No tienes permisos para corregir entradas.');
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
$cant_txt = trim((string) ($_POST['cantidad'] ?? ''));
$codigo   = limpiar((string) ($_POST['lote_codigo'] ?? ''));
$venc     = limpiar((string) ($_POST['fecha_vencimiento'] ?? ''));
$nota     = limpiar((string) ($_POST['lote_nota'] ?? ''));
$motivo   = limpiar((string) ($_POST['motivo'] ?? ''));

$volver_form = $volver . '&corregir=' . $id . '#form-correccion';
$fallar = function (string $mensaje) use ($volver_form, $cant_txt, $codigo, $venc, $nota, $motivo): void {
    $_SESSION['entrada_form'] = ['cantidad' => $cant_txt, 'codigo' => $codigo, 'venc' => $venc, 'nota' => $nota, 'motivo' => $motivo];
    flash('danger', $mensaje);
    redirigir($volver_form);
};

// ── Validaciones de formato ─────────────────────────────────
if ($id <= 0) {
    flash('warning', 'Elige la entrada que quieres corregir.');
    redirigir($volver);
}
$errores = [];
if ($cant_txt === '' || !ctype_digit($cant_txt)) {
    $errores[] = 'La cantidad debe ser un número entero mayor o igual a cero.';
}
if ($codigo === '' || mb_strlen($codigo) > 50) {
    $errores[] = 'El código de lote es obligatorio (máximo 50 caracteres).';
}
if ($venc !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $venc)) {
    $errores[] = 'La fecha de vencimiento no tiene un formato válido.';
}
if (mb_strlen($nota) > 255) {
    $errores[] = 'La nota no puede pasar de 255 caracteres.';
}
if (mb_strlen($motivo) < 5 || mb_strlen($motivo) > 150) {
    $errores[] = 'Escribe el motivo de la corrección (de 5 a 150 caracteres).';
}
if ($errores) {
    $fallar(implode(' ', $errores));
}
$nueva = (int) $cant_txt;
$u     = usuario_actual();
$pdo   = conexion();

try {
    $pdo->beginTransaction();

    $st = $pdo->prepare("SELECT * FROM movimiento_inventario
                          WHERE movimiento_id = :id AND tipo_movimiento = 'ENTRADA' AND lote_id IS NOT NULL
                          FOR UPDATE");
    $st->execute([':id' => $id]);
    $mov = $st->fetch();
    if (!$mov) {
        throw new DomainException('Esa entrada no existe o no se puede corregir.');
    }
    // v18: plazo máximo para corregir (contablemente, pasado ese tiempo
    // el ajuste se hace con bajas o entradas nuevas)
    $dias_entrada = (int) floor((time() - strtotime((string) $mov['fecha_movimiento'])) / 86400);
    if ($dias_entrada > ENTRADA_CORRECCION_DIAS) {
        throw new DomainException('Esta entrada es del ' . date('d/m/Y', strtotime((string) $mov['fecha_movimiento']))
            . ' (hace ' . $dias_entrada . ' días): ya pasó el plazo de ' . ENTRADA_CORRECCION_DIAS . ' días para corregirla. '
            . 'Cualquier ajuste ahora debe hacerse como baja o entrada nueva, con su motivo.');
    }
    $st = $pdo->prepare('SELECT * FROM producto_lote WHERE lote_id = :l FOR UPDATE');
    $st->execute([':l' => $mov['lote_id']]);
    $lote = $st->fetch();
    if (!$lote) {
        throw new DomainException('El lote de esta entrada ya no existe.');
    }

    // Cantidad que hoy figura para la entrada (la de su última corrección)
    $st = $pdo->prepare('SELECT cantidad_despues FROM entrada_correccion WHERE movimiento_id = :id
                          ORDER BY correccion_id DESC LIMIT 1');
    $st->execute([':id' => $id]);
    $ultima  = $st->fetchColumn();
    $vigente = $ultima === false ? (int) $mov['cantidad'] : (int) $ultima;
    $dif     = $nueva - $vigente;

    if ($dif !== 0 && (int) $lote['lote_activo'] !== 1) {
        throw new DomainException('El lote está dado de baja: reactívalo antes de corregir la cantidad.');
    }
    if ((int) $lote['cantidad_actual'] + $dif < 0) {
        $minimo = $vigente - (int) $lote['cantidad_actual'];
        throw new DomainException('Ya salieron ' . $minimo . ' unidades de este lote (vendidas, trasladadas o ajustadas): '
            . 'la cantidad recibida no puede ser menor que ' . $minimo . '.');
    }

    // Código único para el medicamento en el mismo lugar. v18: no
    // cuentan como conflicto los lotes inactivos o agotados (legado de
    // traslados, ajustes o departamentos deshabilitados): bloquearlos
    // dejaría esas entradas sin poder corregirse nunca.
    $lugar = (int) ($lote['departamento_id'] ?? 0);
    $st = $pdo->prepare('SELECT 1 FROM producto_lote WHERE producto_id = :p AND lote_codigo = :c
                          AND lote_id <> :l AND COALESCE(departamento_id, 0) = :d
                          AND lote_activo = 1 AND cantidad_actual > 0');
    $st->execute([':p' => $lote['producto_id'], ':c' => $codigo, ':l' => $lote['lote_id'], ':d' => $lugar]);
    if ($st->fetchColumn()) {
        throw new DomainException('Este medicamento ya tiene otro lote ACTIVO con el código "' . $codigo . '" en '
            . ($lugar ? 'ese departamento' : 'el almacén') . '. Cambia el código de este lote o da de baja/ajusta el otro primero.');
    }

    // Reglas de Configuración (la ubicación no se corrige aquí: se usa la del lote)
    $reglas_err = entrada_errores($venc, (string) $lote['ubicacion'], $nota);
    if ($reglas_err) {
        throw new DomainException(implode(' ', $reglas_err));
    }

    $antes = ['codigo' => (string) $lote['lote_codigo'], 'venc' => $lote['fecha_vencimiento'] ?: null,
              'nota' => (string) $lote['lote_nota']];
    if ($dif === 0 && $codigo === $antes['codigo'] && ($venc ?: null) === $antes['venc'] && $nota === $antes['nota']) {
        throw new DomainException('No cambiaste nada: la entrada ya tiene esos datos.');
    }

    $stock_antes = inv_stock_total($pdo, (int) $lote['producto_id']);
    $pdo->prepare(
        'UPDATE producto_lote
            SET lote_codigo = :c, fecha_vencimiento = :v, lote_nota = :n,
                cantidad_actual = cantidad_actual + :d1,
                cantidad_inicial = GREATEST(cantidad_inicial + :d2, 0)
          WHERE lote_id = :l'
    )->execute([':c' => $codigo, ':v' => $venc ?: null, ':n' => $nota ?: null,
                ':d1' => $dif, ':d2' => $dif, ':l' => $lote['lote_id']]);

    if ($dif !== 0) {
        inv_registrar_movimiento(
            $pdo, (int) $lote['producto_id'], (int) $lote['lote_id'], 'AJUSTE',
            $dif, $stock_antes, $stock_antes + $dif,
            'Corrección de entrada #' . $id . ': ' . $motivo . ' · lote ' . $codigo, (int) $u['id']
        );
    }

    $pdo->prepare(
        'INSERT INTO entrada_correccion
            (movimiento_id, lote_id, cantidad_antes, cantidad_despues, lote_antes, lote_despues,
             venc_antes, venc_despues, nota_antes, nota_despues, motivo, usuario_id)
         VALUES (:m, :l, :ca, :cd, :la, :ld, :va, :vd, :na, :nd, :mo, :u)'
    )->execute([
        ':m' => $id, ':l' => $lote['lote_id'], ':ca' => $vigente, ':cd' => $nueva,
        ':la' => $antes['codigo'], ':ld' => $codigo, ':va' => $antes['venc'], ':vd' => $venc ?: null,
        ':na' => $antes['nota'] ?: null, ':nd' => $nota ?: null, ':mo' => $motivo, ':u' => (int) $u['id'],
    ]);

    // v18: el aviso dice exactamente qué cambió (valor anterior → actual);
    // el detalle completo queda en entrada_correccion y en la bitácora.
    $cambios_txt = [];
    if ($dif !== 0) {
        $cambios_txt[] = 'cantidad ' . $vigente . ' → ' . $nueva;
    }
    if ($codigo !== $antes['codigo']) {
        $cambios_txt[] = 'lote «' . $antes['codigo'] . '» → «' . $codigo . '»';
    }
    if (($venc ?: null) !== $antes['venc']) {
        $cambios_txt[] = 'vencimiento ' . ($antes['venc'] ? date('d/m/Y', strtotime($antes['venc'])) : 'sin fecha')
                       . ' → ' . ($venc ? date('d/m/Y', strtotime($venc)) : 'sin fecha');
    }
    if ($nota !== $antes['nota']) {
        $cambios_txt[] = 'nota actualizada';
    }

    inv_sincronizar_producto($pdo, (int) $lote['producto_id']);
    $pdo->commit();

    aud_registrar('inventario', 'correccion',
        'Entrada corregida en el lote ' . $codigo . ': ' . implode(' · ', $cambios_txt)
        . ($motivo !== '' ? ' · Motivo: ' . $motivo : ''),
        [
            'referencia_id' => (int) $lote['producto_id'],
            'detalle'       => [
                'movimiento_id' => $id,
                'antes'         => ['cantidad' => $vigente, 'lote' => $antes['codigo'], 'venc' => $antes['venc'], 'nota' => $antes['nota']],
                'despues'       => ['cantidad' => $nueva, 'lote' => $codigo, 'venc' => $venc ?: null, 'nota' => $nota ?: null],
            ],
        ]);

    flash('success', 'Entrada corregida: ' . implode(' · ', $cambios_txt)
        . '. El valor anterior y el actual quedaron en el historial.');
    redirigir($volver . '&producto=' . (int) $lote['producto_id']);

} catch (DomainException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $fallar($e->getMessage());
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $fallar('No se pudo guardar la corrección: ' . $e->getMessage());
}
