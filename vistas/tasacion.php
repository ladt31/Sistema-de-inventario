<?php
/**
 * vistas/tasacion.php  (v5)
 * Modulo de TASACION — exclusivo para administradores.
 * Permite ver, ingresar y actualizar la tasa de cambio del dia
 * (Bs por dolar) que usan el catalogo, el carrito y las ventas.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';

// Doble candado: index.php ya filtra la vista, pero se revalida aqui.
if (!puede_gestionar_usuarios()) {
    redirigir('index.php?vista=inicio&acceso=denegado');
}

$pdo = conexion();

$tasa_actual = obtener_tasa_cambio_global();
$tasa_fecha  = obtener_config('tasa_cambio_fecha');
$tasa_origen = obtener_config('tasa_cambio_origen', 'Manual');
$modo        = tasa_modo();
$es_de_hoy   = tasa_es_de_hoy();

// ── Filtro del historial por rango de fechas ────────────────
$desde = $_GET['desde'] ?? '';
$hasta = $_GET['hasta'] ?? '';
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde)) $desde = '';
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta)) $hasta = '';

$where  = [];
$params = [];
if ($desde !== '') { $where[] = 'h.tasa_fecha >= :desde'; $params[':desde'] = $desde; }
if ($hasta !== '') { $where[] = 'h.tasa_fecha <= :hasta'; $params[':hasta'] = $hasta; }

$sql = 'SELECT h.*, u.usuario_nombre, u.usuario_apellido
          FROM tasa_cambio_historial h
          LEFT JOIN usuario u ON u.usuario_id = h.usuario_id'
     . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
     . ' ORDER BY h.creado_en DESC, h.tasa_id DESC LIMIT 100';
$st = $pdo->prepare($sql);
$st->execute($params);
$historial = $st->fetchAll();

// Variacion respecto al registro anterior (el listado va de nuevo a viejo)
foreach ($historial as $i => $fila) {
    $previa = $historial[$i + 1]['tasa_valor'] ?? null;
    $historial[$i]['variacion'] = ($previa !== null && (float) $previa > 0)
        ? ((float) $fila['tasa_valor'] - (float) $previa) / (float) $previa * 100
        : null;
}
?>

<div class="d-flex align-items-center justify-content-between flex-wrap gap-3 mb-4">
    <div>
        <h1 class="fd-section-title mb-1">
            <i class="fas fa-coins me-2"></i> Tasación
        </h1>
        <p class="fd-section-subtitle mb-0">
            Tasa de cambio del día (Bs por dólar). Solo los administradores pueden verla y modificarla aquí.
        </p>
    </div>
    <span class="badge" style="background:var(--fd-azul);color:#fff;padding:.55rem .9rem;font-size:.8rem">
        Acceso: Administrador
    </span>
</div>

<?= render_flash(); ?>

<?php if (!$es_de_hoy): ?>
<div class="alert alert-warning d-flex align-items-center gap-2" role="alert">
    <div>
        <strong>La tasa de hoy aún no ha sido registrada.</strong>
        El sistema está usando la última tasa conocida
        <?= $tasa_fecha ? '(del ' . e(date('d/m/Y', strtotime($tasa_fecha))) . ')' : '' ?>.
        Ingrésala abajo o tráela del BCV.
    </div>
</div>
<?php endif; ?>

<div class="row g-4 mb-4">

    <!-- ══════════ TASA VIGENTE ══════════ -->
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm h-100" style="border-radius:var(--borde-radio-lg);background:var(--fondo-tarjeta)">
            <div class="card-body p-4">
                <div style="font-size:.8rem;font-weight:700;letter-spacing:.5px;text-transform:uppercase;color:var(--texto-secundario)">
                    Tasa vigente
                </div>
                <div class="d-flex align-items-baseline gap-2 mt-1">
                    <span style="font-family:var(--fuente-titulo);font-size:2.6rem;font-weight:800;color:var(--fd-azul);line-height:1.1">
                        Bs. <?= number_format($tasa_actual, 2, ',', '.') ?>
                    </span>
                    <span style="color:var(--texto-secundario);font-weight:600">por $1</span>
                </div>

                <table class="table table-sm mt-3 mb-0" style="font-size:.88rem">
                    <tbody>
                        <tr>
                            <td style="color:var(--texto-secundario)">Última actualización</td>
                            <td class="text-end fw-semibold">
                                <?= $tasa_fecha ? e(date('d/m/Y H:i', strtotime($tasa_fecha))) : '—' ?>
                            </td>
                        </tr>
                        <tr>
                            <td style="color:var(--texto-secundario)">Origen</td>
                            <td class="text-end fw-semibold"><?= e($tasa_origen) ?></td>
                        </tr>
                        <tr>
                            <td style="color:var(--texto-secundario)">¿Es la tasa de hoy?</td>
                            <td class="text-end">
                                <span class="badge" style="background:<?= $es_de_hoy ? 'var(--fd-verde-medio)' : '#EA580C' ?>;color:#fff">
                                    <?= $es_de_hoy ? 'Sí' : 'No' ?>
                                </span>
                            </td>
                        </tr>
                        <tr>
                            <td style="color:var(--texto-secundario)">Modo</td>
                            <td class="text-end fw-semibold">
                                <?= $modo === 'auto' ? 'Automático (BCV cada 12 h)' : 'Manual (la fija el administrador)' ?>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <!-- Cambio de modo -->
                <form method="POST" action="php/tasa_guardar.php" class="mt-3">
                    <?= csrf_input() ?>
                    <input type="hidden" name="accion" value="modo">
                    <input type="hidden" name="modo" value="<?= $modo === 'auto' ? 'manual' : 'auto' ?>">
                    <button type="submit" class="btn btn-sm fd-btn-outline w-100">
                        <?= $modo === 'auto'
                            ? 'Cambiar a modo manual'
                            : 'Cambiar a modo automático (BCV)' ?>
                    </button>
                    <div class="form-text">
                        <?= $modo === 'auto'
                            ? 'Ahora la tasa se refresca sola desde el BCV cuando tiene más de 12 horas.'
                            : 'Ahora la tasa no cambia hasta que un administrador la actualice.' ?>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- ══════════ INGRESAR / ACTUALIZAR ══════════ -->
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm h-100" style="border-radius:var(--borde-radio-lg);background:var(--fondo-tarjeta)">
            <div class="card-body p-4">
                <h5 class="fw-bold mb-3" style="color:var(--fd-azul);font-family:var(--fuente-titulo)">
                    <i class="fas fa-pen me-2"></i> Ingresar la tasa del día
                </h5>

                <form method="POST" action="php/tasa_guardar.php" id="formTasa">
                    <?= csrf_input() ?>
                    <input type="hidden" name="accion" value="manual">
                    <div class="row g-3">
                        <div class="col-md-5">
                            <label class="form-label fw-semibold" for="tasa_valor">Tasa (Bs por $1) *</label>
                            <div class="input-group">
                                <span class="input-group-text" style="background:var(--fondo-input);border-color:var(--borde-color);font-weight:700">Bs</span>
                                <input class="form-control" type="number" id="tasa_valor" name="tasa" data-validar="tasa"
                                       step="0.0001" min="0.0001" required
                                       value="<?= number_format($tasa_actual, 2, '.', '') ?>"
                                       placeholder="Ej: 36.50">
                            </div>
                        </div>
                        <div class="col-md-7">
                            <label class="form-label fw-semibold" for="tasa_nota">Nota (opcional)</label>
                            <input class="form-control" type="text" id="tasa_nota" name="nota" maxlength="255"
                                   placeholder="Ej: Tasa BCV publicada hoy">
                        </div>
                    </div>

                    <!-- Vista previa de conversion -->
                    <div class="p-3 mt-3" style="background:var(--fd-azul-light);border-radius:var(--borde-radio);font-size:.9rem">
                        <strong style="color:var(--fd-azul)">Vista previa:</strong>
                        un producto de <strong>$10,00</strong> costará
                        <strong id="tasa_preview" style="color:var(--fd-azul)">Bs. <?= number_format($tasa_actual * 10, 2, ',', '.') ?></strong>
                    </div>

                    <div class="d-flex gap-2 flex-wrap mt-3">
                        <button type="submit" class="btn fd-btn-primary px-4 py-2">
                            <i class="fas fa-save me-2"></i> Guardar tasa del día
                        </button>
                    </div>
                    <div class="form-text">
                        Al guardar, el sistema pasa a modo manual y la nueva tasa se aplica de inmediato
                        al carrito y a las ventas siguientes. Las ventas ya registradas conservan su tasa.
                    </div>
                </form>

                <hr style="border-color:var(--borde-color);opacity:.5">

                <form method="POST" action="php/tasa_guardar.php" class="d-flex align-items-center gap-3 flex-wrap">
                    <?= csrf_input() ?>
                    <input type="hidden" name="accion" value="bcv">
                    <button type="submit" class="btn fd-btn-outline px-3 py-2">
                        <i class="fas fa-sync-alt me-2"></i> Traer tasa oficial del BCV ahora
                    </button>
                    <span class="form-text m-0">Consulta la API pública del BCV (requiere internet).</span>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- ══════════ HISTORIAL ══════════ -->
<div class="fd-filter-bar mb-3">
    <form method="GET" action="index.php">
        <input type="hidden" name="vista" value="tasacion">
        <div class="row g-3 align-items-end">
            <div class="col-md-3">
                <label class="form-label fw-semibold" for="h-desde">Historial desde</label>
                <input class="form-control" type="date" id="h-desde" name="desde" value="<?= e($desde) ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label fw-semibold" for="h-hasta">Hasta</label>
                <input class="form-control" type="date" id="h-hasta" name="hasta" value="<?= e($hasta) ?>">
            </div>
            <div class="col-md-6 d-flex gap-2">
                <button type="submit" class="btn fd-btn-primary">Filtrar historial</button>
                <?php if ($desde !== '' || $hasta !== ''): ?>
                <a class="btn fd-btn-outline" href="index.php?vista=tasacion">Limpiar</a>
                <?php endif; ?>
            </div>
        </div>
    </form>
</div>

<div class="fd-table-card">
    <?php if (empty($historial)): ?>
        <div class="text-center py-5">
            <h5 style="font-weight:700;opacity:.6">Sin registros</h5>
            <p class="text-muted mb-0">No hay tasas registradas en el rango seleccionado.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table fd-table mb-0">
                <thead>
                    <tr>
                        <th>Fecha</th>
                        <th>Registrada</th>
                        <th class="text-end">Tasa (Bs/$)</th>
                        <th class="text-end">Variación</th>
                        <th>Origen</th>
                        <th>Usuario</th>
                        <th>Nota</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($historial as $h): ?>
                    <tr>
                        <td class="fw-semibold"><?= e(date('d/m/Y', strtotime($h['tasa_fecha']))) ?></td>
                        <td style="color:var(--texto-secundario)"><?= e(date('d/m/Y H:i', strtotime($h['creado_en']))) ?></td>
                        <td class="text-end fw-bold" style="color:var(--fd-azul)">
                            <?= number_format((float) $h['tasa_valor'], 2, ',', '.') ?>
                        </td>
                        <td class="text-end">
                            <?php if ($h['variacion'] === null): ?>
                                <span style="color:var(--texto-secundario)">—</span>
                            <?php else: ?>
                                <span style="font-weight:600;color:<?= $h['variacion'] > 0 ? '#DC2626' : ($h['variacion'] < 0 ? '#16A34A' : 'var(--texto-secundario)') ?>">
                                    <?= ($h['variacion'] > 0 ? '+' : '') . number_format($h['variacion'], 2, ',', '.') ?>%
                                </span>
                            <?php endif; ?>
                        </td>
                        <td><?= e($h['tasa_origen']) ?></td>
                        <td><?= e(trim(($h['usuario_nombre'] ?? '') . ' ' . ($h['usuario_apellido'] ?? '')) ?: 'Sistema') ?></td>
                        <td style="color:var(--texto-secundario)"><?= e($h['tasa_nota'] ?? '') ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<script>
// Vista previa: cuanto cuestan $10 con la tasa escrita
(function () {
    const inp = document.getElementById('tasa_valor');
    const out = document.getElementById('tasa_preview');
    if (!inp || !out) return;
    inp.addEventListener('input', function () {
        const t = parseFloat(inp.value.replace(',', '.')) || 0;
        out.textContent = 'Bs. ' + (t * 10).toLocaleString('es-VE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    });
})();
</script>
