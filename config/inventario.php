<?php
/**
 * config/inventario.php  (v5)
 * Logica de inventario por ASIGNACIONES (lotes).
 *
 *   Medicamento  = tabla `producto`       (que es: nombre, precio, categoria...)
 *   Asignacion   = tabla `producto_lote`  (cuanto hay: lote, vencimiento,
 *                                          cantidad, ubicacion, departamento)
 *
 * producto.producto_stock se mantiene como el TOTAL de sus lotes activos,
 * de modo que el carrito, las alertas de stock y el panel siguen leyendo
 * el mismo campo de siempre.
 */

if (!defined('LOTE_DIAS_POR_VENCER')) define('LOTE_DIAS_POR_VENCER', 60);

// Orden FEFO (primero en vencer, primero en salir): lotes vigentes antes
// que vencidos, luego la fecha mas proxima y los sin fecha al final.
if (!defined('LOTE_ORDEN_FEFO')) {
    define('LOTE_ORDEN_FEFO',
        '(fecha_vencimiento IS NOT NULL AND fecha_vencimiento < CURDATE()) ASC,
         (fecha_vencimiento IS NULL) ASC, fecha_vencimiento ASC, lote_id ASC');
}
// Orden para VENDER: el mismo FEFO, pero con igual vencimiento sale primero
// lo que ya esta en un departamento (en el mostrador) y despues el almacen.
// Solo para consultas sobre producto_lote sin JOIN (departamento_id ambiguo).
if (!defined('LOTE_ORDEN_VENTA')) {
    define('LOTE_ORDEN_VENTA',
        '(fecha_vencimiento IS NOT NULL AND fecha_vencimiento < CURDATE()) ASC,
         (fecha_vencimiento IS NULL) ASC, fecha_vencimiento ASC,
         (departamento_id IS NULL) ASC, lote_id ASC');
}

// -----------------------------------------------------------
//  Registrar un movimiento de inventario (dentro de la
//  transaccion en curso; no hace commit propio).
// -----------------------------------------------------------
if (!function_exists('inv_registrar_movimiento')) {
    function inv_registrar_movimiento(
        PDO $pdo, int $producto_id, ?int $lote_id, string $tipo,
        int $cantidad, int $anterior, int $nuevo,
        string $motivo, int $usuario_id
    ): void {
        $pdo->prepare(
            'INSERT INTO movimiento_inventario
                (producto_id, lote_id, tipo_movimiento, cantidad, stock_anterior, stock_nuevo, motivo, usuario_id)
             VALUES
                (:p, :l, :t, :c, :sa, :sn, :m, :u)'
        )->execute([
            ':p'  => $producto_id,
            ':l'  => $lote_id,
            ':t'  => $tipo,
            ':c'  => $cantidad,
            ':sa' => $anterior,
            ':sn' => $nuevo,
            ':m'  => mb_substr($motivo, 0, 255),
            ':u'  => $usuario_id,
        ]);
    }
}

// -----------------------------------------------------------
//  Stock total de un medicamento = suma de sus lotes activos
// -----------------------------------------------------------
if (!function_exists('inv_stock_total')) {
    function inv_stock_total(PDO $pdo, int $producto_id): int
    {
        $st = $pdo->prepare(
            'SELECT COALESCE(SUM(cantidad_actual), 0)
               FROM producto_lote
              WHERE producto_id = :p AND lote_activo = 1'
        );
        $st->execute([':p' => $producto_id]);
        return (int) $st->fetchColumn();
    }
}

// -----------------------------------------------------------
//  Stock EN ALMACEN = lotes activos SIN departamento.
//  Baja al trasladar unidades a un departamento; el stock total
//  (inv_stock_total) no cambia con un traslado.
// -----------------------------------------------------------
if (!function_exists('inv_stock_almacen')) {
    function inv_stock_almacen(PDO $pdo, int $producto_id): int
    {
        $st = $pdo->prepare(
            'SELECT COALESCE(SUM(cantidad_actual), 0)
               FROM producto_lote
              WHERE producto_id = :p AND lote_activo = 1 AND departamento_id IS NULL'
        );
        $st->execute([':p' => $producto_id]);
        return (int) $st->fetchColumn();
    }
}

// -----------------------------------------------------------
//  Stock EN ESTANTE (VENDIBLE) = lotes activos de un departamento.
//  Solo esto se puede vender: lo que sigue en el almacén todavía no
//  está a la venta. Sube con los traslados y baja con las ventas,
//  las bajas y los ajustes.
// -----------------------------------------------------------
if (!function_exists('inv_stock_estante')) {
    function inv_stock_estante(PDO $pdo, int $producto_id): int
    {
        $st = $pdo->prepare(
            'SELECT COALESCE(SUM(cantidad_actual), 0)
               FROM producto_lote
              WHERE producto_id = :p AND lote_activo = 1 AND departamento_id IS NOT NULL'
        );
        $st->execute([':p' => $producto_id]);
        return (int) $st->fetchColumn();
    }
}

// -----------------------------------------------------------
//  Las tres cantidades de un medicamento, en una sola consulta:
//    ['almacen' => int, 'estante' => int, 'total' => int]
//  Lo usan el catálogo, el carrito y las alertas de stock.
// -----------------------------------------------------------
if (!function_exists('inv_ubicaciones')) {
    function inv_ubicaciones(PDO $pdo, int $producto_id): array
    {
        $st = $pdo->prepare(
            'SELECT COALESCE(SUM(cantidad_actual), 0) AS total,
                    COALESCE(SUM(CASE WHEN departamento_id IS NULL THEN cantidad_actual END), 0)     AS almacen,
                    COALESCE(SUM(CASE WHEN departamento_id IS NOT NULL THEN cantidad_actual END), 0) AS estante
               FROM producto_lote
              WHERE producto_id = :p AND lote_activo = 1'
        );
        $st->execute([':p' => $producto_id]);
        $fila = $st->fetch() ?: ['total' => 0, 'almacen' => 0, 'estante' => 0];
        return [
            'total'   => (int) $fila['total'],
            'almacen' => (int) $fila['almacen'],
            'estante' => (int) $fila['estante'],
        ];
    }
}

// -----------------------------------------------------------
//  TRASLADO de unidades de un lote a otro lugar:
//    $destino = id del departamento, o 0 para devolver al almacen.
//  Resta las unidades del lote de origen y las suma al lote del
//  mismo codigo en el destino (lo crea si no existe). El stock
//  total del medicamento NO cambia. Registra dos movimientos
//  TRASLADO (salida con cantidad negativa y entrada positiva).
//  Debe llamarse DENTRO de una transaccion. Lanza DomainException
//  con un mensaje para el usuario si algo no se puede hacer.
// -----------------------------------------------------------
if (!function_exists('inv_trasladar')) {
    function inv_trasladar(
        PDO $pdo, int $lote_id, int $destino, int $cantidad,
        string $motivo, int $usuario_id
    ): array {
        $st = $pdo->prepare(
            'SELECT l.*, d.departamento_nombre, p.producto_nombre
               FROM producto_lote l
               JOIN producto p ON p.producto_id = l.producto_id
               LEFT JOIN departamentos d ON d.departamento_id = l.departamento_id
              WHERE l.lote_id = :id
              FOR UPDATE'
        );
        $st->execute([':id' => $lote_id]);
        $lote = $st->fetch();
        if (!$lote) {
            throw new DomainException('El lote que intentas trasladar ya no existe.');
        }
        if ((int) $lote['lote_activo'] !== 1) {
            throw new DomainException('El lote ' . $lote['lote_codigo'] . ' está dado de baja: no se puede trasladar.');
        }
        $disponible = (int) $lote['cantidad_actual'];
        if ($cantidad <= 0) {
            throw new DomainException('La cantidad a trasladar debe ser mayor que cero.');
        }
        if ($cantidad > $disponible) {
            throw new DomainException('El lote ' . $lote['lote_codigo'] . ' solo tiene ' . $disponible
                . ' unidad' . ($disponible === 1 ? '' : 'es') . '.');
        }
        $origen = (int) ($lote['departamento_id'] ?? 0);
        if ($origen === $destino) {
            throw new DomainException('El lote ya está en ese lugar: elige otro destino.');
        }
        $nombre_origen = $origen > 0 ? (string) $lote['departamento_nombre'] : 'Almacén';
        $nombre_destino = 'Almacén';
        if ($destino > 0) {
            $st = $pdo->prepare('SELECT departamento_nombre FROM departamentos
                                  WHERE departamento_id = :d AND departamento_activo = 1');
            $st->execute([':d' => $destino]);
            $nombre_destino = $st->fetchColumn();
            if ($nombre_destino === false) {
                throw new DomainException('El departamento de destino no existe o está inactivo.');
            }
        }

        $producto_id = (int) $lote['producto_id'];
        $total       = inv_stock_total($pdo, $producto_id);   // no cambia con el traslado
        $extra       = $motivo !== '' ? ' (' . $motivo . ')' : '';

        // 1. Sale del lote de origen
        $pdo->prepare('UPDATE producto_lote SET cantidad_actual = cantidad_actual - :c WHERE lote_id = :id')
            ->execute([':c' => $cantidad, ':id' => $lote_id]);
        inv_registrar_movimiento(
            $pdo, $producto_id, $lote_id, 'TRASLADO', -$cantidad, $total, $total,
            'Traslado a ' . $nombre_destino . $extra . ' · lote ' . $lote['lote_codigo'], $usuario_id
        );

        // 2. Entra al lote del mismo codigo en el destino (o a uno nuevo)
        $st = $pdo->prepare(
            'SELECT lote_id FROM producto_lote
              WHERE producto_id = :p AND lote_codigo = :c AND lote_activo = 1
                AND COALESCE(departamento_id, 0) = :d
              ORDER BY lote_id LIMIT 1
              FOR UPDATE'
        );
        $st->execute([':p' => $producto_id, ':c' => $lote['lote_codigo'], ':d' => $destino]);
        $destino_lote = $st->fetchColumn();

        if ($destino_lote !== false) {
            $destino_lote = (int) $destino_lote;
            $pdo->prepare(
                'UPDATE producto_lote
                    SET cantidad_actual = cantidad_actual + :c, cantidad_inicial = cantidad_inicial + :c2
                  WHERE lote_id = :id'
            )->execute([':c' => $cantidad, ':c2' => $cantidad, ':id' => $destino_lote]);
        } else {
            $pdo->prepare(
                'INSERT INTO producto_lote
                    (producto_id, lote_codigo, fecha_vencimiento, cantidad_inicial, cantidad_actual,
                     ubicacion, departamento_id, lote_nota, usuario_id)
                 VALUES (:p, :c, :v, :ci, :ca, NULL, :d, :n, :u)'
            )->execute([
                ':p'  => $producto_id,
                ':c'  => $lote['lote_codigo'],
                ':v'  => $lote['fecha_vencimiento'] ?: null,
                ':ci' => $cantidad,
                ':ca' => $cantidad,
                ':d'  => $destino > 0 ? $destino : null,
                ':n'  => mb_substr('Traslado desde ' . $nombre_origen, 0, 255),
                ':u'  => $usuario_id,
            ]);
            $destino_lote = (int) $pdo->lastInsertId();
        }
        inv_registrar_movimiento(
            $pdo, $producto_id, $destino_lote, 'TRASLADO', $cantidad, $total, $total,
            'Traslado desde ' . $nombre_origen . $extra . ' · lote ' . $lote['lote_codigo'], $usuario_id
        );

        inv_sincronizar_producto($pdo, $producto_id);

        return [
            'producto' => $lote['producto_nombre'],
            'lote'     => $lote['lote_codigo'],
            'cantidad' => $cantidad,
            'origen'   => $nombre_origen,
            'destino'  => (string) $nombre_destino,
        ];
    }
}

// -----------------------------------------------------------
//  Si un medicamento tiene stock pero ningun lote (por ejemplo,
//  fue creado por una version anterior del sistema), crea su
//  lote inicial a partir de la ficha.
// -----------------------------------------------------------
if (!function_exists('inv_asegurar_lote_inicial')) {
    function inv_asegurar_lote_inicial(PDO $pdo, int $producto_id): void
    {
        $st = $pdo->prepare('SELECT COUNT(*) FROM producto_lote WHERE producto_id = :p');
        $st->execute([':p' => $producto_id]);
        if ((int) $st->fetchColumn() > 0) {
            return;
        }
        $st = $pdo->prepare(
            'SELECT producto_stock, lote, fecha_vencimiento, ubicacion, usuario_id
               FROM producto WHERE producto_id = :p'
        );
        $st->execute([':p' => $producto_id]);
        $p = $st->fetch();
        if (!$p || (int) $p['producto_stock'] <= 0) {
            return;
        }
        $pdo->prepare(
            'INSERT INTO producto_lote
                (producto_id, lote_codigo, fecha_vencimiento, cantidad_inicial, cantidad_actual,
                 ubicacion, usuario_id, lote_nota)
             VALUES (:p, :cod, :venc, :ci, :ca, :ubic, :u, :nota)'
        )->execute([
            ':p'    => $producto_id,
            ':cod'  => trim((string) $p['lote']) !== '' ? trim((string) $p['lote']) : 'LOTE-INICIAL',
            ':venc' => $p['fecha_vencimiento'] ?: null,
            ':ci'   => (int) $p['producto_stock'],
            ':ca'   => (int) $p['producto_stock'],
            ':ubic' => $p['ubicacion'] ?: null,
            ':u'    => $p['usuario_id'] ?: null,
            ':nota' => 'Creado automaticamente desde la ficha del medicamento',
        ]);
    }
}

// -----------------------------------------------------------
//  Recalcular la ficha del medicamento a partir de sus lotes:
//    - producto_stock      = suma de lotes activos
//    - lote / vencimiento / ubicacion = las del proximo lote a
//      despachar (FEFO), para que el catalogo siga mostrando
//      "Vence: ..." con el dato correcto.
//  Devuelve el stock total resultante.
// -----------------------------------------------------------
if (!function_exists('inv_sincronizar_producto')) {
    function inv_sincronizar_producto(PDO $pdo, int $producto_id): int
    {
        $total = inv_stock_total($pdo, $producto_id);

        $st = $pdo->prepare(
            'SELECT lote_codigo, fecha_vencimiento, ubicacion
               FROM producto_lote
              WHERE producto_id = :p AND lote_activo = 1 AND cantidad_actual > 0
              ORDER BY ' . LOTE_ORDEN_FEFO . '
              LIMIT 1'
        );
        $st->execute([':p' => $producto_id]);
        $ref = $st->fetch();

        if ($ref) {
            $pdo->prepare(
                'UPDATE producto
                    SET producto_stock = :s, lote = :l, fecha_vencimiento = :v, ubicacion = :u
                  WHERE producto_id = :p'
            )->execute([
                ':s' => $total,
                ':l' => $ref['lote_codigo'],
                ':v' => $ref['fecha_vencimiento'] ?: null,
                ':u' => $ref['ubicacion'] ?: null,
                ':p' => $producto_id,
            ]);
        } else {
            $pdo->prepare('UPDATE producto SET producto_stock = :s WHERE producto_id = :p')
                ->execute([':s' => $total, ':p' => $producto_id]);
        }

        // Agotado en el estante y en el almacén: se da de baja solo.
        // Vuelve a tener unidades en el estante: se reactiva solo.
        inv_ajustar_estado_auto($pdo, $producto_id);

        return $total;
    }
}

// -----------------------------------------------------------
//  Anota en la bitacora de auditoria la baja o reactivacion
//  automatica de un medicamento (la hace el sistema, sin usuario).
//  Nunca interrumpe la operacion: si la bitacora no existe, queda
//  en el log y la venta o el traslado siguen igual.
// -----------------------------------------------------------
if (!function_exists('inv_auditar_estado')) {
    function inv_auditar_estado(PDO $pdo, int $producto_id, string $accion): void
    {
        try {
            $st = $pdo->prepare(
                'SELECT producto_nombre, producto_codigo FROM producto WHERE producto_id = :p'
            );
            $st->execute([':p' => $producto_id]);
            $prod   = $st->fetch() ?: [];
            $nombre = (string) ($prod['producto_nombre'] ?? ('#' . $producto_id));
            $codigo = (string) ($prod['producto_codigo'] ?? '');

            $descripcion = $accion === 'baja_automatica'
                ? '«' . $nombre . '» se agotó (sin unidades en el estante ni en el almacén): el sistema lo dio de baja y avisó en Alertas de Stock.'
                : '«' . $nombre . '» volvió a tener unidades en el estante: el sistema lo reactivó solo.';

            $pdo->prepare(
                "INSERT INTO auditoria
                    (usuario_id, usuario_nombre, usuario_rol, modulo, accion, descripcion,
                     referencia_id, resultado, detalle, pagina, metodo, ip)
                 VALUES (NULL, 'Sistema', 'Sistema', 'alertas', :acc, :desc, :ref, 'aviso', :det, '', '', '')"
            )->execute([
                ':acc'  => $accion,
                ':desc' => mb_substr($descripcion, 0, 255),
                ':ref'  => $producto_id,
                ':det'  => json_encode(['producto_id' => $producto_id, 'codigo' => $codigo],
                                        JSON_UNESCAPED_UNICODE),
            ]);
        } catch (\Exception $e) {
            error_log('inv_auditar_estado: ' . $e->getMessage());
        }
    }
}

// -----------------------------------------------------------
//  BAJA Y REACTIVACION AUTOMATICAS por agotamiento.
//
//  Regla: si el medicamento no tiene NINGUNA unidad en el estante
//  ni en el almacén, se desactiva solo (producto_baja_auto = 1) y
//  deja de venderse. Si vuelve a tener unidades en el estante
//  (por ejemplo al reponer y trasladar), se reactiva solo.
//
//  Lo que desactivó una persona (producto_baja_auto = 0) no se
//  reactiva solo: eso lo decide el administrador.
//  Se llama desde inv_sincronizar_producto(), así que cualquier
//  movimiento (venta, traslado, baja, ajuste, entrada) aplica la
//  regla. Devuelve 'baja', 'reactivado' o null.
// -----------------------------------------------------------
if (!function_exists('inv_ajustar_estado_auto')) {
    function inv_ajustar_estado_auto(PDO $pdo, int $producto_id): ?string
    {
        try {
            $st = $pdo->prepare(
                'SELECT producto_activo, producto_baja_auto FROM producto WHERE producto_id = :p'
            );
            $st->execute([':p' => $producto_id]);
            $fila = $st->fetch();
            if (!$fila) {
                return null;
            }
            $activo = (int) $fila['producto_activo'] === 1;
            $auto   = (int) $fila['producto_baja_auto'] === 1;

            // Un medicamento que nunca tuvo lotes no entra en la regla:
            // se está creando o no maneja inventario por lotes.
            $st = $pdo->prepare('SELECT COUNT(*) FROM producto_lote WHERE producto_id = :p');
            $st->execute([':p' => $producto_id]);
            if ((int) $st->fetchColumn() === 0) {
                return null;
            }

            $ubic    = inv_ubicaciones($pdo, $producto_id);
            $agotado = $ubic['estante'] <= 0 && $ubic['total'] <= 0;

            if ($agotado && $activo) {
                $pdo->prepare(
                    'UPDATE producto
                        SET producto_activo = 0, producto_baja_auto = 1,
                            producto_desactivado_en = NOW(), producto_desactivado_por = NULL
                      WHERE producto_id = :p'
                )->execute([':p' => $producto_id]);
                inv_auditar_estado($pdo, $producto_id, 'baja_automatica');
                return 'baja';
            }

            if (!$agotado && !$activo && $auto) {
                $pdo->prepare(
                    'UPDATE producto
                        SET producto_activo = 1, producto_baja_auto = 0,
                            producto_desactivado_en = NULL, producto_desactivado_por = NULL
                      WHERE producto_id = :p'
                )->execute([':p' => $producto_id]);
                inv_auditar_estado($pdo, $producto_id, 'reactivacion_auto');
                return 'reactivado';
            }

            return null;
        } catch (\Exception $e) {
            // Sin la migración v15 no existe producto_baja_auto: la regla
            // automática simplemente no se aplica.
            error_log('inv_ajustar_estado_auto: ' . $e->getMessage());
            return null;
        }
    }
}

// -----------------------------------------------------------
//  Descontar $cantidad unidades de un medicamento repartiendolas
//  entre sus lotes EN ESTANTE (departamentos) en orden FEFO.
//  El almacén no se toca: lo que no se trasladó todavía no se
//  puede vender. Bloquea las filas (FOR UPDATE), registra un
//  movimiento por cada lote tocado y sincroniza la ficha.
//  Debe llamarse DENTRO de una transaccion.
//
//  Devuelve la lista de lotes usados:
//    [ ['lote_id'=>, 'lote_codigo'=>, 'cantidad'=>], ... ]
//  Lanza Exception si no hay stock suficiente en el estante.
// -----------------------------------------------------------
if (!function_exists('inv_descontar_fefo')) {
    function inv_descontar_fefo(
        PDO $pdo, int $producto_id, int $cantidad,
        string $tipo, string $motivo, int $usuario_id
    ): array {
        $st = $pdo->prepare(
            'SELECT lote_id, lote_codigo, cantidad_actual
               FROM producto_lote
              WHERE producto_id = :p AND lote_activo = 1 AND cantidad_actual > 0
                AND departamento_id IS NOT NULL
              ORDER BY ' . LOTE_ORDEN_FEFO . '
              FOR UPDATE'
        );
        $st->execute([':p' => $producto_id]);
        $lotes = $st->fetchAll();

        $disponible = array_sum(array_map(fn($l) => (int) $l['cantidad_actual'], $lotes));
        if ($cantidad > $disponible) {
            throw new Exception('En el estante hay ' . $disponible . ' unidad'
                . ($disponible === 1 ? '' : 'es') . ' y se piden ' . $cantidad . '. '
                . 'Lo que está en el almacén debe trasladarse a un departamento antes de venderse.');
        }

        $upd      = $pdo->prepare('UPDATE producto_lote SET cantidad_actual = :c WHERE lote_id = :l');
        $usados   = [];
        $restante = $cantidad;
        $corrido  = $disponible;   // stock total del medicamento, para el historial

        foreach ($lotes as $l) {
            if ($restante <= 0) {
                break;
            }
            $toma = min($restante, (int) $l['cantidad_actual']);
            $upd->execute([':c' => (int) $l['cantidad_actual'] - $toma, ':l' => $l['lote_id']]);

            inv_registrar_movimiento(
                $pdo, $producto_id, (int) $l['lote_id'], $tipo,
                $toma, $corrido, $corrido - $toma,
                $motivo . ' · lote ' . $l['lote_codigo'], $usuario_id
            );

            $usados[]  = ['lote_id' => (int) $l['lote_id'], 'lote_codigo' => $l['lote_codigo'], 'cantidad' => $toma];
            $corrido  -= $toma;
            $restante -= $toma;
        }

        inv_sincronizar_producto($pdo, $producto_id);
        return $usados;
    }
}

// -----------------------------------------------------------
//  Estado de un lote para mostrarlo en pantalla.
//  Devuelve ['clave' => ..., 'etiqueta' => ..., 'color' => ...]
// -----------------------------------------------------------
if (!function_exists('inv_estado_lote')) {
    function inv_estado_lote(array $lote): array
    {
        if ((int) ($lote['lote_activo'] ?? 1) !== 1) {
            return ['clave' => 'baja', 'etiqueta' => 'Dado de baja', 'color' => '#64748B'];
        }
        $venc = $lote['fecha_vencimiento'] ?? null;
        $hoy  = strtotime(date('Y-m-d'));
        if ($venc && strtotime($venc) < $hoy) {
            return ['clave' => 'vencido', 'etiqueta' => 'Vencido', 'color' => '#DC2626'];
        }
        if ((int) ($lote['cantidad_actual'] ?? 0) <= 0) {
            return ['clave' => 'agotado', 'etiqueta' => 'Agotado', 'color' => '#94A3B8'];
        }
        if ($venc && strtotime($venc) <= $hoy + LOTE_DIAS_POR_VENCER * 86400) {
            return ['clave' => 'por_vencer', 'etiqueta' => 'Por vencer', 'color' => '#EA580C'];
        }
        return ['clave' => 'vigente', 'etiqueta' => 'Vigente', 'color' => '#16A34A'];
    }
}

// -----------------------------------------------------------
//  Lotes de un medicamento (para la ficha y el ticket interno)
// -----------------------------------------------------------
if (!function_exists('inv_lotes_de_producto')) {
    function inv_lotes_de_producto(PDO $pdo, int $producto_id): array
    {
        $st = $pdo->prepare(
            'SELECT l.*, d.departamento_nombre
               FROM producto_lote l
               LEFT JOIN departamentos d ON d.departamento_id = l.departamento_id
              WHERE l.producto_id = :p
              ORDER BY l.lote_activo DESC, ' . LOTE_ORDEN_FEFO
        );
        $st->execute([':p' => $producto_id]);
        return $st->fetchAll();
    }
}

// ===========================================================
//  ESTADO DEL MEDICAMENTO: ACTIVO o DESACTIVADO
//
//  Un medicamento nunca se borra de la base: se desactiva, deja de
//  aparecer en el catálogo y en el carrito, y puede reactivarse cuando
//  haga falta. Se conservan sus lotes, ventas y movimientos, así que
//  los reportes históricos siguen cuadrando.
//
//    producto_activo($fila)                 → bool
//    productos_desactivados_total()         → int
//    producto_desactivar($id, $usuario_id)  → ['ok' => bool, 'mensaje' => string]
//    producto_reactivar($id)                → ['ok' => bool, 'mensaje' => string]
// ===========================================================

if (!function_exists('producto_activo')) {
    /**
     * ¿La fila del medicamento está activa? Las filas que se leyeron
     * antes de la migración v14 no traen la columna: se toman activas.
     */
    function producto_activo(array $producto): bool
    {
        if (!array_key_exists('producto_activo', $producto)) {
            return true;
        }
        return (int) $producto['producto_activo'] === 1;
    }
}

if (!function_exists('productos_desactivados_total')) {
    function productos_desactivados_total(): int
    {
        try {
            return (int) conexion()->query(
                'SELECT COUNT(*) FROM producto WHERE producto_activo = 0'
            )->fetchColumn();
        } catch (\Exception $e) {
            return 0;   // todavía sin la migración v14
        }
    }
}

if (!function_exists('producto_baja_motivos')) {
    /** Motivos válidos para dar de baja un medicamento (v18). */
    function producto_baja_motivos(): array
    {
        return [
            'descontinuado' => 'Descontinuado (ya no se vende)',
            'agotado'       => 'Agotado temporalmente',
            'vencido'       => 'Vencido (retirado)',
            'danado'        => 'Dañado / deteriorado',
            'perdida'       => 'Pérdida (no se encuentra)',
            'robo'          => 'Robo / hurto',
            'otro'          => 'Otro',
        ];
    }
}

if (!function_exists('producto_baja_bloquea_reactivacion')) {
    /**
     * Motivos tras los que NO tiene sentido reactivar el mismo registro:
     * la mercancía dejó de existir o no puede venderse. Se debe registrar
     * la mercancía nueva con una entrada, no reactivar el ficha.
     */
    function producto_baja_bloquea_reactivacion(?string $motivo): bool
    {
        return in_array($motivo, ['vencido', 'danado', 'perdida', 'robo'], true);
    }
}

if (!function_exists('producto_desactivar')) {
    /**
     * v18: exige el MOTIVO de la baja (producto_baja_motivo). Con motivo
     * de pérdida/robo/vencido/dañado la reactivación queda bloqueada.
     */
    function producto_desactivar(int $producto_id, ?int $usuario_id = null, ?string $motivo = null): array
    {
        if ($producto_id <= 0) {
            return ['ok' => false, 'mensaje' => 'Identificador de medicamento inválido.'];
        }
        $motivos = producto_baja_motivos();
        if ($motivo === null || !isset($motivos[$motivo])) {
            return ['ok' => false, 'mensaje' => 'Indica el motivo de la baja (' . mb_strtolower(implode(', ', array_keys($motivos))) . ').'];
        }
        try {
            $pdo = conexion();
            $st  = $pdo->prepare(
                'SELECT producto_nombre, producto_activo FROM producto WHERE producto_id = :id'
            );
            $st->execute([':id' => $producto_id]);
            $fila = $st->fetch();
            if (!$fila) {
                return ['ok' => false, 'mensaje' => 'El medicamento ya no existe.'];
            }
            if ((int) $fila['producto_activo'] === 0) {
                return ['ok' => true, 'mensaje' => '«' . $fila['producto_nombre'] . '» ya estaba desactivado.'];
            }

            // producto_baja_auto = 0: la baja la decidió una persona, así que
            // el sistema no la reactivará solo cuando vuelva a haber unidades.
            $pdo->prepare(
                'UPDATE producto
                    SET producto_activo = 0,
                        producto_baja_auto = 0,
                        producto_baja_motivo = :m,
                        producto_desactivado_en = NOW(),
                        producto_desactivado_por = :u
                  WHERE producto_id = :id'
            )->execute([':m' => $motivo, ':u' => $usuario_id, ':id' => $producto_id]);

            return [
                'ok'      => true,
                'mensaje' => '«' . $fila['producto_nombre'] . '» quedó desactivado (' . $motivos[$motivo] . '): '
                           . 'ya no aparece en el catálogo ni se puede vender.'
                           . (producto_baja_bloquea_reactivacion($motivo)
                               ? ' Por ese motivo no se podrá reactivar: registra la mercancía nueva con una entrada.'
                               : ' Puedes reactivarlo en Medicamentos › Desactivados.'),
            ];
        } catch (\PDOException $e) {
            error_log('producto_desactivar: ' . $e->getMessage());
            return ['ok' => false, 'mensaje' => 'No se pudo desactivar el medicamento.'];
        }
    }
}

if (!function_exists('producto_reactivar')) {
    /**
     * v18: si la baja fue por pérdida/robo/vencido/dañado NO se puede
     * reactivar el mismo registro: la mercancía nueva se registra con
     * una entrada. Las demás bajas sí reactivan y el motivo queda limpio.
     */
    function producto_reactivar(int $producto_id): array
    {
        if ($producto_id <= 0) {
            return ['ok' => false, 'mensaje' => 'Identificador de medicamento inválido.'];
        }
        try {
            $pdo = conexion();
            $st  = $pdo->prepare(
                'SELECT producto_nombre, producto_activo, producto_baja_motivo FROM producto WHERE producto_id = :id'
            );
            $st->execute([':id' => $producto_id]);
            $fila = $st->fetch();
            if (!$fila) {
                return ['ok' => false, 'mensaje' => 'El medicamento ya no existe.'];
            }
            if ((int) $fila['producto_activo'] === 1) {
                return ['ok' => true, 'mensaje' => '«' . $fila['producto_nombre'] . '» ya estaba activo.'];
            }

            $motivo = (string) ($fila['producto_baja_motivo'] ?? '');
            if (producto_baja_bloquea_reactivacion($motivo)) {
                $motivos = producto_baja_motivos();
                return [
                    'ok'      => false,
                    'mensaje' => '«' . $fila['producto_nombre'] . '» fue dado de baja por "'
                               . ($motivos[$motivo] ?? $motivo) . '": ese registro no se reactiva. '
                               . 'Registra la mercancía nueva con una entrada al almacén.',
                ];
            }

            $pdo->prepare(
                'UPDATE producto
                    SET producto_activo = 1,
                        producto_baja_auto = 0,
                        producto_baja_motivo = NULL,
                        producto_desactivado_en = NULL,
                        producto_desactivado_por = NULL
                  WHERE producto_id = :id'
            )->execute([':id' => $producto_id]);

            return [
                'ok'      => true,
                'mensaje' => '«' . $fila['producto_nombre'] . '» volvió a estar activo y aparece otra vez en el catálogo.',
            ];
        } catch (\PDOException $e) {
            error_log('producto_reactivar: ' . $e->getMessage());
            return ['ok' => false, 'mensaje' => 'No se pudo reactivar el medicamento.'];
        }
    }
}

// ===========================================================
//  RESERVA TEMPORAL DE STOCK (v18)
//
//  Al pasar a cobrar, las unidades del carrito se "apartan" un
//  tiempo (RESERVA_MINUTOS) para que otro cajero no venda las
//  mismas unidades al mismo tiempo. La reserva:
//    - se crea al entrar a la pantalla de cobro (vistas/pago.php),
//    - se libera al volver al carrito, al procesar la venta o al
//      vencerse (el cajero tardó demasiado),
//    - se guarda en UNIDADES de inventario (no en paquetes).
//
//    reserva_sesion_id()            → string que identifica al cajero
//    reserva_limpiar_expiradas()    → borra las que ya vencieron
//    reserva_unidades_ocupadas()    → unidades apartadas por OTROS
//    reserva_disponible()           → estante menos lo que otros apartaron
//    reserva_guardar()              → aparta unidades de esta sesión
//    reserva_liberar()              → suelta las de esta sesión
// ===========================================================

if (!defined('RESERVA_MINUTOS')) define('RESERVA_MINUTOS', 10);

if (!function_exists('reserva_sesion_id')) {
    function reserva_sesion_id(): string
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }
        return substr(session_id(), 0, 64);
    }
}

if (!function_exists('reserva_limpiar_expiradas')) {
    function reserva_limpiar_expiradas(PDO $pdo): void
    {
        try {
            $pdo->prepare('DELETE FROM stock_reserva WHERE expira_en < NOW()')->execute();
        } catch (\Exception $e) {
            // Sin la migración v18 la tabla no existe: no hay reservas.
        }
    }
}

if (!function_exists('reserva_unidades_ocupadas')) {
    /** Unidades de este medicamento apartadas por OTROS cajeros. */
    function reserva_unidades_ocupadas(PDO $pdo, int $producto_id, string $excepto_sesion): int
    {
        try {
            reserva_limpiar_expiradas($pdo);
            $st = $pdo->prepare(
                'SELECT COALESCE(SUM(unidades), 0) FROM stock_reserva
                  WHERE producto_id = :p AND sesion_id <> :s'
            );
            $st->execute([':p' => $producto_id, ':s' => $excepto_sesion]);
            return (int) $st->fetchColumn();
        } catch (\Exception $e) {
            return 0;
        }
    }
}

if (!function_exists('reserva_disponible')) {
    /** Stock vendible real = estante menos lo que otros cajeros apartaron. */
    function reserva_disponible(PDO $pdo, int $producto_id, string $sesion): int
    {
        $estante = inv_stock_estante($pdo, $producto_id);
        return max(0, $estante - reserva_unidades_ocupadas($pdo, $producto_id, $sesion));
    }
}

if (!function_exists('reserva_guardar')) {
    /** Aparta $unidades de este medicamento para esta sesión (reemplaza la anterior). */
    function reserva_guardar(PDO $pdo, string $sesion, int $producto_id, int $unidades, int $minutos = RESERVA_MINUTOS): void
    {
        try {
            reserva_limpiar_expiradas($pdo);
            $pdo->prepare('DELETE FROM stock_reserva WHERE sesion_id = :s AND producto_id = :p')
                ->execute([':s' => $sesion, ':p' => $producto_id]);
            if ($unidades > 0) {
                $pdo->prepare(
                    'INSERT INTO stock_reserva (sesion_id, producto_id, unidades, expira_en)
                     VALUES (:s, :p, :u, DATE_ADD(NOW(), INTERVAL :m MINUTE))'
                )->execute([':s' => $sesion, ':p' => $producto_id, ':u' => $unidades, ':m' => $minutos]);
            }
        } catch (\Exception $e) {
            error_log('reserva_guardar: ' . $e->getMessage());
        }
    }
}

if (!function_exists('reserva_liberar')) {
    /** Suelta las reservas de esta sesión (una medicamento o todas). */
    function reserva_liberar(PDO $pdo, string $sesion, ?int $producto_id = null): void
    {
        try {
            if ($producto_id !== null) {
                $pdo->prepare('DELETE FROM stock_reserva WHERE sesion_id = :s AND producto_id = :p')
                    ->execute([':s' => $sesion, ':p' => $producto_id]);
            } else {
                $pdo->prepare('DELETE FROM stock_reserva WHERE sesion_id = :s')
                    ->execute([':s' => $sesion]);
            }
        } catch (\Exception $e) {
            error_log('reserva_liberar: ' . $e->getMessage());
        }
    }
}
