<?php
// ============================================================
// logout.php — Farmacia
// Cierre de sesión del usuario
// ============================================================

// Carga la sesión (con los mismos parámetros de cookie que el resto
// de la app) y las funciones de autenticación.
require_once __DIR__ . '/../config/auth.php';

// v16: dejar constancia del cierre ANTES de destruir la sesión
// (aud_registrar toma el usuario y la IP de la sesión/requests actuales).
$u_actual = usuario_actual();
aud_registrar('sesion', 'cerrar_sesion',
    'Cierre de sesión: @' . ($u_actual['login'] ?? 'desconocido'));

// Guarda el carrito pendiente (o borra el viejo si está vacío),
// vacía la sesión, borra la cookie y destruye la sesión.
cerrar_sesion();

// Redirigir al login
header('Location: login.php?sesion=cerrada');
exit;
