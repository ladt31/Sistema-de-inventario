<?php
/**
 * vistas/formas_pago.php
 * FORMAS DE PAGO (Gestión > Configuración > Formas de pago) — solo administradores.
 *
 * Lista todas las formas de pago (tabla metodo_pago) y permite:
 *   - agregar una nueva (ej. Binance Pay, Cashea, Biopago),
 *   - editarla (nombre, moneda, efectivo/vuelto, referencia, ícono, orden),
 *   - activarla o desactivarla (las inactivas no salen en el cobro).
 *   (v18) Ya no se eliminan: se desactivan y su historial queda intacto.
 * Las 6 originales no cambian de moneda ni de tipo efectivo.
 * Guarda php/forma_pago_guardar.php.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';

if (!puede_gestionar_usuarios()) {
    redirigir('index.php?vista=inicio&acceso=denegado');
}
$pdo = conexion();

$metodos = metodos_pago_tabla(true);
// Ventas que usaron cada forma de pago (las usadas no se pueden eliminar)
$usos = [];
foreach ($pdo->query(
    // venta y venta_pago tienen collations distintas: se unifican para el UNION
    'SELECT metodo COLLATE utf8mb4_unicode_ci AS metodo, COUNT(DISTINCT venta_id) n FROM venta_pago GROUP BY metodo
     UNION ALL SELECT metodo_pago COLLATE utf8mb4_unicode_ci, COUNT(*) FROM venta GROUP BY metodo_pago'
)->fetchAll() as $u) {
    $usos[$u['metodo']] = ($usos[$u['metodo']] ?? 0) + (int) $u['n'];
}

$iconos = [
    'fas fa-wallet' => 'Billetera', 'fas fa-money-bill-wave' => 'Billetes', 'fas fa-coins' => 'Monedas',
    'fas fa-mobile-screen-button' => 'Teléfono', 'fas fa-building-columns' => 'Banco',
    'fas fa-credit-card' => 'Tarjeta', 'fas fa-bolt' => 'Rayo', 'fab fa-bitcoin' => 'Cripto',
    'fas fa-qrcode' => 'Código QR', 'fas fa-globe' => 'Internet', 'fas fa-hand-holding-dollar' => 'Crédito',
    'fas fa-gift' => 'Tarjeta de regalo',
];

$editar = (string) ($_GET['editar'] ?? '');
$previo = $_SESSION['forma_pago_form'] ?? null;
unset($_SESSION['forma_pago_form']);
$es_nuevo = $editar === '' || !isset($metodos[$editar]);
$f = $previo ?? ($es_nuevo
    ? ['metodo_codigo' => '', 'metodo_nombre' => '', 'moneda' => 'BS', 'es_efectivo' => 0, 'permite_vuelto' => 0,
       'lleva_referencia' => 1, 'ref_tipo' => 'numerica', 'ref_min' => 4, 'ref_max' => 20,
       'icono' => 'fas fa-wallet', 'activo' => 1, 'orden' => 100, 'sistema' => 0]
    : $metodos[$editar]);
if ($previo && !$es_nuevo) {
    $f['sistema'] = $metodos[$editar]['sistema'];
}
$sistema = (int) ($f['sistema'] ?? 0) === 1;
?>

<div class="d-flex align-items-center justify-content-between flex-wrap gap-3 mb-4">
    <div>
        <h1 class="fd-section-title mb-1"><i class="fas fa-wallet me-2"></i> Formas de pago</h1>
        <p class="fd-section-subtitle mb-0">
            Agrega, edita, activa o desactiva las formas de pago que acepta la farmacia. Solo las activas aparecen al cobrar.
        </p>
    </div>
    <a class="btn fd-btn-outline px-3 py-2" href="index.php?vista=configuracion"><i class="fas fa-cog me-2"></i> Configuración</a>
</div>

<?= render_flash(); ?>

<div class="row g-4">
    <!-- ══════════ LISTA ══════════ -->
    <div class="col-xl-7">
        <div class="fd-table-card">
            <div class="table-responsive">
                <table class="table fd-table mb-0">
                    <thead><tr>
                        <th>Forma de pago</th><th>Moneda</th><th>Tipo</th><th>Referencia</th>
                        <th class="text-center">Estado</th><th class="text-end">Acciones</th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($metodos as $codigo => $m):
                        $regla = referencia_regla($codigo);
                        $usado = ($usos[$codigo] ?? 0) > 0; ?>
                        <tr style="<?= (int) $m['activo'] === 1 ? '' : 'opacity:.6' ?>">
                            <td>
                                <i class="<?= e($m['icono']) ?> me-2" style="color:var(--fd-azul-medio)"></i>
                                <span class="fw-bold"><?= e($m['metodo_nombre']) ?></span>
                                <div style="font-size:.72rem;color:var(--texto-secundario)">
                                    <?= e($codigo) ?><?= (int) $m['sistema'] === 1 ? ' · original' : '' ?>
                                    <?= $usado ? ' · usada en ' . (int) $usos[$codigo] . ' venta' . ($usos[$codigo] === 1 ? '' : 's') : '' ?>
                                </div>
                            </td>
                            <td><?= $m['moneda'] === 'USD' ? 'Dólares' : 'Bolívares' ?></td>
                            <td style="font-size:.82rem">
                                <?= (int) $m['es_efectivo'] === 1 ? 'Efectivo (genera vuelto)' : 'Electrónico' ?>
                                <?= (int) $m['permite_vuelto'] === 1 ? '<div style="color:var(--texto-secundario)">Sirve para dar vuelto</div>' : '' ?>
                            </td>
                            <td style="font-size:.8rem"><?= $regla ? e(ucfirst($regla['texto'])) : '<span style="color:var(--texto-secundario)">No pide</span>' ?></td>
                            <td class="text-center">
                                <span class="badge" style="background:<?= (int) $m['activo'] === 1 ? 'var(--fd-verde-medio)' : '#94A3B8' ?>;color:#fff">
                                    <?= (int) $m['activo'] === 1 ? 'Activa' : 'Inactiva' ?>
                                </span>
                            </td>
                            <td class="text-end">
                                <div class="d-inline-flex gap-1 flex-wrap justify-content-end">
                                    <a class="btn btn-sm fd-btn-outline" href="index.php?vista=formas_pago&editar=<?= e(urlencode($codigo)) ?>">Editar</a>
                                    <form method="POST" action="php/forma_pago_guardar.php" class="m-0">
                                        <?= csrf_input() ?>
                                        <input type="hidden" name="accion" value="<?= (int) $m['activo'] === 1 ? 'desactivar' : 'activar' ?>">
                                        <input type="hidden" name="codigo" value="<?= e($codigo) ?>">
                                        <button type="submit" class="btn btn-sm <?= (int) $m['activo'] === 1 ? 'btn-outline-warning' : 'btn-outline-success' ?>">
                                            <?= (int) $m['activo'] === 1 ? 'Desactivar' : 'Activar' ?>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="fd-table-footer" style="font-size:.8rem;color:var(--texto-secundario)">
                Una forma de pago usada en ventas no se elimina (se conserva en el historial): desactívala.
            </div>
        </div>
    </div>

    <!-- ══════════ FORMULARIO ══════════ -->
    <div class="col-xl-5">
        <div class="fd-form-card" id="form-forma-pago">
            <div class="fd-form-card__header">
                <h2 class="fd-form-card__title">
                    <i class="fas fa-<?= $es_nuevo ? 'plus' : 'pen' ?> me-2"></i>
                    <?= $es_nuevo ? 'Agregar forma de pago' : 'Editar «' . e($metodos[$editar]['metodo_nombre']) . '»' ?>
                </h2>
                <p class="fd-form-card__subtitle">
                    <?= $sistema ? 'Forma de pago original: su moneda y si es efectivo no se pueden cambiar.'
                                 : 'Ej.: Binance Pay (dólares, referencia alfanumérica) o Biopago (bolívares, referencia numérica).' ?>
                </p>
            </div>
            <div class="fd-form-card__body">
                <form method="POST" action="php/forma_pago_guardar.php">
                    <?= csrf_input() ?>
                    <input type="hidden" name="accion" value="<?= $es_nuevo ? 'crear' : 'editar' ?>">
                    <input type="hidden" name="codigo" value="<?= e($es_nuevo ? '' : $editar) ?>">
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label fw-semibold" for="fp_nombre">Nombre *</label>
                            <input class="form-control" type="text" id="fp_nombre" name="nombre" required minlength="3" maxlength="60"
                                   value="<?= e($f['metodo_nombre']) ?>" placeholder="Ej: Binance Pay" autocomplete="off"
                                   data-validar="metodo_pago" data-validar-param-excluir="<?= e($es_nuevo ? '' : $editar) ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold" for="fp_moneda">Moneda *</label>
                            <select class="form-select" id="fp_moneda" name="moneda" <?= $sistema ? 'disabled' : '' ?>>
                                <option value="BS" <?= $f['moneda'] === 'BS' ? 'selected' : '' ?>>Bolívares</option>
                                <option value="USD" <?= $f['moneda'] === 'USD' ? 'selected' : '' ?>>Dólares</option>
                            </select>
                        </div>
                        <div class="col-12">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="fp_efectivo" name="es_efectivo" value="1"
                                       <?= (int) $f['es_efectivo'] === 1 ? 'checked' : '' ?> <?= $sistema ? 'disabled' : '' ?>>
                                <label class="form-check-label" for="fp_efectivo">Es efectivo (el cliente puede entregar de más y se le da vuelto)</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="fp_vuelto" name="permite_vuelto" value="1"
                                       <?= (int) $f['permite_vuelto'] === 1 ? 'checked' : '' ?>>
                                <label class="form-check-label" for="fp_vuelto">Sirve para entregar el vuelto</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="fp_ref" name="lleva_referencia" value="1"
                                       <?= (int) $f['lleva_referencia'] === 1 ? 'checked' : '' ?>>
                                <label class="form-check-label" for="fp_ref">Pide número de referencia (obligatorio al cobrar)</label>
                            </div>
                        </div>
                        <div class="col-md-4" data-fp-ref>
                            <label class="form-label fw-semibold" for="fp_ref_tipo">Referencia</label>
                            <select class="form-select" id="fp_ref_tipo" name="ref_tipo">
                                <option value="numerica" <?= $f['ref_tipo'] === 'numerica' ? 'selected' : '' ?>>Solo números</option>
                                <option value="alfanumerica" <?= $f['ref_tipo'] === 'alfanumerica' ? 'selected' : '' ?>>Letras y números</option>
                            </select>
                        </div>
                        <div class="col-6 col-md-4" data-fp-ref>
                            <label class="form-label fw-semibold" for="fp_ref_min">Mínimo</label>
                            <input class="form-control" type="number" id="fp_ref_min" name="ref_min" min="1" max="30" step="1"
                                   value="<?= (int) $f['ref_min'] ?>">
                        </div>
                        <div class="col-6 col-md-4" data-fp-ref>
                            <label class="form-label fw-semibold" for="fp_ref_max">Máximo</label>
                            <input class="form-control" type="number" id="fp_ref_max" name="ref_max" min="1" max="30" step="1"
                                   value="<?= (int) $f['ref_max'] ?>">
                        </div>
                        <div class="col-md-8">
                            <label class="form-label fw-semibold" for="fp_icono">Ícono</label>
                            <select class="form-select" id="fp_icono" name="icono">
                                <?php foreach ($iconos as $clase => $etq): ?>
                                    <option value="<?= e($clase) ?>" <?= $f['icono'] === $clase ? 'selected' : '' ?>><?= e($etq) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold" for="fp_orden">Orden</label>
                            <input class="form-control" type="number" id="fp_orden" name="orden" min="0" max="999" step="1"
                                   value="<?= (int) $f['orden'] ?>">
                        </div>
                        <div class="col-12">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="fp_activo" name="activo" value="1"
                                       <?= (int) $f['activo'] === 1 ? 'checked' : '' ?>>
                                <label class="form-check-label" for="fp_activo">Activa (aparece en la pantalla de cobro)</label>
                            </div>
                        </div>
                    </div>
                    <div class="d-flex gap-3 flex-wrap pt-3 mt-3" style="border-top:1px solid var(--borde-color)">
                        <button type="submit" class="btn fd-btn-primary px-4 py-2">
                            <i class="fas fa-save me-2"></i> <?= $es_nuevo ? 'Agregar' : 'Guardar cambios' ?>
                        </button>
                        <?php if (!$es_nuevo): ?>
                            <a class="btn fd-btn-outline px-4 py-2" href="index.php?vista=formas_pago">Nueva forma de pago</a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
// Los datos de la referencia solo se ven si la forma de pago la pide;
// el efectivo siempre puede servir para dar vuelto
(function () {
    const ref = document.getElementById('fp_ref');
    const efectivo = document.getElementById('fp_efectivo');
    const vuelto = document.getElementById('fp_vuelto');
    function pintar() {
        document.querySelectorAll('[data-fp-ref]').forEach(el => { el.style.display = ref.checked ? '' : 'none'; });
        if (efectivo.checked && !efectivo.disabled) vuelto.checked = true;
    }
    ref.addEventListener('change', pintar);
    efectivo.addEventListener('change', pintar);
    pintar();
})();
</script>
