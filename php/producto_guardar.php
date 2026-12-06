<?php
/**
 * php/producto_guardar.php
 * Procesa el formulario de alta/edicion de medicamentos (POST).
 * Redirige siempre de vuelta a vistas/ tras completar la operacion.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';

exigir_permiso_escritura();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirigir('../index.php?vista=productos');
}
if (!csrf_validar($_POST['csrf'] ?? null)) {
    flash('danger', 'Token de seguridad invalido. Recarga el formulario.');
    redirigir('../index.php?vista=productos');
}

$u = usuario_actual();

// -----------------------------------------------------------
//  Recoger y limpiar entradas
// -----------------------------------------------------------
$id          = isset($_POST['id']) && ctype_digit((string) $_POST['id']) ? (int) $_POST['id'] : 0;
$codigo      = limpiar($_POST['producto_codigo']       ?? '');
$nombre      = limpiar($_POST['producto_nombre']       ?? '');
$precio      = limpiar($_POST['producto_precio']       ?? '');
$precio_bs   = limpiar($_POST['producto_precio_bs']    ?? '');
$tasa_post   = limpiar($_POST['tasa_cambio']           ?? '');

// Productor (FK opcional) y departamentos asignados (relación N:M)
$productor_id = isset($_POST['productor_id']) && ctype_digit((string) $_POST['productor_id'])
              ? (int) $_POST['productor_id'] : 0;
$departamentos_post = isset($_POST['departamentos']) && is_array($_POST['departamentos'])
              ? array_values(array_unique(array_map('intval', $_POST['departamentos'])))
              : [];
$departamentos_post = array_filter($departamentos_post, fn($x) => $x > 0);
// La ficha del medicamento ya no muestra los departamentos: solo se
// tocan si el formulario los envía, así no se borran al guardar.
$sincronizar_deps = isset($_POST['departamentos']);

// -----------------------------------------------------------
//  Tanto admin como agregador guardan el precio_bs tal cual lo
//  ingresaron en el formulario. El valor se almacena en la BD
//  y se muestra en todo el sistema (listado, carrito, ventas).
//  Si el campo está vacío se guarda NULL en la BD.
//
//  Además, si se envió una tasa de cambio, se guarda globalmente
//  en la tabla configuracion para que todo el sistema la use.
// -----------------------------------------------------------
//
//  v5: la tasa pertenece al modulo de Tasacion. Solo se acepta
//  si quien guarda es ADMINISTRADOR y el valor realmente cambio;
//  queda registrada en el historial como cambio manual.
if (!empty($u['admin'])
    && $tasa_post !== '' && preg_match('/^\d{1,10}(\.\d{1,4})?$/', $tasa_post)
    && (float) $tasa_post > 0
    && abs((float) $tasa_post - obtener_tasa_cambio_global()) >= 0.005) {
    fijar_tasa_cambio((float) $tasa_post, 'Manual', 'Cambiada desde la ficha de un medicamento', (int) $u['id']);
    guardar_config('tasa_cambio_modo', 'manual');
}
$stock       = limpiar($_POST['producto_stock']        ?? '');
$stock_min   = limpiar($_POST['producto_stock_minimo'] ?? (string) STOCK_MINIMO);
$stock_max   = limpiar($_POST['producto_stock_maximo'] ?? '0');
$descripcion = limpiar($_POST['producto_descripcion']  ?? '');
$principio   = limpiar($_POST['principio_activo']      ?? '');
$concentr    = limpiar($_POST['concentracion']         ?? '');
$lab         = limpiar($_POST['laboratorio']           ?? '');
$venc        = limpiar($_POST['fecha_vencimiento']     ?? '');
$reg_sanit   = limpiar($_POST['registro_sanitario']    ?? '');
$lote        = limpiar($_POST['lote']                  ?? '');
$presentacion= limpiar($_POST['presentacion']          ?? '');
$via_admin   = limpiar($_POST['via_administracion']    ?? '');
$ubicacion   = limpiar($_POST['ubicacion']             ?? '');
$receta      = (isset($_POST['requiere_receta']) && $_POST['requiere_receta'] === '1') ? 1 : 0;
$categoria_id = isset($_POST['categoria_id']) && ctype_digit((string) $_POST['categoria_id'])
              ? (int) $_POST['categoria_id'] : 0;

$es_edicion = $id > 0;

// -----------------------------------------------------------
//  v5 — SEPARACION MEDICAMENTO / ASIGNACION
//  La ficha describe QUE es el medicamento. El stock, el lote,
//  el vencimiento y la ubicacion pertenecen a sus ASIGNACIONES
//  (tabla producto_lote, vista "Asignaciones").
//    - Al EDITAR: esos cuatro datos no se toman del formulario,
//      se conservan los que ya calculo el inventario.
//    - Al CREAR: se usan para registrar la primera asignacion.
// -----------------------------------------------------------
if ($es_edicion) {
    $cs = conexion()->prepare(
        'SELECT producto_stock, lote, fecha_vencimiento, ubicacion FROM producto WHERE producto_id = :id'
    );
    $cs->execute([':id' => $id]);
    $actual = $cs->fetch();
    if (!$actual) {
        flash('danger', 'El medicamento que intentas editar ya no existe.');
        redirigir('../index.php?vista=productos');
    }
    $stock     = (string) (int) $actual['producto_stock'];
    $lote      = (string) ($actual['lote'] ?? '');
    $venc      = (string) ($actual['fecha_vencimiento'] ?? '');
    $ubicacion = (string) ($actual['ubicacion'] ?? '');
}

// -----------------------------------------------------------
//  Validaciones
// -----------------------------------------------------------
$errores = [];

if ($codigo === '' || $nombre === '' || $precio === '' || $stock === '' || $categoria_id === 0) {
    $errores[] = 'Debes completar los campos obligatorios: codigo, nombre, categoria, precio y stock.';
}
if ($codigo !== '' && !valida_regex('[0-9]{1,13}', $codigo)) {
    $errores[] = 'El codigo de barras debe contener entre 1 y 13 digitos numericos.';
}
if ($nombre !== '' && (mb_strlen($nombre) > 120
    || !valida_regex('[a-zA-Z0-9\xC0-\xFF().,$#\-\/ ]{1,120}', $nombre))) {
    $errores[] = 'El nombre tiene caracteres no permitidos o supera los 120 caracteres.';
}
if ($precio !== '' && !preg_match('/^\d{1,10}(\.\d{1,2})?$/', $precio)) {
    $errores[] = 'El precio debe ser un numero con hasta 2 decimales.';
}
if ($precio_bs !== '' && !preg_match('/^\d{1,10}(\.\d{1,2})?$/', $precio_bs)) {
    $errores[] = 'El precio en Bolívares debe ser un numero con hasta 2 decimales.';
}
if ($stock !== '' && !ctype_digit($stock)) {
    $errores[] = 'El stock debe ser un entero positivo.';
}
if ($stock_min !== '' && !ctype_digit($stock_min)) {
    $errores[] = 'El stock minimo debe ser un entero positivo.';
}
if ($stock_max !== '' && (!ctype_digit($stock_max))) {
    $errores[] = 'La capacidad maxima del estante debe ser un entero positivo (0 = sin tope).';
}
if ($venc !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $venc)) {
    $errores[] = 'La fecha de vencimiento no tiene un formato valido.';
    $venc = '';
}
// v12: el primer lote de un medicamento nuevo es una entrada al almacén:
// se le aplican las reglas de vencimiento de la entrada (obligatorio y
// días mínimos). La ubicación y la nota no se exigen aquí.
if (!$es_edicion && ctype_digit($stock) && (int) $stock > 0) {
    $r_ent = entrada_reglas();
    if ($r_ent['req_venc'] && $venc === '') {
        $errores[] = 'La fecha de vencimiento del primer lote es obligatoria (regla de entrada).';
    } elseif ($venc !== '' && $r_ent['venc_min_dias'] !== null
              && $venc < date('Y-m-d', strtotime('+' . (int) $r_ent['venc_min_dias'] . ' days'))) {
        $errores[] = 'El primer lote debe vencer dentro de ' . (int) $r_ent['venc_min_dias'] . ' días o más (regla de entrada).';
    }
}

// v10: IVA del producto y forma de venta
$iva_tipo   = (string) ($_POST['iva_tipo'] ?? 'categoria');
$iva_pct_in = trim((string) ($_POST['iva_porcentaje'] ?? ''));
$venta_tipo = ($_POST['venta_tipo'] ?? 'individual') === 'paquete' ? 'paquete' : 'individual';
$uni_paq_in = trim((string) ($_POST['unidades_por_paquete'] ?? ''));
$pu_in      = trim((string) ($_POST['precio_unidad'] ?? ''));
$iva_pct = null; $uni_paq = null; $precio_unidad = null;
if (!isset(iva_tipos()[$iva_tipo])) {
    $errores[] = 'El tipo de IVA no es valido.';
    $iva_tipo = 'categoria';
}
if ($iva_tipo === 'personalizado') {
    if (!preg_match('/^\d{1,3}(\.\d{1,2})?$/', $iva_pct_in) || (float) $iva_pct_in > 100) {
        $errores[] = 'Escribe el % de IVA personalizado (entre 0 y 100, hasta 2 decimales).';
    } else {
        $iva_pct = (float) $iva_pct_in;
    }
}
if ($venta_tipo === 'paquete') {
    if (!ctype_digit($uni_paq_in) || (int) $uni_paq_in < 2 || (int) $uni_paq_in > 10000) {
        $errores[] = 'Un paquete debe traer entre 2 y 10000 unidades.';
    } else {
        $uni_paq = (int) $uni_paq_in;
    }
    if ($pu_in !== '') {
        if (!preg_match('/^\d{1,10}(\.\d{1,2})?$/', $pu_in) || (float) $pu_in <= 0) {
            $errores[] = 'El precio por unidad suelta debe ser un numero mayor que 0 con hasta 2 decimales.';
        } else {
            $precio_unidad = (float) $pu_in;
        }
    }
}

// Categoria debe existir
if ($categoria_id > 0) {
    $cs = conexion()->prepare('SELECT 1 FROM categoria WHERE categoria_id = :id');
    $cs->execute([':id' => $categoria_id]);
    if (!$cs->fetchColumn()) {
        $errores[] = 'La categoria seleccionada no existe.';
    }
}

// Codigo unico
if (empty($errores)) {
    $sql = 'SELECT producto_id FROM producto WHERE producto_codigo = :c';
    $par = [':c' => $codigo];
    if ($es_edicion) {
        $sql .= ' AND producto_id <> :id';
        $par[':id'] = $id;
    }
    $cs = conexion()->prepare($sql);
    $cs->execute($par);
    if ($cs->fetchColumn()) {
        $errores[] = 'Ya existe otro medicamento con ese codigo de barras.';
    }
}

if (!empty($errores)) {
    foreach ($errores as $e) {
        flash('danger', $e);
    }
    redirigir($es_edicion ? "../index.php?vista=producto_form&id=$id" : '../index.php?vista=asignaciones&medicamento=nuevo');
}

// -----------------------------------------------------------
//  Imagen
// -----------------------------------------------------------
$foto_nueva = '';
$foto_error = null;
if (isset($_FILES['producto_foto']) && $_FILES['producto_foto']['size'] > 0) {
    $foto_nueva = procesar_imagen($_FILES['producto_foto'], $nombre, $foto_error);
    if ($foto_error) {
        flash('danger', $foto_error);
        redirigir($es_edicion ? "../index.php?vista=producto_form&id=$id" : '../index.php?vista=asignaciones&medicamento=nuevo');
    }
}

// -----------------------------------------------------------
//  Guardar (INSERT o UPDATE) dentro de una transaccion
// -----------------------------------------------------------
$pdo = conexion();
try {
    $pdo->beginTransaction();
    // Detectar si la columna 'productor_id' existe en la tabla 'producto'.
    $hasProductorCol = false;
    try {
        $colStmt = $pdo->query("SHOW COLUMNS FROM producto LIKE 'productor_id'");
        $hasProductorCol = ($colStmt && $colStmt->rowCount() > 0);
    } catch (Exception $e) {
        $hasProductorCol = false;
    }

    if ($es_edicion) {
        // Stock anterior para registrar movimiento
        $cs = $pdo->prepare('SELECT producto_stock, producto_foto FROM producto WHERE producto_id = :id');
        $cs->execute([':id' => $id]);
        $previo = $cs->fetch();
        $stock_anterior = (int) ($previo['producto_stock'] ?? 0);
        $foto_anterior  = $previo['producto_foto']  ?? '';

        // v16: valores de la ficha antes de editar, para el detalle de la bitácora
        $cs = $pdo->prepare(
            'SELECT producto_codigo, producto_nombre, producto_precio, producto_precio_bs,
                    producto_stock_minimo, categoria_id, concentracion, laboratorio,
                    presentacion, fecha_vencimiento, principio_activo, registro_sanitario,
                    via_administracion
               FROM producto WHERE producto_id = :id'
        );
        $cs->execute([':id' => $id]);
        $previo_ficha = $cs->fetch() ?: [];

        $foto_final = $foto_nueva !== '' ? $foto_nueva : $foto_anterior;

        // Construir UPDATE condicionalmente si la columna productor_id existe
        if ($hasProductorCol) {
            $up = $pdo->prepare(
                'UPDATE producto SET
                    producto_codigo       = :codigo,
                    producto_nombre       = :nombre,
                    producto_precio       = :precio,
                    producto_precio_bs    = :preciobs,
                    producto_stock        = :stock,
                    producto_stock_minimo = :smin,
                    producto_descripcion  = :desc,
                    principio_activo      = :pa,
                    concentracion         = :cc,
                    laboratorio           = :lab,
                    productor_id          = :prdtor,
                    fecha_vencimiento     = :venc,
                    registro_sanitario    = :reg,
                    requiere_receta       = :rec,
                    categoria_id          = :cat,
                    producto_foto         = :foto,
                    lote                  = :lote,
                    presentacion          = :pres,
                    via_administracion    = :via,
                    ubicacion             = :ubic
                 WHERE producto_id = :id'
            );
            $up->execute([
                ':codigo' => $codigo,
                ':nombre' => $nombre,
                ':precio' => $precio,
                ':preciobs' => $precio_bs ?: null,
                ':stock'  => (int) $stock,
                ':smin'   => (int) $stock_min,
                ':desc'   => $descripcion ?: null,
                ':pa'     => $principio   ?: null,
                ':cc'     => $concentr    ?: null,
                ':lab'    => $lab         ?: null,
                ':prdtor' => $productor_id ?: null,
                ':venc'   => $venc        ?: null,
                ':reg'    => $reg_sanit   ?: null,
                ':rec'    => $receta,
                ':cat'    => $categoria_id,
                ':foto'   => $foto_final ?: null,
                ':id'     => $id,
                ':lote'   => $lote        ?: null,
                ':pres'   => $presentacion?: null,
                ':via'    => $via_admin   ?: null,
                ':ubic'   => $ubicacion   ?: null,
            ]);
        } else {
            // Sin productor_id en esquema: omitir esa columna de la consulta
            $up = $pdo->prepare(
                'UPDATE producto SET
                    producto_codigo       = :codigo,
                    producto_nombre       = :nombre,
                    producto_precio       = :precio,
                    producto_precio_bs    = :preciobs,
                    producto_stock        = :stock,
                    producto_stock_minimo = :smin,
                    producto_descripcion  = :desc,
                    principio_activo      = :pa,
                    concentracion         = :cc,
                    laboratorio           = :lab,
                    fecha_vencimiento     = :venc,
                    registro_sanitario    = :reg,
                    requiere_receta       = :rec,
                    categoria_id          = :cat,
                    producto_foto         = :foto,
                    lote                  = :lote,
                    presentacion          = :pres,
                    via_administracion    = :via,
                    ubicacion             = :ubic
                 WHERE producto_id = :id'
            );
            $up->execute([
                ':codigo' => $codigo,
                ':nombre' => $nombre,
                ':precio' => $precio,
                ':preciobs' => $precio_bs ?: null,
                ':stock'  => (int) $stock,
                ':smin'   => (int) $stock_min,
                ':desc'   => $descripcion ?: null,
                ':pa'     => $principio   ?: null,
                ':cc'     => $concentr    ?: null,
                ':lab'    => $lab         ?: null,
                ':venc'   => $venc        ?: null,
                ':reg'    => $reg_sanit   ?: null,
                ':rec'    => $receta,
                ':cat'    => $categoria_id,
                ':foto'   => $foto_final ?: null,
                ':id'     => $id,
                ':lote'   => $lote        ?: null,
                ':pres'   => $presentacion?: null,
                ':via'    => $via_admin   ?: null,
                ':ubic'   => $ubicacion   ?: null,
            ]);
        }

        guardar_iva_venta_local($pdo, $id, $iva_tipo, $iva_pct, $venta_tipo, $uni_paq, $precio_unidad);
        guardar_stock_maximo_local($pdo, $id, (int) ($stock_max !== '' ? $stock_max : 0));

        // Sincronizar relación N:M con departamentos (solo si llegaron)
        if ($sincronizar_deps) {
            sincronizar_departamentos_local($pdo, $id, $departamentos_post);
        }

        // Registrar movimiento si cambio el stock
        if ((int) $stock !== $stock_anterior) {
            registrar_movimiento_local($pdo, $id, 'AJUSTE',
                (int) $stock - $stock_anterior, $stock_anterior, (int) $stock,
                'Ajuste por edicion', $u['id']);
        }

        // Borrar imagen anterior si fue reemplazada
        if ($foto_nueva !== '' && $foto_anterior !== '' && $foto_anterior !== $foto_nueva) {
            eliminar_imagen($foto_anterior);
        }

        $pdo->commit();

        // v16: la edición de la ficha queda en la bitácora, con los campos que cambiaron
        $cambios = aud_campos_cambiados($previo_ficha, [
            'producto_codigo'       => ['código', $codigo],
            'producto_nombre'       => ['nombre', $nombre],
            'producto_precio'       => ['precio', $precio],
            'producto_precio_bs'    => ['precio Bs.', $precio_bs ?: null],
            'producto_stock_minimo' => ['mínimo', (int) $stock_min],
            'categoria_id'          => ['categoría', $categoria_id],
            'concentracion'         => ['concentración', $concentr ?: null],
            'laboratorio'           => ['laboratorio', $lab ?: null],
            'presentacion'          => ['presentación', $presentacion ?: null],
            'fecha_vencimiento'     => ['vencimiento', $venc ?: null],
            'principio_activo'      => ['principio activo', $principio ?: null],
            'registro_sanitario'    => ['registro sanitario', $reg_sanit ?: null],
            'via_administracion'    => ['vía de administración', $via_admin ?: null],
        ]);

        aud_registrar('medicamentos', 'editar',
            'Editó el medicamento «' . $nombre . '»' . ($cambios ? ' (' . implode(', ', array_keys($cambios)) . ')' : ''),
            [
                'referencia_id' => $id,
                'detalle'       => ['campos' => $cambios],
            ]);

        flash('success', 'Medicamento "' . $nombre . '" actualizado correctamente.');
        redirigir('../index.php?vista=productos');
    }

    // INSERT — incluir productor_id solo si existe la columna en el esquema
    if ($hasProductorCol) {
        $ins = $pdo->prepare(
            'INSERT INTO producto
                (producto_codigo, producto_nombre, producto_precio, producto_precio_bs, producto_stock,
                 producto_stock_minimo, producto_descripcion, principio_activo,
                 concentracion, laboratorio, productor_id, fecha_vencimiento, registro_sanitario,
                 requiere_receta, categoria_id, usuario_id, producto_foto,
                 lote, presentacion, via_administracion, ubicacion)
             VALUES
                (:codigo, :nombre, :precio, :preciobs, :stock, :smin, :desc, :pa, :cc, :lab, :prdtor,
                 :venc, :reg, :rec, :cat, :uid, :foto, :lote, :pres, :via, :ubic)'
        );
        $ins->execute([
            ':codigo' => $codigo,
            ':nombre' => $nombre,
            ':precio' => $precio,
            ':preciobs' => $precio_bs ?: null,
            ':stock'  => (int) $stock,
            ':smin'   => (int) $stock_min,
            ':desc'   => $descripcion ?: null,
            ':pa'     => $principio   ?: null,
            ':cc'     => $concentr    ?: null,
            ':lab'    => $lab         ?: null,
            ':prdtor' => $productor_id ?: null,
            ':venc'   => $venc        ?: null,
            ':reg'    => $reg_sanit   ?: null,
            ':rec'    => $receta,
            ':cat'    => $categoria_id,
            ':uid'    => $u['id'],
            ':foto'   => $foto_nueva ?: null,
            ':lote'   => $lote        ?: null,
            ':pres'   => $presentacion?: null,
            ':via'    => $via_admin   ?: null,
            ':ubic'   => $ubicacion   ?: null,
        ]);
    } else {
        $ins = $pdo->prepare(
            'INSERT INTO producto
                (producto_codigo, producto_nombre, producto_precio, producto_precio_bs, producto_stock,
                 producto_stock_minimo, producto_descripcion, principio_activo,
                 concentracion, laboratorio, fecha_vencimiento, registro_sanitario,
                 requiere_receta, categoria_id, usuario_id, producto_foto,
                 lote, presentacion, via_administracion, ubicacion)
             VALUES
                (:codigo, :nombre, :precio, :preciobs, :stock, :smin, :desc, :pa, :cc, :lab,
                 :venc, :reg, :rec, :cat, :uid, :foto, :lote, :pres, :via, :ubic)'
        );
        $ins->execute([
            ':codigo' => $codigo,
            ':nombre' => $nombre,
            ':precio' => $precio,
            ':preciobs' => $precio_bs ?: null,
            ':stock'  => (int) $stock,
            ':smin'   => (int) $stock_min,
            ':desc'   => $descripcion ?: null,
            ':pa'     => $principio   ?: null,
            ':cc'     => $concentr    ?: null,
            ':lab'    => $lab         ?: null,
            ':venc'   => $venc        ?: null,
            ':reg'    => $reg_sanit   ?: null,
            ':rec'    => $receta,
            ':cat'    => $categoria_id,
            ':uid'    => $u['id'],
            ':foto'   => $foto_nueva ?: null,
            ':lote'   => $lote        ?: null,
            ':pres'   => $presentacion?: null,
            ':via'    => $via_admin   ?: null,
            ':ubic'   => $ubicacion   ?: null,
        ]);
    }
    $nuevo_id = (int) $pdo->lastInsertId();
    guardar_iva_venta_local($pdo, $nuevo_id, $iva_tipo, $iva_pct, $venta_tipo, $uni_paq, $precio_unidad);
    guardar_stock_maximo_local($pdo, $nuevo_id, (int) ($stock_max !== '' ? $stock_max : 0));

    // v5: el stock inicial se registra como la PRIMERA ASIGNACION (lote)
    // del medicamento. A partir de aqui el inventario se maneja por lotes.
    if ((int) $stock > 0 || $lote !== '') {
        $lote_codigo = $lote !== '' ? $lote : 'L-' . date('Ymd');
        $pdo->prepare(
            'INSERT INTO producto_lote
                (producto_id, lote_codigo, fecha_vencimiento, cantidad_inicial, cantidad_actual,
                 ubicacion, usuario_id, lote_nota)
             VALUES (:p, :c, :v, :ci, :ca, :ub, :u, :n)'
        )->execute([
            ':p'  => $nuevo_id,
            ':c'  => $lote_codigo,
            ':v'  => $venc ?: null,
            ':ci' => (int) $stock,
            ':ca' => (int) $stock,
            ':ub' => $ubicacion ?: null,
            ':u'  => $u['id'],
            ':n'  => 'Asignacion inicial al registrar el medicamento',
        ]);
        $lote_id = (int) $pdo->lastInsertId();

        if ((int) $stock > 0) {
            inv_registrar_movimiento($pdo, $nuevo_id, $lote_id, 'ENTRADA',
                (int) $stock, 0, (int) $stock,
                'Registro inicial · lote ' . $lote_codigo, (int) $u['id']);
        }
        inv_sincronizar_producto($pdo, $nuevo_id);
    }

    // Sincronizar relación N:M con departamentos (solo si llegaron)
    if ($sincronizar_deps) {
        sincronizar_departamentos_local($pdo, $nuevo_id, $departamentos_post);
    }

    $pdo->commit();

    // v16: el alta del medicamento queda en la bitácora
    aud_registrar('medicamentos', 'crear',
        'Registró el medicamento «' . $nombre . '» (código ' . $codigo . ') con '
        . (int) $stock . ' unidad' . ((int) $stock === 1 ? '' : 'es') . ' en el almacén',
        [
            'referencia_id' => $nuevo_id,
            'detalle'       => [
                'codigo'    => $codigo,
                'precio'    => (float) $precio,
                'stock'     => (int) $stock,
                'lote'      => $lote ?: null,
                'categoria' => $categoria_id,
            ],
        ]);

    // v13: el alta se hace en Asignaciones: se vuelve ahí, con los lotes del nuevo medicamento
    flash('success', 'Medicamento "' . $nombre . '" registrado correctamente. Su primer lote quedó en el almacén: '
        . 'usa «Trasladar» para pasarlo a un departamento y que aparezca en la ventana Productos.');
    redirigir('../index.php?vista=asignaciones&producto=' . $nuevo_id);

} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($foto_nueva !== '') {
        eliminar_imagen($foto_nueva);
    }
    flash('danger', 'No se pudo guardar el medicamento: ' . $e->getMessage());
    redirigir($es_edicion ? "../index.php?vista=producto_form&id=$id" : '../index.php?vista=asignaciones&medicamento=nuevo');
}

/**
 * Inserta un movimiento dentro de la transaccion en curso.
 */
function registrar_movimiento_local(
    PDO $pdo, int $producto_id, string $tipo,
    int $cantidad, int $anterior, int $nuevo,
    string $motivo, int $usuario_id
): void {
    $stmt = $pdo->prepare(
        'INSERT INTO movimiento_inventario
            (producto_id, tipo_movimiento, cantidad, stock_anterior, stock_nuevo, motivo, usuario_id)
         VALUES
            (:p, :t, :c, :sa, :sn, :m, :u)'
    );
    $stmt->execute([
        ':p'  => $producto_id,
        ':t'  => $tipo,
        ':c'  => $cantidad,
        ':sa' => $anterior,
        ':sn' => $nuevo,
        ':m'  => $motivo,
        ':u'  => $usuario_id,
    ]);
}

/**
 * v10: guarda el IVA del producto y si se vende individual o por paquete.
 */
function guardar_iva_venta_local(PDO $pdo, int $producto_id, string $iva_tipo, ?float $iva_pct,
                                 string $venta_tipo, ?int $uni_paq, ?float $precio_unidad): void
{
    $pdo->prepare(
        'UPDATE producto SET iva_tipo = :t, iva_porcentaje = :p, venta_tipo = :v,
                unidades_por_paquete = :u, precio_unidad = :pu
          WHERE producto_id = :id'
    )->execute([
        ':t' => $iva_tipo, ':p' => $iva_pct, ':v' => $venta_tipo,
        ':u' => $uni_paq, ':pu' => $precio_unidad, ':id' => $producto_id,
    ]);
}

/**
 * v18: capacidad máxima del estante (referencia para las alertas;
 * 0 = sin tope definido). Se guarda aparte porque es un campo nuevo
 * que las rutas viejas del INSERT/UPDATE aún no incluyen.
 */
function guardar_stock_maximo_local(PDO $pdo, int $producto_id, int $stock_max): void
{
    $pdo->prepare('UPDATE producto SET producto_stock_maximo = :m WHERE producto_id = :id')
        ->execute([':m' => max(0, $stock_max), ':id' => $producto_id]);
}

/**
 * v16: compara la ficha guardada con los valores del formulario y
 * devuelve los campos que cambiaron: ['etiqueta' => ['antes'=>, 'ahora'=>]].
 *   $antes = fila leída de la base (clave => valor)
 *   $nuevos = [clave => [etiqueta, valor nuevo], ...]
 */
function aud_campos_cambiados(array $antes, array $nuevos): array
{
    $cambios = [];
    foreach ($nuevos as $clave => [$etiqueta, $valor]) {
        $previo = $antes[$clave] ?? null;
        if ((string) ($previo ?? '') !== (string) ($valor ?? '')) {
            $cambios[$etiqueta] = ['antes' => $previo, 'ahora' => $valor];
        }
    }
    return $cambios;
}

/**
 * Sincroniza la relación N:M producto<->departamento.
 * Borra las asignaciones previas e inserta las que vengan del formulario.
 * Se ejecuta dentro de la transacción en curso (ningún commit propio).
 */
function sincronizar_departamentos_local(PDO $pdo, int $producto_id, array $depIds): void
{
    $del = $pdo->prepare('DELETE FROM producto_departamento WHERE producto_id = :p');
    $del->execute([':p' => $producto_id]);

    if (empty($depIds)) {
        return;
    }

    $ins = $pdo->prepare(
        'INSERT IGNORE INTO producto_departamento (producto_id, departamento_id)
         VALUES (:p, :d)'
    );
    foreach ($depIds as $dep) {
        $ins->execute([':p' => $producto_id, ':d' => (int) $dep]);
    }
}
