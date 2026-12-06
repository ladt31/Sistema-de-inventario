<?php
// ============================================================
// php/carrito_agregar.php — Agregar producto al carrito
// v10: el precio de la línea ya trae el IVA del producto, y un
// producto por paquete puede entrar como "paquete" (clave "5") o
// como "unidad suelta" (clave "5u"). El stock se cuenta en unidades.
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/inventario.php';

exigir_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirigir('../index.php?vista=productos');
}

$producto_id = isset($_POST['producto_id']) ? (int) $_POST['producto_id'] : 0;
$cantidad    = isset($_POST['cantidad']) ? (int) $_POST['cantidad'] : 1;
$modo_post   = (string) ($_POST['modo'] ?? '');

if ($producto_id > 0 && $cantidad > 0) {
    $pdo = conexion();

    $stmt = $pdo->prepare('SELECT * FROM producto WHERE producto_id = :id');
    $stmt->execute([':id' => $producto_id]);
    $prod = $stmt->fetch();

    if (!$prod) {
        flash('danger', 'El producto no existe.');
    } elseif ((int) ($prod['producto_activo'] ?? 1) !== 1) {
        // v14: un medicamento desactivado no se puede vender
        flash('warning', 'Ese medicamento está desactivado y no se puede vender.');
    } else {
        $modos = producto_modos_venta($prod);
        // Sin modo (o uno que ya no aplica): la forma principal del producto
        $modo  = isset($modos[$modo_post]) ? $modo_post : array_key_first($modos);
        $m     = $modos[$modo];
        $clave = carrito_clave($producto_id, $modo);

        // v18: disponible = estante menos lo que otros cajeros apartaron;
        // lo del almacén no se puede vender sin trasladarlo.
        $vendible     = reserva_disponible($pdo, $producto_id, reserva_sesion_id());
        $cant_actual  = (int) ($_SESSION['carrito'][$clave]['cantidad'] ?? 0);
        $nueva        = $cant_actual + $cantidad;
        $otras_lineas = carrito_unidades_producto($producto_id, $clave);
        $necesarias   = $otras_lineas + $nueva * (int) $m['unidades'];

        if ($necesarias > $vendible) {
            $almacen = inv_stock_almacen($pdo, $producto_id);
            flash('warning', 'No hay suficiente stock en el estante. Disponible: ' . $vendible . ' unidades'
                . ($almacen > 0 ? ' (en almacén hay ' . $almacen . ': trasládalas a un departamento para venderlas)' : '')
                . ($otras_lineas > 0 ? ' · ya tienes ' . $otras_lineas . ' en el carrito' : '') . '.');
        } else {
            if (!isset($_SESSION['carrito'])) {
                $_SESSION['carrito'] = [];
            }
            $nombre = $prod['producto_nombre'] . ($m['etiqueta'] !== '' ? ' · ' . $m['etiqueta'] : '');
            $_SESSION['carrito'][$clave] = [
                'id'        => $producto_id,
                'nombre'    => $nombre,
                'precio'    => (float) $m['final'],     // con IVA: es lo que paga el cliente
                'base'      => (float) $m['base'],      // sin IVA
                'iva_pct'   => (float) $m['iva_pct'],
                'modo'      => $modo,
                'unidades'  => (int) $m['unidades'],    // unidades de inventario por cada 1
                'precio_bs' => 0.0,
                'cantidad'  => $nueva,
            ];
            flash('success', 'Producto agregado al carrito.');
        }
    }
}

$redir = $_SERVER['HTTP_REFERER'] ?? '../index.php?vista=productos';
redirigir($redir);
