<?php
/**
 * vistas/stock_bajo.php
 * Página dedicada a mostrar productos con stock bajo y agotados.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';

$pdo = conexion();

// v15/v16: las alertas se calculan sobre el stock EN EL ESTANTE (unidades
// en los departamentos), no sobre el total. Lo que sigue en el almacén
// no está a la venta y no debe ocultar un estante vacío.
//   · stock bajo  → 0 < estante <= mínimo
//   · agotados    → estante = 0 pero queda mercancía en el almacén
//   · baja auto   → estante = 0 y almacén = 0: el SISTEMA lo dio de baja
//                   (producto_baja_auto = 1). Se avisa aquí para que se
//                   reponga y se reactive solo.
// Las tres consultas viven en config/auth.php y las usa también el panel.
$stock_bajo = obtener_alertas_stock_bajo();
$agotados   = obtener_productos_agotados();
$baja_auto  = obtener_productos_baja_auto();

$total_alertas = count($stock_bajo) + count($agotados);
$total_bajas   = count($baja_auto);
?>

<div class="d-flex align-items-center justify-content-between flex-wrap gap-3 mb-4">
    <div>
        <h1 class="fd-section-title mb-1">
            <i class="fas fa-exclamation-triangle me-2"></i> Alertas de Stock
        </h1>
        <p class="fd-section-subtitle mb-0">
            La regla es sobre el ESTANTE: «stock bajo» = unidades en el estante menores o iguales
            al mínimo del medicamento (no del total; lo del almacén se muestra aparte).
            <?php if ($total_alertas > 0 || $total_bajas > 0): ?>
                <?= count($agotados) ?> agotado<?= count($agotados) !== 1 ? 's' : '' ?>
                · <?= count($stock_bajo) ?> con stock bajo
                <?php if ($total_bajas > 0): ?>
                    · <strong style="color:#DC2626"><?= $total_bajas ?> dado<?= $total_bajas !== 1 ? 's' : '' ?> de baja automáticamente por agotarse</strong>
                <?php endif; ?>
            <?php else: ?>
                No hay productos con alertas de stock.
            <?php endif; ?>
        </p>
    </div>
    <div class="d-flex gap-2">
        <a href="index.php?vista=productos" class="btn fd-btn-outline px-3 py-2">
            <i class="fas fa-arrow-left me-2"></i> Volver a Productos
        </a>
    </div>
</div>

<?= render_flash(); ?>

<?php if ($total_alertas === 0 && $total_bajas === 0): ?>
    <div class="card shadow-sm border-0" style="border-radius: var(--borde-radio-lg); text-align: center; padding: 4rem 2rem; background: var(--fondo-tarjeta);">
        <div class="card-body">
            <div style="font-size: 4rem; color: var(--fd-verde-medio); margin-bottom: 1.5rem;">
                <i class="fas fa-check-circle"></i>
            </div>
            <h3 class="fw-bold" style="color: var(--fd-azul); font-family: var(--fuente-titulo);">Todo en orden</h3>
            <p class="text-muted mb-4">No hay productos con stock bajo ni agotados en este momento.</p>
        </div>
    </div>
<?php else: ?>

    <!-- ════════════ AVISO: DADOS DE BAJA POR AGOTARSE ════════════ -->
    <?php if (!empty($baja_auto)): ?>
    <div class="alert d-flex align-items-start gap-2 mb-4" role="alert" id="aviso-baja-auto"
         style="background:#FEF2F2;border:2px solid #DC2626;border-radius:var(--borde-radio-lg);color:#7F1D1D;">
        <i class="fas fa-triangle-exclamation mt-1" style="font-size:1.15rem;color:#DC2626"></i>
        <div>
            <strong>Aviso de agotamiento:</strong>
            <?= $total_bajas ?> medicamento<?= $total_bajas !== 1 ? 's se agotó' : 's se agotaron' ?>
            por completo (sin unidades en el estante ni en el almacén) y el sistema
            <?= $total_bajas !== 1 ? 'los dio' : 'lo dio' ?> de baja automáticamente.
            Dejó de venderse y se retiró del catálogo. Al reponer y trasladar unidades
            se reactiva solo.
            <div class="mt-2">
                <a href="#baja-auto-lista" class="fw-semibold" style="color:#B91C1C">Ver la lista</a>
                · <a href="index.php?vista=auditoria&accion=baja_automatica" class="fw-semibold" style="color:#B91C1C">Ver en la bitácora</a>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- ════════════════ AGOTADOS ════════════════ -->
    <?php if (!empty($agotados)): ?>
    <div class="card border-0 shadow-sm mb-4" style="border-radius: var(--borde-radio-lg); background: var(--fondo-tarjeta); overflow: hidden;">
        <div style="background: linear-gradient(135deg, #DC2626 0%, #991B1B 100%); padding: .75rem 1.25rem; display: flex; align-items: center; gap: .6rem;">
            <span style="font-size: 1.1rem;">🚨</span>
            <span style="font-family: var(--fuente-titulo); font-size: .85rem; font-weight: 800; color: #fff;">
                <?= count($agotados) ?> Producto<?= count($agotados) !== 1 ? 's' : '' ?> sin unidades en el estante
            </span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" style="min-width: 500px;">
                <thead style="background: rgba(220,38,38,.06); color: #DC2626;">
                    <tr>
                        <th class="ps-4 py-3 fw-semibold border-0">Producto</th>
                        <th class="py-3 fw-semibold border-0">Código</th>
                        <th class="py-3 fw-semibold border-0">Categoría</th>
                        <th class="py-3 fw-semibold text-center border-0">Estante</th>
                        <th class="py-3 fw-semibold text-center border-0">En almacén</th>
                        <th class="py-3 fw-semibold text-center border-0">Acción</th>
                    </tr>
                </thead>
                <tbody class="border-top-0">
                    <?php foreach ($agotados as $p): ?>
                    <tr>
                        <td class="ps-4 py-3">
                            <div class="d-flex align-items-center gap-2">
                                <div style="width: 36px; height: 36px; border-radius: 8px; background: #FEF2F2; display: flex; align-items: center; justify-content: center; color: #DC2626; font-size: .85rem; flex-shrink: 0;">
                                    <i class="fas fa-pills"></i>
                                </div>
                                <a href="index.php?vista=producto_form&id=<?= (int) $p['producto_id'] ?>" style="font-weight: 600; color: var(--texto-principal); text-decoration: none;">
                                    <?= e($p['producto_nombre']) ?>
                                </a>
                            </div>
                        </td>
                        <td class="py-3"><code style="font-size: .8rem; background: var(--fondo-input); padding: 2px 8px; border-radius: 4px;"><?= e($p['producto_codigo']) ?></code></td>
                        <td class="py-3" style="color: var(--texto-secundario); font-size: .85rem;"><?= e($p['categoria_nombre'] ?? '—') ?></td>
                        <td class="py-3 text-center">
                            <span class="badge" style="background: rgba(220,38,38,.12); color: #DC2626; font-size: .8rem; padding: .35rem .75rem;">
                                <i class="fas fa-times me-1"></i> 0
                            </span>
                        </td>
                        <td class="py-3 text-center">
                            <?php if ((int) $p['almacen'] > 0): ?>
                                <span class="badge" style="background: rgba(2,132,199,.12); color: #0369A1; font-size: .8rem; padding: .35rem .75rem;"
                                      title="Hay unidades en el almacén: trasládalas a un departamento para poder venderlas">
                                    <i class="fas fa-warehouse me-1"></i> <?= (int) $p['almacen'] ?>
                                </span>
                            <?php else: ?>
                                <span style="color: var(--texto-secundario);">—</span>
                            <?php endif; ?>
                        </td>
                        <td class="py-3 text-center">
                            <?php if ((int) $p['almacen'] > 0): ?>
                                <a class="btn btn-sm fd-btn-primary"
                                   href="index.php?vista=asignaciones&dep=almacen&producto=<?= (int) $p['producto_id'] ?>"
                                   title="Pasar unidades del almacén al estante (departamento)">
                                    <i class="fas fa-right-left me-1"></i> Trasladar
                                </a>
                            <?php else: ?>
                                <a class="btn btn-sm fd-btn-primary"
                                   href="index.php?vista=asignaciones&nuevo=1&producto=<?= (int) $p['producto_id'] ?>"
                                   title="Registrar una entrada al almacén de este medicamento">
                                    <i class="fas fa-plus me-1"></i> Reponer
                                </a>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <!-- ════════════════ STOCK BAJO ════════════════ -->
    <?php if (!empty($stock_bajo)): ?>
    <div class="card border-0 shadow-sm" style="border-radius: var(--borde-radio-lg); background: var(--fondo-tarjeta); overflow: hidden;">
        <div style="background: linear-gradient(135deg, #EA580C 0%, #9A3412 100%); padding: .75rem 1.25rem; display: flex; align-items: center; gap: .6rem;">
            <span style="font-size: 1.1rem;">⚠️</span>
            <span style="font-family: var(--fuente-titulo); font-size: .85rem; font-weight: 800; color: #fff;">
                <?= count($stock_bajo) ?> Producto<?= count($stock_bajo) !== 1 ? 's' : '' ?> con Stock Bajo
            </span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" style="min-width: 600px;">
                <thead style="background: rgba(234,88,12,.06); color: #EA580C;">
                    <tr>
                        <th class="ps-4 py-3 fw-semibold border-0">Producto</th>
                        <th class="py-3 fw-semibold border-0">Código</th>
                        <th class="py-3 fw-semibold border-0">Categoría</th>
                        <th class="py-3 fw-semibold text-center border-0">En estante</th>
                        <th class="py-3 fw-semibold text-center border-0">En almacén</th>
                        <th class="py-3 fw-semibold text-center border-0">Stock Mínimo</th>
                        <th class="py-3 fw-semibold text-center border-0" title="Capacidad máxima del estante (0 = sin tope)">Capacidad</th>
                        <th class="py-3 fw-semibold text-center border-0">Estado</th>
                        <th class="py-3 fw-semibold text-center border-0">Acción</th>
                    </tr>
                </thead>
                <tbody class="border-top-0">
                    <?php foreach ($stock_bajo as $p):
                        $porcentaje = $p['stock_minimo'] > 0 ? round(($p['estante'] / $p['stock_minimo']) * 100) : 0;
                        $bar_color = $porcentaje <= 30 ? '#DC2626' : ($porcentaje <= 60 ? '#EA580C' : '#F5C400');
                    ?>
                    <tr>
                        <td class="ps-4 py-3">
                            <div class="d-flex align-items-center gap-2">
                                <div style="width: 36px; height: 36px; border-radius: 8px; background: #FFF7ED; display: flex; align-items: center; justify-content: center; color: #EA580C; font-size: .85rem; flex-shrink: 0;">
                                    <i class="fas fa-pills"></i>
                                </div>
                                <a href="index.php?vista=producto_form&id=<?= (int) $p['producto_id'] ?>" style="font-weight: 600; color: var(--texto-principal); text-decoration: none;">
                                    <?= e($p['producto_nombre']) ?>
                                </a>
                            </div>
                        </td>
                        <td class="py-3"><code style="font-size: .8rem; background: var(--fondo-input); padding: 2px 8px; border-radius: 4px;"><?= e($p['producto_codigo']) ?></code></td>
                        <td class="py-3" style="color: var(--texto-secundario); font-size: .85rem;"><?= e($p['categoria_nombre'] ?? '—') ?></td>
                        <td class="py-3 text-center">
                            <span class="fw-bold" style="font-size: 1.1rem; color: <?= $bar_color ?>;"><?= (int) $p['estante'] ?></span>
                        </td>
                        <td class="py-3 text-center">
                            <?php if ((int) $p['almacen'] > 0): ?>
                                <span class="badge" style="background: rgba(2,132,199,.12); color: #0369A1; font-size: .8rem; padding: .35rem .75rem;"
                                      title="Unidades en el almacén: no cuentan como vendibles hasta trasladarlas">
                                    <i class="fas fa-warehouse me-1"></i> <?= (int) $p['almacen'] ?>
                                </span>
                            <?php else: ?>
                                <span style="color: var(--texto-secundario);">—</span>
                            <?php endif; ?>
                        </td>
                        <td class="py-3 text-center" style="color: var(--texto-secundario);"><?= (int) $p['stock_minimo'] ?></td>
                        <td class="py-3 text-center" style="color: var(--texto-secundario);">
                            <?php $cap = (int) ($p['producto_stock_maximo'] ?? 0); ?>
                            <?= $cap > 0 ? $cap . ' <span style="opacity:.6">(' . min(100, round($p['estante'] / $cap * 100)) . '%)</span>' : '—' ?>
                        </td>
                        <td class="py-3 text-center">
                            <div style="display: flex; align-items: center; gap: 6px; justify-content: center;">
                                <div style="width: 60px; height: 6px; background: rgba(0,0,0,.08); border-radius: 99px; overflow: hidden;">
                                    <div style="height: 100%; width: <?= $porcentaje ?>%; background: <?= $bar_color ?>; border-radius: 99px; transition: width .3s;"></div>
                                </div>
                                <span style="font-size: .75rem; font-weight: 600; color: <?= $bar_color ?>;"><?= $porcentaje ?>%</span>
                            </div>
                        </td>
                        <td class="py-3 text-center">
                            <?php if ((int) $p['almacen'] > 0): ?>
                            <a class="btn btn-sm fd-btn-primary"
                               href="index.php?vista=asignaciones&dep=almacen&producto=<?= (int) $p['producto_id'] ?>"
                               title="Pasar unidades del almacén al estante (hay <?= (int) $p['almacen'] ?> en almacén)">
                                <i class="fas fa-right-left me-1"></i> Trasladar
                            </a>
                            <?php else: ?>
                            <a class="btn btn-sm fd-btn-primary"
                               href="index.php?vista=asignaciones&nuevo=1&producto=<?= (int) $p['producto_id'] ?>"
                               title="Registrar una entrada al almacén de este medicamento">
                                <i class="fas fa-plus me-1"></i> Reponer
                            </a>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

    <!-- ════════════ DADOS DE BAJA AUTOMÁTICAMENTE ════════════ -->
    <?php if (!empty($baja_auto)): ?>
    <div class="card border-0 shadow-sm mt-4" id="baja-auto-lista" style="border-radius: var(--borde-radio-lg); background: var(--fondo-tarjeta); overflow: hidden;">
        <div style="background: linear-gradient(135deg, #475569 0%, #1E293B 100%); padding: .75rem 1.25rem; display: flex; align-items: center; gap: .6rem;">
            <i class="fas fa-box-archive" style="color: #fff;"></i>
            <span style="font-family: var(--fuente-titulo); font-size: .85rem; font-weight: 800; color: #fff;">
                <?= count($baja_auto) ?> medicamento<?= count($baja_auto) !== 1 ? 's' : '' ?> dado<?= count($baja_auto) !== 1 ? 's' : '' ?> de baja automáticamente (sin estante ni almacén)
            </span>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" style="min-width: 500px;">
                <tbody class="border-top-0">
                    <?php foreach ($baja_auto as $p): ?>
                    <tr>
                        <td class="ps-4 py-3">
                            <a href="index.php?vista=producto_form&id=<?= (int) $p['producto_id'] ?>" style="font-weight: 600; color: var(--texto-principal); text-decoration: none;">
                                <?= e($p['producto_nombre']) ?>
                            </a>
                            <div style="font-size: .8rem; color: var(--texto-secundario);"><code><?= e($p['producto_codigo']) ?></code></div>
                        </td>
                        <td class="py-3 text-center" style="color: var(--texto-secundario); font-size: .85rem;">
                            Se reactiva solo al reponer y trasladar unidades
                        </td>
                        <td class="py-3 text-center">
                            <a class="btn btn-sm fd-btn-primary"
                               href="index.php?vista=asignaciones&nuevo=1&producto=<?= (int) $p['producto_id'] ?>">
                                <i class="fas fa-plus me-1"></i> Reponer
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

<?php endif; ?>
