<?php
// ============================================================
// php/tasa_guardar.php  (v5)
// Acciones del modulo de TASACION y unico punto que modifica la
// tasa de cambio. Solo administradores.
//   accion=manual : fija la tasa del dia escrita por el admin (POST)
//   accion=bcv    : trae la tasa oficial del BCV ahora (POST o GET)
//   accion=modo   : cambia entre modo manual y automatico (POST)
//
// El boton "Actualizar" de la tarjeta de tasa del carrito usa el
// mismo accion=bcv por GET y vuelve a la pantalla de origen.
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';

exigir_login();

$volver = '../index.php?vista=tasacion';

if (!puede_gestionar_usuarios()) {
    flash('danger', 'Solo un administrador puede modificar la tasa de cambio.');
    redirigir('../index.php?vista=inicio&acceso=denegado');
}

$u       = usuario_actual();
$accion  = $_POST['accion'] ?? $_GET['accion'] ?? '';
$por_get = $_SERVER['REQUEST_METHOD'] === 'GET';

// Desde el carrito: el mismo accion=bcv, pero volviendo a la pantalla de origen
if ($por_get) {
    if ($accion !== 'bcv') {
        redirigir($volver);
    }
    $volver = $_SERVER['HTTP_REFERER'] ?? '../index.php?vista=carrito';
} elseif (!csrf_validar($_POST['csrf'] ?? null)) {
    flash('danger', 'Token de seguridad invalido. Recarga la pagina e intentalo de nuevo.');
    redirigir($volver);
}

switch ($accion) {

    // ── Tasa del dia escrita a mano ──────────────────────────
    case 'manual':
        $valor = str_replace(',', '.', limpiar($_POST['tasa'] ?? ''));
        $nota  = limpiar($_POST['nota'] ?? '');

        if (!preg_match('/^\d{1,8}(\.\d{1,4})?$/', $valor) || (float) $valor <= 0) {
            flash('danger', 'La tasa debe ser un numero mayor que cero (hasta 4 decimales).');
            redirigir($volver);
        }

        fijar_tasa_cambio((float) $valor, 'Manual', $nota, (int) $u['id']);
        // Una tasa escrita a mano no debe ser reemplazada por el BCV
        guardar_config('tasa_cambio_modo', 'manual');

        aud_registrar('tasacion', 'cambio_tasa',
            'Tasa del dia fijada manualmente en Bs. ' . number_format((float) $valor, 2, ',', '.') . ' por dolar.',
            ['detalle' => ['valor' => (float) $valor, 'nota' => $nota ?: null]]);

        flash('success', 'Tasa del dia fijada en Bs. ' . number_format((float) $valor, 2, ',', '.') . ' por dolar.');
        break;

    // ── Traer la tasa oficial del BCV ────────────────────────
    case 'bcv':
        $nueva = actualizar_tasa_cambio_bcv();
        if ($nueva !== null) {
            aud_registrar('tasacion', 'cambio_tasa',
                'Tasa actualizada desde el BCV: Bs. ' . number_format($nueva, 2, ',', '.') . ' por dolar.',
                ['detalle' => ['valor' => $nueva, 'origen' => 'BCV']]);
            flash('success', 'Tasa actualizada desde el BCV: Bs. ' . number_format($nueva, 2, ',', '.'));
        } else {
            aud_registrar('tasacion', 'cambio_tasa',
                'No se pudo actualizar la tasa desde el BCV; se conserva la guardada.',
                ['resultado' => 'error']);
            flash('danger', 'No se pudo conectar con el BCV. Se conserva la ultima tasa guardada (Bs. '
                . number_format(obtener_tasa_cambio_global(), 2, ',', '.') . ').');
        }
        break;

    // ── Modo manual / automatico ─────────────────────────────
    case 'modo':
        $modo = ($_POST['modo'] ?? '') === 'auto' ? 'auto' : 'manual';
        guardar_config('tasa_cambio_modo', $modo);
        aud_registrar('tasacion', 'cambio_config',
            'Modo de tasa de cambio cambiado a ' . strtoupper($modo) . '.');
        flash('success', $modo === 'auto'
            ? 'Modo automatico activado: la tasa se refresca desde el BCV cada 12 horas.'
            : 'Modo manual activado: la tasa solo cambia cuando un administrador la fija.');
        break;

    default:
        flash('warning', 'Accion no reconocida.');
}

redirigir($volver);
