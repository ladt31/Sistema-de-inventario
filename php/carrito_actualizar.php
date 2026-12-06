<?php
// ============================================================
// php/carrito_actualizar.php — Actualizar cantidades del carrito
// STOCK IMAGINARIO: solo actualiza la sesión, no toca el stock real.
// v10: las claves son "5" o "5u" (unidad suelta) y el stock se
// revisa en unidades sumando todas las líneas del mismo producto.
// v18: el límite es el stock EN EL ESTANTE menos lo que otros
// cajeros tienen apartado (reserva temporal en la pantalla de cobro).
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/inventario.php';

exigir_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cantidades']) && is_array($_POST['cantidades'])) {
    $pdo = conexion();
    $st  = $pdo->prepare('SELECT producto_nombre FROM producto WHERE producto_id = :id');
    $sesion = reserva_sesion_id();

    foreach ($_POST['cantidades'] as $clave => $cantidad) {
        $clave = (string) $clave;
        if (!carrito_leer_clave($clave) || !isset($_SESSION['carrito'][$clave])) {
            continue;
        }
        $cantidad = max(0, (int) $cantidad);

        if ($cantidad === 0) {
            unset($_SESSION['carrito'][$clave]);
            continue;
        }

        $item = $_SESSION['carrito'][$clave];
        $pid  = (int) $item['id'];
        $st->execute([':id' => $pid]);
        $prod = $st->fetch();
        if (!$prod) continue;

        // v18: disponible = estante menos lo que otros cajeros apartaron
        $vendible = reserva_disponible($pdo, $pid, $sesion);
        $uds      = max(1, (int) ($item['unidades'] ?? 1));
        $otras    = carrito_unidades_producto($pid, $clave);

        if ($otras + $cantidad * $uds > $vendible) {
            $almacen = inv_stock_almacen($pdo, $pid);
            flash('warning', 'No hay suficiente stock en el estante para "' . $item['nombre'] . '". '
                . 'Disponible: ' . $vendible . ' unidades'
                . ($almacen > 0 ? ' (en almacén hay ' . $almacen . ': trasládalas a un departamento para venderlas)' : '')
                . '. Se mantiene la cantidad anterior.');
            continue;
        }

        $_SESSION['carrito'][$clave]['cantidad'] = $cantidad;
    }

    flash('success', 'Carrito actualizado.');
}

redirigir('../index.php?vista=carrito');
