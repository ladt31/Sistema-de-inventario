<?php
// ============================================================
// php/carrito_eliminar.php — Eliminar producto del carrito
// STOCK IMAGINARIO: solo quita de la sesión, no toca el stock real.
// El stock real solo se descuenta al COMPRAR.
// v18: al quitar líneas o vaciar, se suelta la reserva temporal que
// esa sesión tenía en la pantalla de cobro.
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/inventario.php';

exigir_login();

// ── Eliminar un solo producto ──────────────────────────────
if (isset($_GET['id'])) {
    // v10: la clave puede ser "5" o "5u" (unidad suelta)
    $clave_ok = carrito_leer_clave($_GET['id']);
    $id = $clave_ok ? (string) $_GET['id'] : '';

    if (isset($_SESSION['carrito'][$id])) {
        // v18: suelta la reserva de ese medicamento (si se apartó al cobrar)
        reserva_liberar(conexion(), reserva_sesion_id(), (int) $clave_ok[0]);
        unset($_SESSION['carrito'][$id]);
        flash('success', 'Producto removido del carrito.');
    }
}

// ── Vaciar todo el carrito ─────────────────────────────────
if (isset($_GET['vaciar']) && $_GET['vaciar'] == 1) {
    // v18: suelta todas las reservas de esta sesión
    reserva_liberar(conexion(), reserva_sesion_id());
    unset($_SESSION['carrito']);
    flash('success', 'Carrito vaciado correctamente.');
}

// Si el carrito quedó vacío, borrar también el guardado en BD
// (si no, el carrito viejo volvería en el próximo inicio de sesión)
if (empty($_SESSION['carrito']) && ($u = usuario_actual())) {
    eliminar_carrito_pendiente((int) $u['id']);
}

$redir = $_SERVER['HTTP_REFERER'] ?? '../index.php?vista=carrito';
redirigir($redir);
