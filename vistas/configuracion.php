<?php
/**
 * vistas/configuracion.php
 * Modulo de CONFIGURACION (Gestion > Configuracion) — solo administradores.
 * Datos fiscales de la empresa: razon social, RIF, domicilio fiscal,
 * telefono, tipo de contribuyente, IVA de cada categoria (v12),
 * reglas de entrada (enlace a Asignaciones) y formas de pago activas.
 * Los guarda php/configuracion_guardar.php; los usan el ticket de
 * venta y el reporte de ventas en PDF.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';

// Doble candado: index.php ya filtra la vista, pero se revalida aqui.
if (!puede_gestionar_usuarios()) {
    redirigir('index.php?vista=inicio&acceso=denegado');
}

$emp        = empresa_datos();
$categorias = listar_categorias(false);   // IVA: también las deshabilitadas

// Si el ultimo guardado tuvo errores, se muestra lo que se habia escrito
$previo = $_SESSION['config_form'] ?? null;
unset($_SESSION['config_form']);
$val = [
    'nombre'    => $previo['nombre']    ?? $emp['nombre'],
    'rif'       => $previo['rif_txt']   ?? $emp['rif'],
    'domicilio' => $previo['domicilio'] ?? $emp['domicilio'],
    'telefono'  => $previo['telefono']  ?? $emp['telefono'],
    'especial'  => isset($previo['especial']) ? $previo['especial'] === '1' : $emp['especial'],
    'cat_iva'   => $previo['cat_iva']   ?? categorias_iva(),
];
// v12: productos que no usan el IVA de su categoría, por categoría
$iva_propios = [];
try {
    foreach (conexion()->query("SELECT categoria_id, producto_nombre, iva_tipo, iva_porcentaje
                                  FROM producto WHERE iva_tipo <> 'categoria' ORDER BY producto_nombre") as $pp) {
        $iva_propios[(int) $pp['categoria_id']][] = [
            'nombre' => $pp['producto_nombre'],
            'pct'    => iva_pct_de((string) $pp['iva_tipo'], $pp['iva_porcentaje']),
        ];
    }
} catch (\Exception $e) {
}
// Reglas de la entrada de mercancía y formas de pago activas
$activos = $previo['activos'] ?? array_keys(metodos_pago_activos());
$falta_fiscal = $emp['rif'] === '' || $emp['domicilio'] === '';
?>

<div class="d-flex align-items-center justify-content-between flex-wrap gap-3 mb-4">
    <div>
        <h1 class="fd-section-title mb-1">
            <i class="fas fa-cog me-2"></i> Configuración
        </h1>
        <p class="fd-section-subtitle mb-0">
            Datos fiscales de la farmacia. Se imprimen en el ticket de venta y en el reporte de ventas en PDF.
        </p>
    </div>
    <span class="badge" style="background:var(--fd-azul);color:#fff;padding:.55rem .9rem;font-size:.8rem">
        Acceso: Administrador
    </span>
</div>

<?= render_flash(); ?>

<?php if ($falta_fiscal): ?>
<div class="alert alert-warning" role="alert">
    <strong>Faltan datos fiscales.</strong>
    Mientras el RIF o el domicilio fiscal estén vacíos, el reporte de ventas los mostrará como “Falta”.
</div>
<?php endif; ?>

<form method="POST" action="php/configuracion_guardar.php" novalidate>
    <?= csrf_input() ?>
    <div class="row g-4">

        <!-- ══════════ DATOS DEL CONTRIBUYENTE ══════════ -->
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm h-100" style="border-radius:var(--borde-radio-lg);background:var(--fondo-tarjeta)">
                <div class="card-body p-4">
                    <h2 class="h5 fw-bold mb-3"><i class="fas fa-building me-2"></i> Datos del contribuyente</h2>
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label fw-semibold" for="cfg-nombre">Razón social *</label>
                            <input class="form-control" type="text" id="cfg-nombre" name="nombre" maxlength="150" required
                                   value="<?= e($val['nombre']) ?>" placeholder="Ej: Farmacia, C.A.">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="cfg-rif">RIF</label>
                            <input class="form-control" type="text" id="cfg-rif" name="rif" maxlength="20"
                                   value="<?= e($val['rif']) ?>" placeholder="J-12345678-9 o V-12345678-9"
                                   style="text-transform:uppercase"
                                   data-validar="rif" data-validar-normalizar autocomplete="off">
                            <div class="form-text">
                                <strong>J</strong> persona jurídica (empresa) · <strong>V</strong> / <strong>E</strong> persona natural
                                (venezolana / extranjera) · <strong>G</strong> gobierno · <strong>C</strong> comunal · <strong>P</strong> pasaporte.
                                Una persona natural puede escribir solo su cédula: el dígito verificador se calcula solo.
                                Si el dígito no cuadra con el cálculo del SENIAT se avisa, pero se puede guardar.
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="cfg-telefono">Teléfono</label>
                            <input class="form-control" type="text" id="cfg-telefono" name="telefono" maxlength="30"
                                   value="<?= e($val['telefono']) ?>" placeholder="0212-555-0000">
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold" for="cfg-domicilio">Domicilio fiscal</label>
                            <textarea class="form-control" id="cfg-domicilio" name="domicilio" rows="2" maxlength="255"
                                      placeholder="Ej: Av. Principal, Edif. Centro, Local 4, Caracas, Distrito Capital"><?= e($val['domicilio']) ?></textarea>
                            <div class="form-text">Tal como aparece en el RIF. Máximo 255 caracteres.</div>
                        </div>
                        <div class="col-12">
                            <span class="form-label fw-semibold d-block">Tipo de contribuyente</span>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="especial" id="cfg-ordinario" value="0"
                                       <?= $val['especial'] ? '' : 'checked' ?>>
                                <label class="form-check-label" for="cfg-ordinario">Ordinario</label>
                            </div>
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="radio" name="especial" id="cfg-especial" value="1"
                                       <?= $val['especial'] ? 'checked' : '' ?>>
                                <label class="form-check-label" for="cfg-especial">Sujeto pasivo especial</label>
                            </div>
                            <div class="form-text">Márcalo como especial solo si el SENIAT lo designó así.</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- ══════════ IVA ══════════ -->
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm h-100" style="border-radius:var(--borde-radio-lg);background:var(--fondo-tarjeta)">
                <div class="card-body p-4">
                    <h2 class="h5 fw-bold mb-2"><i class="fas fa-percent me-2"></i> IVA por categoría</h2>
                    <p class="form-text mt-0 mb-3">
                        Elige cuánto IVA paga cada grupo de productos. Los productos con IVA
                        <strong>«Según su categoría»</strong> usan este; si un producto debe pagar otro
                        (por ejemplo, una Vitamina C distinta del resto de Vitaminas), se cambia en su ficha.
                        El IVA se suma al precio al vender y aparece en el ticket y en el reporte de ventas.
                    </p>
                    <?php if (!$categorias): ?>
                        <p class="text-muted mb-0">No hay categorías registradas.</p>
                    <?php endif; ?>
                    <?php foreach ($categorias as $cat):
                        $cid  = (int) $cat['categoria_id'];
                        $civa = $val['cat_iva'][$cid] ?? ['tipo' => 'exento', 'porcentaje' => null];
                        $propios = $iva_propios[$cid] ?? [];
                    ?>
                        <div class="fd-cat-iva py-2" style="border-bottom:1px solid var(--borde-color)">
                            <div class="d-flex align-items-center gap-2 flex-wrap">
                                <label class="fw-semibold flex-grow-1" for="cfg-iva-<?= $cid ?>" style="min-width:120px">
                                    <?= e($cat['categoria_nombre']) ?>
                                </label>
                                <select class="form-select form-select-sm" style="width:auto;max-width:210px"
                                        name="cat_iva_tipo[<?= $cid ?>]" id="cfg-iva-<?= $cid ?>" data-cat-iva>
                                    <?php foreach (categoria_iva_tipos() as $cod => $t): ?>
                                        <option value="<?= e($cod) ?>" <?= $civa['tipo'] === $cod ? 'selected' : '' ?>><?= e($t[0]) ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <div class="input-group input-group-sm" style="width:105px" data-cat-iva-pct>
                                    <input class="form-control" type="number" name="cat_iva_pct[<?= $cid ?>]"
                                           value="<?= e($civa['porcentaje'] === null ? '' : (string) $civa['porcentaje']) ?>"
                                           step="0.01" min="0" max="100" placeholder="%" aria-label="% de IVA de <?= e($cat['categoria_nombre']) ?>">
                                    <span class="input-group-text">%</span>
                                </div>
                            </div>
                            <?php if ($propios): ?>
                                <div class="form-text mt-1">
                                    Con IVA propio:
                                    <?= e(implode(', ', array_map(fn($p) => $p['nombre'] . ' (' . iva_texto($p['pct']) . ')', array_slice($propios, 0, 4)))) ?>
                                    <?= count($propios) > 4 ? ' y ' . (count($propios) - 4) . ' más' : '' ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                    <div class="form-text mt-2">
                        Medicamentos: exentos (Ley del IVA, art. 18). Alícuotas: reducida <?= e((string) IVA_ALICUOTA_REDUCIDA) ?> %,
                        general <?= e((string) IVA_ALICUOTA_GENERAL) ?> %, general + adicional <?= e((string) IVA_ALICUOTA_ADICIONAL) ?> %.
                        Los cambios aplican a lo que se agregue al carrito desde ahora.
                    </div>
                    <script>
                    // Muestra el % solo cuando la categoría usa "Personalizado"
                    document.querySelectorAll('[data-cat-iva]').forEach(function (sel) {
                        const caja = sel.parentElement.querySelector('[data-cat-iva-pct]');
                        const campo = caja.querySelector('input');
                        const ver = function () {
                            const pers = sel.value === 'personalizado';
                            caja.style.display = pers ? '' : 'none';
                            campo.required = pers;
                        };
                        sel.addEventListener('change', ver);
                        ver();
                    });
                    </script>
                </div>
            </div>
        </div>

        <!-- ══════════ ENTRADA DE MERCANCÍA ══════════ -->
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm h-100" style="border-radius:var(--borde-radio-lg);background:var(--fondo-tarjeta)">
                <div class="card-body p-4">
                    <h2 class="h5 fw-bold mb-2"><i class="fas fa-box me-2"></i> Entrada de mercancía al almacén</h2>
                    <p class="form-text mt-0 mb-3">
                        Las reglas de la entrada (campos obligatorios, vencimiento mínimo, ubicación por defecto y
                        prefijo del lote) ahora se configuran junto al propio formulario, en
                        <strong>Gestión &rsaquo; Asignaciones &rsaquo; Entrada al almacén</strong>.
                    </p>
                    <a class="btn btn-sm fd-btn-outline" href="index.php?vista=asignaciones&amp;nuevo=1#reglas-entrada">
                        <i class="fas fa-sliders-h me-1"></i> Ir a las reglas de entrada
                    </a>
                </div>
            </div>
        </div>

        <!-- ══════════ FORMAS DE PAGO ══════════ -->
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm h-100" style="border-radius:var(--borde-radio-lg);background:var(--fondo-tarjeta)">
                <div class="card-body p-4">
                    <h2 class="h5 fw-bold mb-2"><i class="fas fa-wallet me-2"></i> Formas de pago que acepta la farmacia</h2>
                    <p class="form-text mt-0 mb-2">
                        Solo las marcadas aparecen en la pantalla de cobro. Debe quedar al menos una.
                        Las ventas anteriores conservan su forma de pago.
                    </p>
                    <a class="btn btn-sm fd-btn-outline mb-3" href="index.php?vista=formas_pago">
                        <i class="fas fa-plus me-1"></i> Agregar o editar formas de pago
                    </a>
                    <?php foreach (metodos_pago() as $codigo => $etq):
                        $regla = referencia_regla($codigo); ?>
                        <div class="form-check mb-1">
                            <input class="form-check-input" type="checkbox" name="pagos_activos[]" id="cfg-pago-<?= e($codigo) ?>"
                                   value="<?= e($codigo) ?>" <?= in_array($codigo, $activos, true) ? 'checked' : '' ?>>
                            <label class="form-check-label" for="cfg-pago-<?= e($codigo) ?>">
                                <?= e($etq) ?>
                                <span class="text-muted" style="font-size:.78rem">
                                    · <?= metodo_pago_moneda($codigo) === 'USD' ? 'dólares' : 'bolívares' ?>
                                    <?= $regla ? ' · referencia obligatoria (' . e($regla['texto']) . ')' : '' ?>
                                </span>
                            </label>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="d-flex justify-content-end mt-4">
        <button type="submit" class="btn fd-btn-primary px-4">
            <i class="fas fa-save me-2"></i> Guardar configuración
        </button>
    </div>
</form>
