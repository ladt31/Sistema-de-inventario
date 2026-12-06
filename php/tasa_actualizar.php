<?php
// ============================================================
// php/tasa_actualizar.php
// Refresca manualmente la tasa de cambio desde el BCV (API pública)
// y vuelve a la página anterior con un mensaje flash.
//
// v5: la tasa solo la modifican los administradores (módulo de
// Tasación). Cualquier otro rol es rechazado.
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';

exigir_login();

$redir = $_SERVER['HTTP_REFERER'] ?? '../index.php?vista=carrito';

if (!puede_gestionar_usuarios()) {
    flash('danger', 'Solo un administrador puede modificar la tasa de cambio.');
    redirigir($redir);
}

$nueva = actualizar_tasa_cambio_bcv();

if ($nueva !== null) {
    flash('success', 'Tasa actualizada desde el BCV: Bs. '
        . number_format($nueva, 2, ',', '.'));
} else {
    flash('danger', 'No se pudo conectar con el BCV. Se conserva la última tasa guardada ('
        . 'Bs. ' . number_format(obtener_tasa_cambio_global(), 2, ',', '.') . ').');
}

redirigir($redir);
