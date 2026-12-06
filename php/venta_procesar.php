<?php
// ============================================================
// php/venta_procesar.php — Procesar venta (checkout)
// STOCK IMAGINARIO: Aquí ES donde se descuenta el stock real de la BD.
// Se verifica stock suficiente, se descuenta y se registra la venta.
//
// v5:
//   - La tasa de cambio se toma del SERVIDOR (módulo de Tasación),
//     nunca del formulario: el cliente no puede alterarla.
//   - Se registra el método de pago, la referencia y el cliente.
//   - El stock se descuenta de las ASIGNACIONES (lotes) en orden
//     FEFO: primero el lote que vence antes.
//   - Al terminar se ofrece imprimir el ticket de la venta.
//
// v6:
//   - Pagos mixtos: la venta se cobra con uno o varios métodos y
//     cada uno lleva su monto (tabla venta_pago).
//   - Vuelto: si lo recibido en efectivo supera el total, la
//     diferencia se devuelve y la autoriza un administrador con
//     su clave.
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';

exigir_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirigir('../index.php?vista=carrito');
}

if (!csrf_validar($_POST['csrf'] ?? null)) {
    flash('danger', 'Token de seguridad inválido. Recarga la página e inténtalo de nuevo.');
    redirigir('../index.php?vista=pago');
}

if (empty($_SESSION['carrito'])) {
    flash('warning', 'El carrito está vacío.');
    redirigir('../index.php?vista=carrito');
}

// ── Tasa del día: autoritativa desde el servidor ────────────
$tasa_cambio = obtener_tasa_cambio_global();
if ($tasa_cambio <= 0) $tasa_cambio = 1.0;

// ── Totales de la venta ─────────────────────────────────────
$total_usd = 0.0;
foreach ($_SESSION['carrito'] as $item) {
    $total_usd += $item['precio'] * $item['cantidad'];
}
$total_bs = $total_usd * $tasa_cambio;

$u = usuario_actual();

// ── Datos del cliente ───────────────────────────────────────
$texto = fn($v, int $max) => is_string($v) ? mb_substr(limpiar($v), 0, $max) : '';

// v6: son obligatorios, salvo que el cajero marque "Factura genérica"
$cliente_generico = !empty($_POST['cliente_generico']);
$cliente_nom = $cliente_generico ? '' : $texto($_POST['cliente_nombre'] ?? '', 120);
$cliente_doc = $cliente_generico ? '' : $texto($_POST['cliente_documento'] ?? '', 30);

// ── v6: pagos (uno o varios métodos, cada uno con su monto) ─
$f_metodo = (array) ($_POST['pago_metodo'] ?? []);
$f_monto  = (array) ($_POST['pago_monto'] ?? []);
$f_ref    = (array) ($_POST['pago_referencia'] ?? []);

$vuelto_metodo = $texto($_POST['vuelto_metodo'] ?? '', 30);
$vuelto_ref    = $texto($_POST['vuelto_referencia'] ?? '', 60);
$admin_usuario = $texto($_POST['admin_usuario'] ?? '', 20);
$admin_clave   = is_string($_POST['admin_clave'] ?? null) ? $_POST['admin_clave'] : '';

// Lo escrito (menos la clave) vuelve a la pantalla de cobro si hay que corregir algo
$borrador = [
    'pagos'             => [],
    'vuelto_metodo'     => $vuelto_metodo,
    'vuelto_referencia' => $vuelto_ref,
    'admin_usuario'     => $admin_usuario,
    'cliente_generico'  => $cliente_generico,
    'cliente_nombre'    => $cliente_nom,
    'cliente_documento' => $cliente_doc,
];
foreach (array_slice(array_keys($f_metodo), 0, 8) as $i) {
    $borrador['pagos'][] = [
        'metodo'     => $texto($f_metodo[$i], 30),
        'monto'      => leer_monto($f_monto[$i] ?? ''),
        'referencia' => $texto($f_ref[$i] ?? '', 60),
    ];
}
$corregir = function (string $mensaje, string $tipo = 'warning') use (&$borrador): void {
    $_SESSION['pago_borrador'] = $borrador;
    flash($tipo, $mensaje);
    redirigir('../index.php?vista=pago');
};

if (!$cliente_generico) {
    if ($cliente_doc === '' && $cliente_nom === '') {
        $corregir('Escribe la cédula o RIF y el nombre del cliente, o marca "Factura genérica".');
    }
    $documento = normalizar_documento($cliente_doc);
    if ($documento === null) {
        $corregir('La cédula o RIF del cliente no es válido. Ejemplos: V-12345678 o J-12345678-9.');
    }
    // v13: con dígito verificador es un RIF (persona natural o jurídica). Si el
    // dígito no cuadra con el cálculo del SENIAT la venta NO se bloquea: en la
    // pantalla de cobro ya se mostró el aviso.
    if (preg_match('/^[VEJPGC]-\d{8}-\d$/', $documento)) {
        $rif_cliente = validar_rif($documento);
        if (!$rif_cliente['ok']) {
            $corregir('RIF del cliente: ' . $rif_cliente['mensaje']);
        }
    }
    if (mb_strlen($cliente_nom) < 3) {
        $corregir('Escribe el nombre del cliente o marca "Factura genérica".');
    }
    $cliente_doc = $documento;
}

$pagos       = [];
$pagado_bs   = 0.0;   // todo lo recibido, llevado a bolívares
$efectivo_bs = 0.0;   // la parte recibida en efectivo
foreach ($borrador['pagos'] as $fila) {
    if ($fila['metodo'] === '' && $fila['monto'] <= 0) {
        continue;   // fila que quedó en blanco
    }
    if (!isset(metodos_pago()[$fila['metodo']])) {
        $corregir('Selecciona el método de cada forma de pago agregada.');
    }
    // Solo las formas de pago activas en Gestión > Configuración
    if (!isset(metodos_pago_activos()[$fila['metodo']])) {
        $corregir('La farmacia no acepta "' . metodo_pago_etiqueta($fila['metodo']) . '" por ahora. Usa otra forma de pago.');
    }
    // Cada forma de pago una sola vez: si se cobra en dos partes, se suma el monto
    if (in_array($fila['metodo'], array_column($pagos, 'metodo'), true)) {
        $corregir('"' . metodo_pago_etiqueta($fila['metodo']) . '" aparece dos veces: deja una sola línea con el monto total.');
    }
    if ($fila['monto'] <= 0) {
        $corregir('Escribe el monto de "' . metodo_pago_etiqueta($fila['metodo']) . '".');
    }
    // Referencia obligatoria con formato válido y no usada en otra venta
    if (metodo_pago_lleva_referencia($fila['metodo'])) {
        $error_ref = referencia_error($fila['metodo'], $fila['referencia']);
        if ($error_ref !== null) {
            $corregir($error_ref);
        }
        $venta_ref = referencia_usada($fila['metodo'], $fila['referencia']);
        if ($venta_ref !== null) {
            $corregir('La referencia ' . $fila['referencia'] . ' de ' . metodo_pago_etiqueta($fila['metodo'])
                . ' ya se registró en la venta ' . $venta_ref . '. Revisa el número.');
        }
    }
    $moneda   = metodo_pago_moneda($fila['metodo']);
    $monto_bs = $moneda === 'USD' ? $fila['monto'] * $tasa_cambio : $fila['monto'];
    $pagos[]  = [
        'metodo'     => $fila['metodo'],
        'moneda'     => $moneda,
        'monto'      => $fila['monto'],
        'monto_usd'  => round($moneda === 'USD' ? $fila['monto'] : $fila['monto'] / $tasa_cambio, 2),
        'referencia' => metodo_pago_lleva_referencia($fila['metodo']) ? $fila['referencia'] : '',
    ];
    $pagado_bs += $monto_bs;
    if (metodo_pago_es_efectivo($fila['metodo'])) {
        $efectivo_bs += $monto_bs;
    }
}
if (!$pagos) {
    $corregir('Selecciona el método de pago antes de procesar la venta.');
}

// La diferencia se mide en bolívares (la unidad más fina):
// negativa = falta por pagar · positiva = vuelto.
// Menos de medio centavo de dólar es redondeo entre monedas, no vuelto.
$diferencia_bs = round($pagado_bs - round($total_bs, 2), 2);
if (abs($diferencia_bs) <= pago_tolerancia_bs($tasa_cambio)) {
    $diferencia_bs = 0.0;
}
if ($diferencia_bs < 0) {
    $corregir(
        'Falta por pagar ' . moneda_bs(-$diferencia_bs) . ' (' . moneda(-$diferencia_bs / $tasa_cambio) . '). '
        . 'Completa el monto o agrega otro método de pago.'
    );
}

// ── v6: vuelto (devolución). Solo el efectivo lo genera y lo
//    debe autorizar un administrador con su clave ─────────────
$vuelto_usd     = 0.0;
$vuelto_monto   = null;
$autorizado_por = null;
if ($diferencia_bs > 0) {
    if ($efectivo_bs <= 0) {
        $corregir('El pago supera el total y no hay efectivo. Solo el efectivo genera vuelto: ajusta los montos.');
    }
    if ($diferencia_bs > round($efectivo_bs, 2)) {
        $corregir('El vuelto no puede ser mayor que el efectivo recibido. Revisa los montos.');
    }
    if (!isset(metodos_vuelto()[$vuelto_metodo])) {
        $corregir('Indica cómo se entrega el vuelto al cliente.');
    }
    $vuelto_usd   = round($diferencia_bs / $tasa_cambio, 2);
    $vuelto_monto = metodo_pago_moneda($vuelto_metodo) === 'USD' ? $vuelto_usd : $diferencia_bs;
    if ($vuelto_monto <= 0) {
        $corregir('El vuelto es menor a un centavo de dólar: entrégalo en bolívares.');
    }
    // Referencia del vuelto: solo si su forma de pago la lleva (opcional, pero con formato)
    if (!metodo_pago_lleva_referencia($vuelto_metodo)) {
        $vuelto_ref = '';
    } elseif ($vuelto_ref !== '' && referencia_error($vuelto_metodo, $vuelto_ref) !== null) {
        $corregir('La referencia del vuelto en ' . metodo_pago_etiqueta($vuelto_metodo) . ' no es válida: '
            . referencia_regla($vuelto_metodo)['texto'] . '.');
    }

    if (autorizacion_bloqueada((int) $u['id'])) {
        $corregir(
            'Demasiados intentos de autorización fallidos. Espera ' . LOGIN_BLOCK_MINUTES
            . ' minutos o cobra el monto exacto.', 'danger'
        );
    }
    $admin = autorizar_admin($admin_usuario, $admin_clave);
    registrar_intento_autorizacion((int) $u['id'], $admin_usuario, $admin !== null);
    if (!$admin) {
        $corregir(
            'El vuelto de ' . monto_moneda($vuelto_monto, metodo_pago_moneda($vuelto_metodo))
            . ' necesita la autorización de un administrador: el usuario o la clave no son válidos.', 'danger'
        );
    }
    $autorizado_por = (int) $admin['usuario_id'];
} else {
    $vuelto_metodo = '';
    $vuelto_ref    = '';
}

// Resumen para la columna venta.metodo_pago (filtros del historial)
$metodos_usados = array_values(array_unique(array_column($pagos, 'metodo')));
$metodo_pago    = count($metodos_usados) === 1 ? $metodos_usados[0] : 'MIXTO';
$referencia     = mb_substr(implode(' / ', array_filter(array_column($pagos, 'referencia'))), 0, 60);

$pdo = conexion();

try {
    $pdo->beginTransaction();

    $codigo_venta = 'FAC-' . strtoupper(substr(uniqid(), -6));

    // 1. Insertar venta
    $stmt = $pdo->prepare(
        'INSERT INTO venta
            (codigo_venta, usuario_id, fecha, total_usd, total_bs, tasa_cambio,
             metodo_pago, referencia_pago,
             vuelto_usd, vuelto_metodo, vuelto_monto, vuelto_referencia, vuelto_autorizado_por,
             cliente_nombre, cliente_documento, estado)
         VALUES
            (:cod, :u, NOW(), :tusd, :tbs, :tasa, :mp, :ref,
             :vusd, :vmet, :vmonto, :vref, :vadmin,
             :cnom, :cdoc, "COMPLETADA")'
    );
    $stmt->execute([
        ':cod'    => $codigo_venta,
        ':u'      => $u['id'],
        ':tusd'   => $total_usd,
        ':tbs'    => $total_bs,
        ':tasa'   => $tasa_cambio,
        ':mp'     => $metodo_pago,
        ':ref'    => $referencia ?: null,
        ':vusd'   => $vuelto_usd,
        ':vmet'   => $vuelto_metodo ?: null,
        ':vmonto' => $vuelto_monto,
        ':vref'   => $vuelto_ref ?: null,
        ':vadmin' => $autorizado_por,
        ':cnom'   => $cliente_nom ?: null,
        ':cdoc'   => $cliente_doc ?: null,
    ]);
    $venta_id = (int) $pdo->lastInsertId();

    // 2. v6: un registro por cada método con que se cobró
    $stmt_pago = $pdo->prepare(
        'INSERT INTO venta_pago (venta_id, metodo, moneda, monto, monto_usd, referencia)
         VALUES (:vid, :met, :mon, :monto, :musd, :ref)'
    );
    foreach ($pagos as $pago) {
        $stmt_pago->execute([
            ':vid'   => $venta_id,
            ':met'   => $pago['metodo'],
            ':mon'   => $pago['moneda'],
            ':monto' => $pago['monto'],
            ':musd'  => $pago['monto_usd'],
            ':ref'   => $pago['referencia'] ?: null,
        ]);
    }

    // 3. Insertar detalle de venta + DESCONTAR stock real + registrar movimiento
    $stmt_det = $pdo->prepare(
        'INSERT INTO venta_detalle (venta_id, producto_id, cantidad, precio_unitario, subtotal,
                                    modo, unidades, precio_base, iva_pct)
         VALUES (:vid, :pid, :cant, :precio, :subt, :modo, :uds, :base, :iva)'
    );

    $productos_bajo_stock = [];

    foreach ($_SESSION['carrito'] as $item) {
        $cantidad = (int) $item['cantidad'];
        $subtotal = $item['precio'] * $cantidad;

        // BLOQUEAR la ficha del medicamento mientras se descuenta de sus lotes
        $st = $pdo->prepare('SELECT * FROM producto WHERE producto_id = :id FOR UPDATE');
        $st->execute([':id' => $item['id']]);
        $prod_data = $st->fetch();

        if (!$prod_data) {
            throw new Exception('Producto ID ' . $item['id'] . ' no encontrado.');
        }
        // v14: si el medicamento se desactivó con la venta ya empezada,
        // no se vende: se avisa y se devuelve al carrito.
        if ((int) ($prod_data['producto_activo'] ?? 1) !== 1) {
            throw new Exception('"' . $prod_data['producto_nombre'] . '" está desactivado: quítalo del carrito para cobrar.');
        }
        if ($cantidad <= 0) {
            throw new Exception('Cantidad inválida para "' . $prod_data['producto_nombre'] . '".');
        }

        $stock_minimo = (int) ($prod_data['producto_stock_minimo'] ?? STOCK_MINIMO);

        // v10: IVA y unidades de la línea. Un carrito de antes de v10 no
        // los trae: se toma el IVA actual del producto y 1 unidad por cada 1.
        $modo_linea = in_array($item['modo'] ?? 'normal', ['normal', 'paquete', 'unidad'], true)
                    ? ($item['modo'] ?? 'normal') : 'normal';
        $uds_linea  = max(1, (int) ($item['unidades'] ?? 1));
        $iva_linea  = isset($item['iva_pct']) ? (float) $item['iva_pct'] : producto_iva_pct($prod_data);
        $base_linea = isset($item['base']) ? (float) $item['base']
                    : round((float) $item['precio'] / (1 + $iva_linea / 100), 2);

        // Insertar detalle de venta
        $stmt_det->execute([
            ':vid'    => $venta_id,
            ':pid'    => $item['id'],
            ':cant'   => $cantidad,
            ':precio' => $item['precio'],
            ':subt'   => $subtotal,
            ':modo'   => $modo_linea,
            ':uds'    => $cantidad * $uds_linea,
            ':base'   => $base_linea,
            ':iva'    => $iva_linea,
        ]);

        // DESCONTAR stock real (¡esto es el momento de la verdad!):
        // se reparte entre los lotes del medicamento (FEFO), se registra
        // un movimiento de VENTA por lote y se actualiza el stock total.
        try {
            inv_descontar_fefo(
                $pdo, (int) $item['id'], $cantidad * $uds_linea, 'VENTA',
                'Venta #' . $venta_id . ' (' . $codigo_venta . ')', (int) $u['id']
            );
        } catch (PDOException $e) {
            throw $e;
        } catch (Exception $e) {
            throw new Exception(
                'Stock insuficiente para "' . $prod_data['producto_nombre'] . '". ' . $e->getMessage()
            );
        }

        // Verificar stock bajo después de la venta
        $stock_nuevo = inv_stock_total($pdo, (int) $item['id']);
        if ($stock_nuevo > 0 && $stock_nuevo <= $stock_minimo) {
            $productos_bajo_stock[] = $prod_data['producto_nombre'] . ' (quedan ' . $stock_nuevo . ')';
        }
    }

    $pdo->commit();

    // v17: la cédula queda guardada con el nombre registrado, en el
    // directorio de clientes (autocompleta el próximo cobro)
    if ($cliente_doc !== '' && $cliente_nom !== '') {
        try {
            $pdo->prepare(
                'INSERT INTO clientes (cliente_documento, cliente_nombre, compras, ultima_compra)
                 VALUES (:doc, :nom, 1, NOW())
                 ON DUPLICATE KEY UPDATE
                    cliente_nombre = VALUES(cliente_nombre),
                    compras        = compras + 1,
                    ultima_compra  = NOW()'
            )->execute([':doc' => $cliente_doc, ':nom' => $cliente_nom]);
        } catch (\Exception $e) {
            // El directorio es auxiliar: una falla aquí no afecta la venta
            error_log('Directorio de clientes: ' . $e->getMessage());
        }
    }

    // v16: la venta queda en la bitácora de auditoría
    aud_registrar('ventas', 'venta',
        'Venta ' . $codigo_venta . ' por ' . moneda($total_usd) . ' (' . metodo_pago_etiqueta($metodo_pago) . ')'
        . ($cliente_nom !== '' ? ' · cliente ' . $cliente_nom : ' · factura genérica'),
        [
            'referencia_id' => $venta_id,
            'detalle'       => [
                'codigo_venta' => $codigo_venta,
                'total_usd'    => $total_usd,
                'total_bs'     => round($total_bs, 2),
                'tasa'         => $tasa_cambio,
                'metodos'      => $metodos_usados,
                'vuelto_usd'   => $vuelto_usd,
                'cliente'      => $cliente_nom ?: null,
                'documento'    => $cliente_doc ?: null,
                'lineas'       => array_map(fn($i) => [
                    'producto_id' => (int) $i['id'],
                    'cantidad'    => (int) $i['cantidad'],
                    'precio'      => (float) $i['precio'],
                ], array_values($_SESSION['carrito'])),
            ],
        ]);

    // Vaciar carrito (y el que quedó guardado en BD, para que no vuelva al entrar)
    unset($_SESSION['carrito'], $_SESSION['pago_borrador']);
    if ($u_actual = usuario_actual()) {
        eliminar_carrito_pendiente((int) $u_actual['id']);
    }
    // v18: la venta se hizo: las unidades apartadas se descuentan del
    // stock real y la reserva temporal se suelta.
    require_once __DIR__ . '/../config/inventario.php';
    reserva_liberar($pdo, reserva_sesion_id());

    // 5. Mostrar mensajes de alerta si hay stock bajo
    if (!empty($productos_bajo_stock)) {
        $msg = '⚠️ Venta registrada. Productos con stock bajo:';
        foreach ($productos_bajo_stock as $pbs) {
            $msg .= ' • ' . $pbs;
        }
        flash('info', $msg);
    }

    flash('success', 'Venta ' . $codigo_venta . ' registrada con éxito.');
    // v5: el historial ofrece imprimir el ticket de la venta recién hecha
    // (v6: y recuerda al cajero el vuelto que debe entregar)
    redirigir('../index.php?vista=ventas_listado&ticket=' . $venta_id);

} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    // v16: también se anotan las ventas que no se pudieron cerrar
    aud_registrar('ventas', 'venta', 'Venta no procesada: ' . $e->getMessage(), [
        'resultado' => 'error',
        'detalle'   => ['total_usd' => $total_usd, 'motivo' => $e->getMessage()],
    ]);
    $_SESSION['pago_borrador'] = $borrador;
    flash('danger', 'Error al procesar la venta: ' . $e->getMessage());
    redirigir('../index.php?vista=carrito');
}
