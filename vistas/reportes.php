<?php
/**
 * vistas/reportes.php  (v7)
 * REPORTES EN PDF del inventario (sin precios):
 *   1. Almacén: todos los medicamentos con su stock.
 *   2. Departamentos: cada departamento con sus medicamentos y cantidades.
 *   3. Ficha de stock de un medicamento: sus lotes y movimientos.
 *
 * Cada PDF lo genera un archivo de php/reporte_*.php.
 * Acceso: administradores y agregadores.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';

if (!puede_gestionar_usuarios() && !puede_agregar()) {
    redirigir('index.php?vista=inicio&acceso=denegado');
}

$pdo = conexion();

$medicamentos = $pdo->query(
    'SELECT p.producto_id, p.producto_codigo, p.producto_nombre, p.concentracion,
            COALESCE((SELECT SUM(l.cantidad_actual) FROM producto_lote l
                       WHERE l.producto_id = p.producto_id AND l.lote_activo = 1), p.producto_stock) AS stock
       FROM producto p ORDER BY p.producto_nombre, p.producto_codigo'
)->fetchAll();

$departamentos = $pdo->query(
    'SELECT d.departamento_id, d.departamento_nombre, d.departamento_codigo,
            COUNT(DISTINCT l.producto_id)          AS medicamentos,
            COALESCE(SUM(l.cantidad_actual), 0)    AS unidades
       FROM departamentos d
       LEFT JOIN producto_lote l ON l.departamento_id = d.departamento_id AND l.lote_activo = 1
      WHERE d.departamento_activo = 1
      GROUP BY d.departamento_id
      ORDER BY d.departamento_nombre'
)->fetchAll();

$unidades = array_sum(array_map(fn($m) => (int) $m['stock'], $medicamentos));
?>

<style>
.fd-rep-card {
    border-radius:var(--borde-radio-lg); background:var(--fondo-tarjeta);
    box-shadow:var(--sombra-sm); padding:1.35rem; height:100%;
    display:flex; flex-direction:column; gap:.85rem;
}
.fd-rep-card__icono {
    width:48px; height:48px; border-radius:14px; flex:none;
    display:inline-flex; align-items:center; justify-content:center;
    background:var(--fd-azul-light); color:var(--fd-azul); font-size:1.35rem;
}
.fd-rep-card h2 { font-family:var(--fuente-titulo); font-size:1.1rem; font-weight:800; color:var(--fd-azul); margin:0; }
.fd-rep-card p  { color:var(--texto-secundario); font-size:.88rem; margin:0; }
.fd-rep-card__acciones { margin-top:auto; display:flex; gap:.5rem; flex-wrap:wrap; }
.fd-rep-kpi { font-size:.8rem; color:var(--texto-secundario); }
.fd-rep-kpi strong { color:var(--texto-principal); font-size:1rem; }
.fd-rep-tabla td, .fd-rep-tabla th { font-size:.86rem; }
</style>

<div class="d-flex align-items-center justify-content-between flex-wrap gap-3 mb-4">
    <div>
        <h1 class="fd-section-title mb-1">
            <i class="fas fa-file-pdf me-2"></i> Reportes de inventario
        </h1>
        <p class="fd-section-subtitle mb-0">
            Stock del almacén, por departamento y por medicamento, en PDF y sin precios.
        </p>
    </div>
    <div class="fd-rep-kpi text-end">
        <strong id="rep-total-medicamentos"><?= count($medicamentos) ?></strong> medicamentos ·
        <strong id="rep-total-unidades"><?= number_format($unidades, 0, ',', '.') ?></strong> unidades
    </div>
</div>

<?= render_flash(); ?>

<div class="row g-4 mb-4">
    <!-- 1. Almacén -->
    <div class="col-lg-4">
        <div class="fd-rep-card" id="rep-almacen">
            <div class="d-flex align-items-center gap-3">
                <span class="fd-rep-card__icono"><i class="fas fa-warehouse"></i></span>
                <h2>Reporte del almacén</h2>
            </div>
            <p>Todos los medicamentos con su código, presentación, categoría, lotes, próximo vencimiento, stock y estado.</p>
            <div class="fd-rep-card__acciones">
                <a class="btn fd-btn-primary" target="_blank" rel="noopener"
                   href="php/reporte_almacen_pdf.php" data-reporte="almacen">
                    <i class="fas fa-eye me-1"></i> Ver PDF
                </a>
                <a class="btn fd-btn-outline" href="php/reporte_almacen_pdf.php?descargar=1">
                    <i class="fas fa-download me-1"></i> Descargar
                </a>
                <a class="btn btn-outline-warning" target="_blank" rel="noopener"
                   href="php/reporte_almacen_pdf.php?filtro=bajo" data-reporte="almacen-bajo">
                    <i class="fas fa-triangle-exclamation me-1"></i> Solo por reponer
                </a>
            </div>
        </div>
    </div>

    <!-- 2. Departamentos -->
    <div class="col-lg-4">
        <form class="fd-rep-card" id="rep-departamentos" action="php/reporte_departamentos_pdf.php"
              method="GET" target="_blank">
            <div class="d-flex align-items-center gap-3">
                <span class="fd-rep-card__icono"><i class="fas fa-sitemap"></i></span>
                <h2>Reporte por departamentos</h2>
            </div>
            <p>Cada departamento con su nombre, los medicamentos que tiene asignados y la cantidad de cada uno.</p>
            <div>
                <label class="form-label fw-semibold mb-1" for="rep_dep">Departamento</label>
                <select class="form-select" id="rep_dep" name="dep">
                    <option value="">Todos los departamentos</option>
                    <?php foreach ($departamentos as $d): ?>
                        <option value="<?= (int) $d['departamento_id'] ?>">
                            <?= e($d['departamento_nombre']) ?> (<?= (int) $d['medicamentos'] ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="fd-rep-card__acciones">
                <button type="submit" class="btn fd-btn-primary">
                    <i class="fas fa-eye me-1"></i> Ver PDF
                </button>
                <button type="submit" class="btn fd-btn-outline" name="descargar" value="1" formtarget="_self">
                    <i class="fas fa-download me-1"></i> Descargar
                </button>
            </div>
        </form>
    </div>

    <!-- 3. Ficha de un medicamento -->
    <div class="col-lg-4">
        <form class="fd-rep-card" id="rep-producto" action="php/reporte_producto_pdf.php"
              method="GET" target="_blank">
            <div class="d-flex align-items-center gap-3">
                <span class="fd-rep-card__icono"><i class="fas fa-capsules"></i></span>
                <h2>Ficha de stock por medicamento</h2>
            </div>
            <p>Los datos de un medicamento, su stock total, el detalle de sus lotes y sus últimos movimientos.</p>
            <div>
                <label class="form-label fw-semibold mb-1" for="rep_producto">Medicamento</label>
                <select class="form-select" id="rep_producto" name="id" required>
                    <option value="">Elige un medicamento…</option>
                    <?php foreach ($medicamentos as $m): ?>
                        <option value="<?= (int) $m['producto_id'] ?>">
                            <?= e($m['producto_nombre'] . ($m['concentracion'] ? ' ' . $m['concentracion'] : '')) ?>
                            · <?= e($m['producto_codigo']) ?> · <?= (int) $m['stock'] ?> uds.
                        </option>
                    <?php endforeach; ?>
                </select>
                <div class="invalid-feedback">Elige un medicamento.</div>
            </div>
            <div class="fd-rep-card__acciones">
                <button type="submit" class="btn fd-btn-primary">
                    <i class="fas fa-eye me-1"></i> Ver PDF
                </button>
                <button type="submit" class="btn fd-btn-outline" name="descargar" value="1" formtarget="_self">
                    <i class="fas fa-download me-1"></i> Descargar
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Vista rápida: stock por departamento -->
<div class="card border-0 shadow-sm" style="border-radius:var(--borde-radio-lg);background:var(--fondo-tarjeta);">
    <div class="card-body p-4">
        <h2 class="fw-bold mb-3" style="color:var(--fd-azul);font-family:var(--fuente-titulo);font-size:1.05rem;">
            Stock por departamento
        </h2>
        <div class="table-responsive">
            <table class="table align-middle mb-0 fd-rep-tabla" id="rep-tabla-departamentos">
                <thead>
                    <tr>
                        <th>Código</th><th>Departamento</th>
                        <th class="text-end">Medicamentos</th><th class="text-end">Unidades</th><th></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($departamentos as $d): ?>
                    <tr>
                        <td><?= e($d['departamento_codigo']) ?></td>
                        <td class="fw-semibold"><?= e($d['departamento_nombre']) ?></td>
                        <td class="text-end"><?= (int) $d['medicamentos'] ?></td>
                        <td class="text-end"><?= number_format((int) $d['unidades'], 0, ',', '.') ?></td>
                        <td class="text-end">
                            <a class="btn btn-sm fd-btn-outline" target="_blank" rel="noopener"
                               href="php/reporte_departamentos_pdf.php?dep=<?= (int) $d['departamento_id'] ?>">
                                <i class="fas fa-file-pdf me-1"></i> PDF
                            </a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                <?php if (!$departamentos): ?>
                    <tr><td colspan="5" class="text-center text-muted">No hay departamentos activos.</td></tr>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
// La ficha necesita un medicamento: se avisa junto al campo en vez del globo del navegador
(function () {
    const form = document.getElementById('rep-producto');
    const sel  = document.getElementById('rep_producto');
    if (!form || !sel) return;
    form.noValidate = true;
    form.addEventListener('submit', function (ev) {
        if (sel.value === '') {
            ev.preventDefault();
            sel.classList.add('is-invalid');
            sel.focus();
        }
    });
    sel.addEventListener('change', function () { sel.classList.remove('is-invalid'); });
})();
</script>
