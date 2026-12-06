<?php
/**
 * vistas/producto_form.php
 * Formulario de alta y edicion de medicamentos.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';

$u = usuario_actual();
$es_admin     = ($u['admin'] ?? false);
$es_agregador = ($u['agregador'] ?? false);
$puede_editar = $es_admin || $es_agregador;
$solo_lectura = !$puede_editar;

// Los clientes solo pueden ver productos existentes, no crear nuevos
if ($solo_lectura && empty($_GET['id'])) {
    flash('warning', 'No tienes permisos para crear medicamentos.');
    redirigir('index.php?vista=productos');
}

$id        = isset($_GET['id']) && ctype_digit((string) $_GET['id']) ? (int) $_GET['id'] : 0;
$editando  = $id > 0;
$producto  = [
    'producto_id'           => 0,
    'producto_codigo'       => '',
    'producto_nombre'       => '',
    'producto_precio'       => '',
    'producto_precio_bs'    => '',
    'producto_stock'        => '',
    'producto_stock_minimo' => STOCK_MINIMO,
    'producto_stock_maximo' => 0,
    'producto_descripcion'  => '',
    'principio_activo'      => '',
    'concentracion'         => '',
    'laboratorio'           => '',
    'fecha_vencimiento'     => '',
    'registro_sanitario'    => '',
    'requiere_receta'       => 0,
    'categoria_id'          => '',
    'producto_foto'         => '',
    'lote'                  => '',
    'presentacion'          => '',
    'via_administracion'    => '',
    'ubicacion'             => '',
];

if ($editando) {
    $stmt = conexion()->prepare('SELECT * FROM producto WHERE producto_id = :id');
    $stmt->execute([':id' => $id]);
    $fila = $stmt->fetch();
    if (!$fila) {
        flash('danger', 'El medicamento solicitado no existe.');
        redirigir('index.php?vista=productos');
    }
    // Defensive merge: si la columna producto_precio_bs (u otra) aun no
    // existe en la BD, se conserva el valor por defecto del array y se
    // evita el "Undefined array key" en la linea del input precio_bs.
    $producto = array_merge($producto, $fila);
}

// ── Catálogos del módulo (Productores y Departamentos) ──────
$productores = conexion()
    ->query('SELECT productor_id, productor_nombre, productor_pais
             FROM productores WHERE productor_activo = 1
             ORDER BY productor_nombre')
    ->fetchAll();

$productor_seleccionado = isset($producto['productor_id'])
    ? (int) $producto['productor_id'] : 0;

// ── v5: Asignaciones (lotes) del medicamento ────────────────
// El stock, el lote, el vencimiento y la ubicación ya no se editan
// en esta ficha: pertenecen a las asignaciones del medicamento.
$lotes_producto = $editando ? inv_lotes_de_producto(conexion(), $id) : [];
?>


<?php
// v13: el alta de medicamentos vive en Gestión › Asignaciones, que incluye este
// archivo con $en_asignaciones = true (ya trae su propio encabezado)
$en_asignaciones = !empty($en_asignaciones);
$url_volver      = $en_asignaciones ? 'index.php?vista=asignaciones' : 'index.php?vista=productos';
?>
<?php if (!$en_asignaciones): ?>
<!-- PAGE HEADER -->
<div class="d-flex align-items-center justify-content-between flex-wrap gap-3 mb-4">
    <div>
        <h1 class="fd-section-title mb-1">
            <i class="fas fa-<?= $editando ? 'edit' : 'plus-circle' ?> me-2"></i>
            <?= $editando ? 'Editar medicamento' : 'Registrar nuevo medicamento' ?>
        </h1>
        <p class="fd-section-subtitle mb-0">
            <?= $editando
                ? 'Modificando: <strong>' . e($producto['producto_nombre']) . '</strong>'
                : 'Complete los datos del medicamento' ?>
        </p>
    </div>
    <a class="btn btn-outline-secondary px-3 py-2" href="index.php?vista=productos">
        <i class="fas fa-arrow-left me-2"></i> Volver al listado
    </a>
</div>
<?php endif; ?>

<!-- FORM CARD -->
<div class="fd-form-card">
    <div class="fd-form-card__header">
        <h2 class="fd-form-card__title">
            <i class="fas fa-pills me-2"></i>
            <?= $editando ? 'Datos del medicamento' : 'Nuevo medicamento' ?>
        </h2>
        <p class="fd-form-card__subtitle">Los campos marcados con * son obligatorios</p>
    </div>

    <div class="fd-form-card__body">
        <form method="POST" action="php/producto_guardar.php" enctype="multipart/form-data"
              onsubmit="return validar();" id="formProducto"
              data-hoy="<?= e(date('Y-m-d')) ?>"
              data-max-foto-kb="<?= (int) UPLOAD_MAX_KB ?>"
              data-url-codigo="php/producto_codigo_disponible.php"
              data-producto-id="<?= (int) $producto['producto_id'] ?>">
            <?= csrf_input() ?>
            <input type="hidden" name="id" value="<?= (int) $producto['producto_id'] ?>">

            <!-- SECCIÓN: Identificación -->
            <div class="mb-4 pb-3" style="border-bottom:1px solid var(--borde-color)">
                <h6 style="font-family:var(--fuente-titulo);font-weight:700;color:var(--fd-azul);margin-bottom:1rem">
                    <i class="fas fa-barcode me-2"></i> Identificación
                </h6>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label fw-semibold" for="producto_codigo">Código de barras *</label>
                        <div class="input-group">
                            <span class="input-group-text" style="background:var(--fondo-input);border-color:var(--borde-color);color:var(--fd-azul)">
                                <i class="fas fa-barcode"></i>
                            </span>
                            <input class="form-control" type="text" id="producto_codigo"
                                   name="producto_codigo"
                                   value="<?= e($producto['producto_codigo']) ?>"
                                   maxlength="13" pattern="\d{1,13}" required
                                   placeholder="Ej: 7501234567890">
                        </div>
                        <div class="form-text">Hasta 13 dígitos numéricos.</div>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label fw-semibold" for="producto_nombre">Nombre del medicamento *</label>
                        <div class="input-group">
                            <span class="input-group-text" style="background:var(--fondo-input);border-color:var(--borde-color);color:var(--fd-azul)">
                                <i class="fas fa-pills"></i>
                            </span>
                            <input class="form-control" type="text" id="producto_nombre"
                                   name="producto_nombre"
                                   data-validar="producto_nombre" data-validar-param-excluir="<?= (int) $producto['producto_id'] ?>"
                                   data-validar-campo-concentracion="input[name=concentracion]"
                                   value="<?= e($producto['producto_nombre']) ?>"
                                   maxlength="120" required
                                   placeholder="Ej: Acetaminofén 500mg">
                        </div>
                    </div>
                </div>
            </div>

            <!-- SECCIÓN: Clasificación y Precio -->
            <div class="mb-4 pb-3" style="border-bottom:1px solid var(--borde-color)">
                <h6 style="font-family:var(--fuente-titulo);font-weight:700;color:var(--fd-azul);margin-bottom:1rem">
                    <i class="fas fa-tag me-2"></i> Clasificación y Precio
                </h6>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Categoría *</label>
                        <select class="form-select" name="categoria_id" id="select-categoria" required>
                            <option value="">Seleccionar...</option>
                            <?php foreach (listar_categorias() as $cat): ?>
                                <option value="<?= (int) $cat['categoria_id'] ?>"
                                    <?= (int) $producto['categoria_id'] === (int) $cat['categoria_id']
                                        ? 'selected' : '' ?>>
                                    <?= e($cat['categoria_nombre']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <?php if ($puede_editar): ?>
                        <div class="form-text">
                            <a href="index.php?vista=categorias" target="_blank" rel="noopener">Administrar categorías</a>
                        </div>
                        <?php endif; ?>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Stock total</label>
                        <div class="input-group">
                            <span class="input-group-text" style="background:var(--fondo-input);border-color:var(--borde-color);color:var(--fd-azul)">
                                <i class="fas fa-cubes"></i>
                            </span>
                            <input class="form-control" type="text" disabled
                                   value="<?= $editando ? (int) $producto['producto_stock'] . ' unidades' : '' ?>"
                                   placeholder="Se calcula con las asignaciones">
                        </div>
                        <div class="form-text">Suma de los lotes activos. Se gestiona en la sección de asignaciones.</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Stock mínimo</label>
                        <div class="input-group">
                            <span class="input-group-text" style="background:var(--fondo-input);border-color:var(--borde-color);color:#EA580C">
                                <i class="fas fa-exclamation-circle"></i>
                            </span>
                            <input class="form-control" type="number" name="producto_stock_minimo"
                                   value="<?= e((string) $producto['producto_stock_minimo']) ?>"
                                   min="0"
                                   placeholder="10">
                        </div>
                        <div class="form-text">Avisa cuando el estante baja de esta cantidad.</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Capacidad máx. del estante</label>
                        <div class="input-group">
                            <span class="input-group-text" style="background:var(--fondo-input);border-color:var(--borde-color);color:#0284C7">
                                <i class="fas fa-boxes-stacked"></i>
                            </span>
                            <input class="form-control" type="number" name="producto_stock_maximo"
                                   value="<?= e((string) ($producto['producto_stock_maximo'] ?? 0)) ?>"
                                   min="0"
                                   placeholder="0">
                        </div>
                        <div class="form-text">0 = sin tope. Referencia en Alertas de Stock.</div>
                    </div>
                </div>

                <!-- Calculadora Dólares / Bolívares -->
                <div class="row g-3 mt-1">
                    <?php $tasa_actual = obtener_tasa_cambio_global(); ?>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold" for="tasa_cambio">Tasa de Cambio (Bs/USD)</label>
                        <div class="input-group">
                            <span class="input-group-text" style="background:var(--fondo-input);border-color:var(--borde-color);color:var(--texto-secundario);font-weight:700">Bs</span>
                            <!-- La tasa es solo lectura aquí; se gestiona en Gestión > Tasación -->
                            <input class="form-control" type="number" id="tasa_cambio"
                                   value="<?= number_format($tasa_actual, 2, '.', '') ?>" step="0.01" min="0"
                                   readonly>
                        </div>
                        <div class="form-text">
                            Tasa del día. Se administra en <a href="index.php?vista=tasacion" target="_blank" rel="noopener">Gestión &rsaquo; Tasación</a>.
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold" for="precio_usd">Precio en Dólares (USD) *</label>
                        <div class="input-group">
                            <span class="input-group-text" style="background:var(--fondo-input);border-color:var(--borde-color);color:var(--fd-verde);font-weight:700">$</span>
                            <input class="form-control" type="number" name="producto_precio" id="precio_usd"
                                   value="<?= e((string) $producto['producto_precio']) ?>"
                                   step="0.01" min="0" required
                                   placeholder="0.00">
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold" for="precio_bs">Precio en Bolívares (Bs)</label>
                        <div class="input-group">
                            <span class="input-group-text" style="background:var(--fondo-input);border-color:var(--borde-color);color:var(--fd-azul);font-weight:700">Bs</span>
                            <input class="form-control" type="number" name="producto_precio_bs" id="precio_bs"
                                   value="<?= e((string) $producto['producto_precio_bs']) ?>"
                                   step="0.01" min="0"
                                   placeholder="0.00">
                        </div>
                        <div class="form-text">Precio <strong>sin IVA</strong>. El IVA se suma al vender.</div>
                    </div>
                </div>
            </div>

            <?php
            // v10: IVA del producto y forma de venta (individual o paquete)
            $iva_tipo_sel  = (string) ($producto['iva_tipo'] ?? 'categoria');
            $venta_tipo    = (string) ($producto['venta_tipo'] ?? 'individual');
            // v12: % de IVA de cada categoría (para "Según su categoría")
            $iva_cats      = array_map(fn($c) => $c['pct'], categorias_iva());
            $iva_fijos     = [];
            foreach (iva_tipos() as $cod => $t) { $iva_fijos[$cod] = $t[1]; }
            ?>
            <!-- SECCIÓN (v10): IVA y presentación de venta -->
            <div class="mb-4 pb-3" style="border-bottom:1px solid var(--borde-color)" id="seccion-iva"
                 data-iva-general="<?= (float) IVA_ALICUOTA_GENERAL ?>"
                 data-iva-cats="<?= e(json_encode((object) $iva_cats)) ?>"
                 data-iva-fijos="<?= e(json_encode($iva_fijos)) ?>">
                <h6 style="font-family:var(--fuente-titulo);font-weight:700;color:var(--fd-azul);margin-bottom:1rem">
                    <i class="fas fa-percent me-2"></i> IVA y presentación de venta
                </h6>
                <div class="row g-3">
                    <div class="col-md-5">
                        <label class="form-label fw-semibold" for="iva_tipo">IVA del producto</label>
                        <select class="form-select" name="iva_tipo" id="iva_tipo">
                            <?php foreach (iva_tipos() as $cod => $t): ?>
                                <option value="<?= e($cod) ?>" <?= $iva_tipo_sel === $cod ? 'selected' : '' ?>><?= e($t[0]) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div class="form-text" id="iva-cat-texto">"Según su categoría" usa el IVA del grupo (Gestión &rsaquo; Configuración &rsaquo; IVA por categoría).</div>
                    </div>
                    <div class="col-md-3" id="grupo-iva-pct">
                        <label class="form-label fw-semibold" for="iva_porcentaje">% de IVA personalizado</label>
                        <div class="input-group">
                            <input class="form-control" type="number" name="iva_porcentaje" id="iva_porcentaje"
                                   value="<?= e((string) ($producto['iva_porcentaje'] ?? '')) ?>"
                                   step="0.01" min="0" max="100" placeholder="Ej: 12">
                            <span class="input-group-text">%</span>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Se vende como</label>
                        <div class="d-flex gap-3 mt-2">
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="venta_tipo" value="individual"
                                       id="vt_individual" <?= $venta_tipo !== 'paquete' ? 'checked' : '' ?>>
                                <label class="form-check-label fw-semibold" for="vt_individual">Producto individual</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="venta_tipo" value="paquete"
                                       id="vt_paquete" <?= $venta_tipo === 'paquete' ? 'checked' : '' ?>>
                                <label class="form-check-label fw-semibold" for="vt_paquete">Paquete</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="row g-3 mt-1" id="grupo-paquete">
                    <div class="col-md-4">
                        <label class="form-label fw-semibold" for="unidades_por_paquete">Unidades por paquete *</label>
                        <input class="form-control" type="number" name="unidades_por_paquete" id="unidades_por_paquete"
                               value="<?= e((string) ($producto['unidades_por_paquete'] ?? '')) ?>"
                               min="2" max="10000" step="1" placeholder="Ej: 10">
                        <div class="form-text">El precio en dólares de arriba es el del paquete completo. El stock se cuenta en unidades.</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold" for="precio_unidad">Precio por unidad suelta (USD, sin IVA)</label>
                        <div class="input-group">
                            <span class="input-group-text" style="color:var(--fd-verde);font-weight:700">$</span>
                            <input class="form-control" type="number" name="precio_unidad" id="precio_unidad"
                                   value="<?= e((string) ($producto['precio_unidad'] ?? '')) ?>"
                                   step="0.01" min="0" placeholder="Vacío = solo se vende el paquete">
                        </div>
                        <div class="form-text">Déjalo vacío si no vendes unidades sueltas.</div>
                    </div>
                </div>
                <div class="alert alert-light border mt-3 mb-0 py-2" id="iva-resumen" style="font-size:.9rem"></div>
            </div>

            <!-- SECCIÓN: Información Farmacéutica -->
            <div class="mb-4 pb-3" style="border-bottom:1px solid var(--borde-color)">
                <h6 style="font-family:var(--fuente-titulo);font-weight:700;color:var(--fd-azul);margin-bottom:1rem">
                    <i class="fas fa-flask me-2"></i> Información Farmacéutica
                </h6>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Principio activo</label>
                        <input class="form-control" type="text" name="principio_activo"
                               value="<?= e($producto['principio_activo']) ?>" maxlength="120"
                               placeholder="Ej: Paracetamol">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Concentración</label>
                        <input class="form-control" type="text" name="concentracion"
                               placeholder="Ej: 500 mg, 10 ml..."
                               value="<?= e($producto['concentracion']) ?>" maxlength="60">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Laboratorio</label>
                        <input class="form-control" type="text" name="laboratorio"
                               value="<?= e($producto['laboratorio']) ?>" maxlength="120"
                               placeholder="Ej: Bayer, Pfizer">
                    </div>
                </div>
                <div class="row g-3 mt-1">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">
                            <i class="fas fa-industry me-1" style="color:var(--fd-verde)"></i>
                            Productor / Origen
                        </label>
                        <?php if (empty($productores)): ?>
                            <div class="alert alert-warning mb-0" role="alert">
                                Aún no hay productores creados.
                                <a href="organizacion.php?tab=productores" target="_blank" rel="noopener">Crea el primero</a>.
                            </div>
                        <?php else: ?>
                            <select class="form-select" name="productor_id" aria-label="Productor">
                                <option value="">— Sin productor asignado —</option>
                                <?php foreach ($productores as $pr): ?>
                                    <option value="<?= (int) $pr['productor_id'] ?>"
                                        <?= $productor_seleccionado === (int) $pr['productor_id'] ? 'selected' : '' ?>>
                                        <?= e($pr['productor_nombre']) ?>
                                        <?= !empty($pr['productor_pais']) ? '· ' . e($pr['productor_pais']) : '' ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        <?php endif; ?>
                        <div class="form-text">
                            Laboratorio o productor del cual proviene este medicamento.
                            <a href="organizacion.php?tab=productores" target="_blank" rel="noopener">Administrar productores</a>.
                        </div>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Presentación</label>
                        <input class="form-control" type="text" name="presentacion"
                               value="<?= e($producto['presentacion']) ?>" maxlength="100"
                               placeholder="Ej: Caja con 30 tabletas">
                    </div>
                </div>
                <div class="row g-3 mt-1">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Vía de administración</label>
                        <input class="form-control" type="text" name="via_administracion"
                               value="<?= e($producto['via_administracion']) ?>" maxlength="50"
                               placeholder="Ej: Oral, Tópica, Intravenosa">
                    </div>
                </div>
            </div>

            <!-- ══════════════════════════════════════════════════════
                 SECCIÓN (v5): ASIGNACIÓN / LOTES
                 El inventario (stock, lote, vencimiento, ubicación) se
                 maneja aparte de la ficha del medicamento.
                   · Al CREAR  → se registra la asignación inicial.
                   · Al EDITAR → se listan los lotes y se gestionan en
                                 la vista "Asignaciones".
                 ══════════════════════════════════════════════════════ -->
            <div class="mb-4 pb-3" style="border-bottom:1px solid var(--borde-color)">
                <?php if (!$editando): ?>
                <h6 style="font-family:var(--fuente-titulo);font-weight:700;color:var(--fd-azul);margin-bottom:.4rem">
                    <i class="fas fa-box me-2"></i> Asignación inicial (primer lote)
                </h6>
                <p class="form-text mt-0 mb-3">
                    Existencias con las que entra el medicamento. Después podrás registrar más lotes
                    (con otro vencimiento o ubicación) desde <strong>Asignaciones</strong>, sin tocar esta ficha.
                </p>
                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Stock inicial *</label>
                        <div class="input-group">
                            <span class="input-group-text" style="background:var(--fondo-input);border-color:var(--borde-color);color:var(--fd-azul)">
                                <i class="fas fa-cubes"></i>
                            </span>
                            <input class="form-control" type="number" name="producto_stock"
                                   value="<?= e((string) $producto['producto_stock']) ?>"
                                   min="0" required
                                   placeholder="0">
                        </div>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Lote</label>
                        <input class="form-control" type="text" name="lote"
                               value="<?= e($producto['lote']) ?>" maxlength="50"
                               placeholder="Ej: L-202305">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Fecha de vencimiento</label>
                        <input class="form-control" type="date" name="fecha_vencimiento" data-validar="vencimiento"
                               value="<?= e($producto['fecha_vencimiento']) ?>">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fw-semibold">Ubicación</label>
                        <input class="form-control" type="text" name="ubicacion" data-validar="ubicacion" list="lista-ubicaciones"
                               value="<?= e($producto['ubicacion']) ?>" maxlength="100"
                               placeholder="Ej: Estante A2">
                        <?php
                        // v12: ubicaciones ya usadas, para elegir de la lista y no escribirlas distinto
                        $ubicaciones_usadas = conexion()->query(
                            "SELECT DISTINCT TRIM(ubicacion) FROM producto_lote WHERE ubicacion IS NOT NULL AND TRIM(ubicacion) <> ''
                             UNION SELECT DISTINCT TRIM(ubicacion) FROM producto WHERE ubicacion IS NOT NULL AND TRIM(ubicacion) <> ''
                             ORDER BY 1"
                        )->fetchAll(PDO::FETCH_COLUMN);
                        ?>
                        <datalist id="lista-ubicaciones">
                            <?php foreach ($ubicaciones_usadas as $ub): ?><option value="<?= e($ub) ?>"><?php endforeach; ?>
                        </datalist>
                    </div>
                </div>
                <p class="form-text mt-2 mb-0">
                    Estos datos se usan después para <strong>rellenar solos</strong> la «Entrada al almacén» de este medicamento.
                </p>
                <?php else: ?>
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-2">
                    <h6 class="mb-0" style="font-family:var(--fuente-titulo);font-weight:700;color:var(--fd-azul)">
                        <i class="fas fa-boxes-stacked me-2"></i> Asignaciones (lotes) de este medicamento
                    </h6>
                    <?php if ($puede_editar): ?>
                    <div class="d-flex gap-2">
                        <a class="btn btn-sm fd-btn-outline"
                           href="index.php?vista=asignaciones&producto=<?= (int) $id ?>">
                            Gestionar asignaciones
                        </a>
                        <a class="btn btn-sm fd-btn-primary"
                           href="index.php?vista=asignaciones&nuevo=1&producto=<?= (int) $id ?>">
                            + Nueva asignación
                        </a>
                    </div>
                    <?php endif; ?>
                </div>
                <p class="form-text mt-0 mb-3">
                    El stock, el lote, el vencimiento y la ubicación se administran por lote y no se
                    modifican al guardar esta ficha.
                </p>
                <?php if (empty($lotes_producto)): ?>
                    <div class="alert alert-warning mb-0" role="alert">
                        Este medicamento aún no tiene lotes registrados (stock 0).
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0" style="font-size:.88rem">
                            <thead>
                                <tr style="color:var(--texto-secundario)">
                                    <th>Lote</th>
                                    <th>Vencimiento</th>
                                    <th class="text-center">Estado</th>
                                    <th class="text-end">Cantidad</th>
                                    <th>Ubicación</th>
                                    <th>Departamento</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($lotes_producto as $lt):
                                $estado_lt = inv_estado_lote($lt);
                            ?>
                                <tr>
                                    <td><code style="color:var(--fd-azul);font-weight:700"><?= e($lt['lote_codigo']) ?></code></td>
                                    <td><?= !empty($lt['fecha_vencimiento']) ? e(date('d/m/Y', strtotime($lt['fecha_vencimiento']))) : 'Sin fecha' ?></td>
                                    <td class="text-center">
                                        <span class="badge" style="background:<?= $estado_lt['color'] ?>;color:#fff"><?= e($estado_lt['etiqueta']) ?></span>
                                    </td>
                                    <td class="text-end fw-bold"><?= (int) $lt['cantidad_actual'] ?></td>
                                    <td><?= e($lt['ubicacion'] ?? '') ?: '—' ?></td>
                                    <td><?= e($lt['departamento_nombre'] ?? '') ?: '—' ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td colspan="3" class="text-end fw-semibold">Stock total (lotes activos)</td>
                                    <td class="text-end fw-bold" style="color:var(--fd-azul)"><?= (int) $producto['producto_stock'] ?></td>
                                    <td colspan="2"></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                <?php endif; ?>
                <?php endif; ?>
            </div>

            <!-- SECCIÓN: Regulación -->
            <div class="mb-4 pb-3" style="border-bottom:1px solid var(--borde-color)">
                <h6 style="font-family:var(--fuente-titulo);font-weight:700;color:var(--fd-azul);margin-bottom:1rem">
                    <i class="fas fa-shield-alt me-2"></i> Regulación
                </h6>
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Registro sanitario</label>
                        <input class="form-control" type="text" name="registro_sanitario"
                               value="<?= e($producto['registro_sanitario']) ?>" maxlength="60"
                               placeholder="Ej: INVIMA-2024-001">
                    </div>
                    <div class="col-md-4" id="seccion-receta">
                        <label class="form-label fw-semibold">¿Requiere receta?</label>
                        <div class="d-flex gap-3 mt-2">
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="requiere_receta"
                                       value="1" id="receta_si"
                                       <?= (int) $producto['requiere_receta'] === 1 ? 'checked' : '' ?>>
                                <label class="form-check-label fw-semibold" for="receta_si">
                                    <i class="fas fa-prescription me-1" style="color:#EA580C"></i> Sí
                                </label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="requiere_receta"
                                       value="0" id="receta_no"
                                       <?= (int) $producto['requiere_receta'] === 0 ? 'checked' : '' ?>>
                                <label class="form-check-label fw-semibold" for="receta_no">
                                    <i class="fas fa-check-circle me-1" style="color:var(--fd-verde)"></i> No
                                </label>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SECCIÓN: Descripción e Imagen -->
            <div class="mb-4">
                <h6 style="font-family:var(--fuente-titulo);font-weight:700;color:var(--fd-azul);margin-bottom:1rem">
                    <i class="fas fa-file-alt me-2"></i> Descripción e Imagen
                </h6>
                <div class="row g-3">
                    <div class="col-md-8">
                        <label class="form-label fw-semibold">Descripción</label>
                        <textarea class="form-control" name="producto_descripcion" rows="4"
                                  maxlength="2000"
                                  placeholder="Descripción del medicamento, indicaciones, contraindicaciones..."
                                  style="resize:vertical"><?= e($producto['producto_descripcion']) ?></textarea>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label fw-semibold">Imagen (JPG/PNG, max <?= UPLOAD_MAX_KB ?> KB)</label>
                        <div style="border:2px dashed var(--borde-color);border-radius:var(--borde-radio-lg);padding:1.5rem;text-align:center;transition:border-color .2s"
                             id="dropzone">
                            <i class="fas fa-cloud-upload-alt d-block mb-2" style="font-size:2rem;opacity:.3"></i>
                            <input class="form-control" type="file" name="producto_foto"
                                   accept="image/jpeg,image/png" style="font-size:.85rem">
                        </div>
                        <?php if ($editando && !empty($producto['producto_foto'])): ?>
                            <div class="mt-2 d-flex align-items-center gap-2">
                                <img src="<?= e(UPLOAD_URL . $producto['producto_foto']) ?>" alt="Imagen actual"
                                     style="width:40px;height:40px;object-fit:cover;border-radius:8px">
                                <span class="form-text mb-0"><?= e($producto['producto_foto']) ?></span>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- ACTION BUTTONS -->
            <div class="d-flex gap-3 flex-wrap pt-3" style="border-top:1px solid var(--borde-color)">
                <button type="submit" class="btn btn-primary px-4 py-2">
                    <i class="fas fa-save me-2"></i>
                    <?= $editando ? 'Guardar cambios' : 'Registrar medicamento' ?>
                </button>
                <a class="btn btn-outline-secondary px-4 py-2" href="<?= e($url_volver) ?>">
                    <i class="fas fa-times me-2"></i> Cancelar
                </a>
                <?php if (!$editando): ?>
                <button type="button" class="btn btn-info px-4 py-2" onclick="generarCodigo()">
                    <i class="fas fa-qrcode me-2"></i> Generar código
                </button>
                <?php endif; ?>
            </div>
        </form>
    </div>
</div>

<script>
function generarCodigo() {
    let c = '';
    for (let i = 0; i < 12; i++) c += Math.floor(Math.random() * 10);
    // v6: el dígito 13 es el verificador EAN-13, así el código generado es válido
    let suma = 0;
    for (let i = 0; i < 12; i++) suma += Number(c[i]) * (i % 2 === 0 ? 1 : 3);
    c += (10 - (suma % 10)) % 10;
    const campo = document.getElementById('producto_codigo');
    campo.value = c;
    // Avisa a los scripts de validación y de código repetido
    campo.dispatchEvent(new Event('input', { bubbles: true }));
    campo.dispatchEvent(new Event('change', { bubbles: true }));
}
function validar() {
    // v6: si cargó js/producto_validacion.js, revisa todos los campos
    if (window.FDValidacionProducto) return window.FDValidacionProducto.validarTodo();
    const codigo = document.getElementById('producto_codigo').value.trim();
    if (!/^\d{1,13}$/.test(codigo)) {
        alert('El código de barras debe tener entre 1 y 13 dígitos numéricos.');
        return false;
    }
    return true;
}

// Dropzone visual feedback
const dz = document.getElementById('dropzone');
if (dz) {
    const fi = dz.querySelector('input[type=file]');
    fi.addEventListener('change', function() {
        if (fi.files.length > 0) {
            dz.style.borderColor = 'var(--fd-verde)';
            dz.querySelector('.fas').className = 'fas fa-check-circle d-block mb-2';
            dz.querySelector('.fas').style.color = 'var(--fd-verde)';
            dz.querySelector('.fas').style.opacity = '1';
        }
    });
}

// Calculadora USD/Bs
const tasaInput = document.getElementById('tasa_cambio');
const precioUsdInput = document.getElementById('precio_usd');
const precioBsInput = document.getElementById('precio_bs');

// ── Calculadora USD → Bs ────────────────────────────────────
// La tasa del servidor ya se cargó en el input. Solo usamos la
// tasa cargada desde BD (es el valor autoritativo del sistema).

function actualizarBs() {
    let tVal = tasaInput.value.replace(',', '.');
    const tasa = parseFloat(tVal) || 0;
    const usd = parseFloat(precioUsdInput.value) || 0;
    if (tasa > 0 && usd > 0) {
        precioBsInput.value = (usd * tasa).toFixed(2);
    } else {
        precioBsInput.value = '';
    }
}

function actualizarUsd() {
    let tVal = tasaInput.value.replace(',', '.');
    const tasa = parseFloat(tVal) || 0;
    const bs = parseFloat(precioBsInput.value) || 0;
    if (tasa > 0 && bs > 0) {
        precioUsdInput.value = (bs / tasa).toFixed(2);
    } else {
        precioUsdInput.value = '';
    }
}

// La tasa es solo lectura; no se registran eventos de edición sobre ella.
precioUsdInput.addEventListener('input', actualizarBs);
precioBsInput.addEventListener('input', actualizarUsd);

// Init: calcular Bs si el campo está vacío pero hay USD y tasa
if (precioBsInput.value === '' || parseFloat(precioBsInput.value) === 0) {
    actualizarBs();
}

// ── v10: IVA y paquete → vista previa del precio de venta ──
(function () {
    const sec = document.getElementById('seccion-iva');
    if (!sec) return;
    const general  = parseFloat(sec.dataset.ivaGeneral) || 0;
    const ivaCats  = JSON.parse(sec.dataset.ivaCats || '{}');
    const catTexto = document.getElementById('iva-cat-texto');
    const fijos    = JSON.parse(sec.dataset.ivaFijos || '{}');
    const selIva   = document.getElementById('iva_tipo');
    const pctIn    = document.getElementById('iva_porcentaje');
    const grpPct   = document.getElementById('grupo-iva-pct');
    const grpPaq   = document.getElementById('grupo-paquete');
    const uniIn    = document.getElementById('unidades_por_paquete');
    const puIn     = document.getElementById('precio_unidad');
    const selCat   = document.getElementById('select-categoria');
    const resumen  = document.getElementById('iva-resumen');
    const fmt = n => n.toFixed(2);

    function pctActual() {
        const t = selIva.value;
        if (t === 'personalizado') return Math.min(100, Math.max(0, parseFloat(pctIn.value) || 0));
        if (fijos[t] !== null && fijos[t] !== undefined) return parseFloat(fijos[t]);
        return parseFloat(ivaCats[selCat.value] || 0);
    }
    function esPaquete() { return document.getElementById('vt_paquete').checked; }

    function refrescar() {
        const pers = selIva.value === 'personalizado';
        grpPct.style.display = pers ? '' : 'none';
        pctIn.required = pers;
        const paq = esPaquete();
        grpPaq.style.display = paq ? '' : 'none';
        uniIn.required = paq;

        const pct  = pctActual();
        if (catTexto) {
            const opt = selCat.options[selCat.selectedIndex];
            const pc  = parseFloat(ivaCats[selCat.value] || 0);
            catTexto.textContent = selCat.value
                ? 'La categoría «' + opt.text.trim() + '» tiene ' + (pc > 0 ? 'IVA ' + pc + ' %' : 'IVA exento') + '. Cámbialo en Gestión › Configuración › IVA por categoría.'
                : '"Según su categoría" usa el IVA del grupo (Gestión › Configuración › IVA por categoría).';
        }
        const tasa = parseFloat(tasaInput.value) || 0;
        const base = parseFloat(precioUsdInput.value) || 0;
        const linea = (txt, b) => {
            const f = Math.round(b * (1 + pct / 100) * 100) / 100;
            return '<div><strong>' + txt + ':</strong> $' + fmt(b) + ' + IVA ' + fmt(pct) + '% = <strong>$' + fmt(f) + '</strong>'
                 + (tasa > 0 ? ' (Bs ' + fmt(f * tasa) + ')' : '') + '</div>';
        };
        let html = '<div class="text-muted mb-1"><i class="fas fa-calculator me-1"></i> Precio que paga el cliente</div>';
        if (paq) {
            const n = parseInt(uniIn.value, 10) || 0;
            html += linea('Paquete' + (n >= 2 ? ' x' + n : ''), base);
            const pu = parseFloat(puIn.value) || 0;
            html += pu > 0 ? linea('Unidad suelta', pu) : '<div class="text-muted">Sin venta por unidad suelta.</div>';
        } else {
            html += linea('Precio de venta', base);
        }
        resumen.innerHTML = html;
    }
    [selIva, pctIn, uniIn, puIn, selCat, precioUsdInput, precioBsInput].forEach(el => {
        el.addEventListener('input', refrescar);
        el.addEventListener('change', refrescar);
    });
    document.querySelectorAll('input[name="venta_tipo"]').forEach(r => r.addEventListener('change', refrescar));
    refrescar();
})();

</script>

<?php if ($puede_editar): ?>
<!-- v6: validación de formato (js/producto_validacion.js) y control con fetch
     del código de barras repetido (js/producto_codigo.js). Solo para quien
     puede registrar medicamentos. -->
<style>
.fd-validacion { font-size:.8rem; margin-top:.3rem; min-height:0; }
.fd-validacion:empty { display:none; }
.fd-validacion--error    { color:#DC2626; font-weight:600; }
.fd-validacion--aviso    { color:#B45309; font-weight:600; }
.fd-validacion--ok       { color:var(--fd-verde-medio); font-weight:600; }
.fd-validacion--info     { color:var(--texto-secundario); text-align:right; }
.fd-validacion--cargando { color:var(--texto-secundario); font-style:italic; }
.fd-validacion--ok::before    { content:'\2714  '; }
.fd-validacion--error::before { content:'\2716  '; }
.fd-validacion--aviso::before { content:'\26A0  '; }
.form-control.fd-campo-aviso, .form-control.fd-campo-aviso:focus {
    border-color:#F59E0B; box-shadow:0 0 0 .2rem rgba(245,158,11,.2);
}
</style>
<script src="js/producto_validacion.js?v=<?= (int) @filemtime(__DIR__ . '/../js/producto_validacion.js') ?>"></script>
<script src="js/producto_codigo.js?v=<?= (int) @filemtime(__DIR__ . '/../js/producto_codigo.js') ?>"></script>
<?php endif; ?>
