<?php
/**
 * vistas/carrito.php
 * Carrito de compras — muestra precio USD y el precio Bs guardado globalmente.
 */
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/inventario.php';
exigir_login();

$carrito = $_SESSION['carrito'] ?? [];
$cart_empty = empty($carrito);

// v18: volver del cobro suelta la reserva temporal (las unidades quedan
// libres para otros cajeros); al entrar a cobrar se vuelven a apartar.
reserva_liberar(conexion(), reserva_sesion_id());

// Tasa de cambio AUTOMÁTICA: se refresca desde el BCV si la última
// actualización tiene más de 12 h; si la red falla usa la última guardada.
$tasa_cambio  = tasa_cambio_auto();
$tasa_fecha   = obtener_config('tasa_cambio_fecha');
$tasa_origen  = obtener_config('tasa_cambio_origen', 'manual');

$total_usd = 0.0;
$total_bs  = 0.0;
foreach ($carrito as $item) {
    $total_usd += $item['precio'] * $item['cantidad'];
    $total_bs  += $item['precio'] * $tasa_cambio * $item['cantidad'];
}
?>

<!-- ── Modal de confirmación: eliminar producto del carrito ── -->
<div id="modal-eliminar" style="
    display:none; position:fixed; inset:0; z-index:9999;
    background:rgba(15,23,42,.55); backdrop-filter:blur(4px);
    align-items:center; justify-content:center;
" role="dialog" aria-modal="true" aria-labelledby="modal-eliminar-titulo">
    <div style="
        background:var(--fondo-tarjeta); border-radius:1.25rem;
        padding:2rem 2rem 1.5rem; max-width:380px; width:90%;
        box-shadow:0 20px 60px rgba(0,0,0,.25);
        animation:modalIn .22s cubic-bezier(.34,1.56,.64,1) both;
        position:relative;
    ">
        <div style="
            width:64px; height:64px; border-radius:50%;
            background:#FEE2E2; display:flex; align-items:center;
            justify-content:center; margin:0 auto 1.25rem;
        ">
            <i class="fas fa-trash-alt" style="font-size:1.6rem;color:#DC2626;"></i>
        </div>
        <h3 id="modal-eliminar-titulo" style="
            font-family:var(--fuente-titulo); font-size:1.15rem;
            font-weight:800; color:var(--fd-azul);
            text-align:center; margin-bottom:.5rem;
        ">¿Quitar del carrito?</h3>
        <p id="modal-eliminar-msg" style="
            text-align:center; color:var(--texto-secundario);
            font-size:.9rem; margin-bottom:1.5rem; line-height:1.5;
        "></p>
        <div style="display:flex; gap:.75rem;">
            <button onclick="cerrarModalEliminar()" style="
                flex:1; padding:.7rem; border-radius:.75rem;
                border:2px solid var(--borde-color); background:var(--fondo-input);
                color:var(--texto-principal); font-weight:700; font-size:.9rem;
                cursor:pointer; transition:background .2s;
            ">Cancelar</button>
            <a id="modal-eliminar-btn" href="#" style="
                flex:1; padding:.7rem; border-radius:.75rem;
                background:linear-gradient(135deg,#DC2626,#B91C1C);
                color:white; font-weight:800; font-size:.9rem;
                text-align:center; text-decoration:none;
                box-shadow:0 4px 0 #991B1B, 0 6px 16px rgba(220,38,38,.35);
                display:block;
            "><i class="fas fa-trash-alt me-1"></i> Quitar</a>
        </div>
    </div>
</div>

<style>
@keyframes modalIn {
    from { opacity:0; transform:scale(.85) translateY(12px); }
    to   { opacity:1; transform:scale(1) translateY(0); }
}
.fd-remove-btn {
    width:36px; height:36px; border-radius:50%;
    background:#FEE2E2; border:2px solid #FECACA;
    color:#DC2626; display:inline-flex; align-items:center;
    justify-content:center; font-size:.85rem;
    transition:background .2s, transform .15s, box-shadow .2s;
    text-decoration:none; cursor:pointer;
}
.fd-remove-btn:hover {
    background:#DC2626; border-color:#DC2626; color:white;
    transform:scale(1.18);
    box-shadow:0 4px 14px rgba(220,38,38,.4);
}
.fd-remove-btn:active { transform:scale(.95); }
tr.fd-removing {
    transition:opacity .35s ease, transform .35s ease;
    opacity:0; transform:translateX(20px); pointer-events:none;
}
</style>

<div class="d-flex align-items-center justify-content-between flex-wrap gap-3 mb-4">
    <div>
        <h1 class="fd-section-title mb-1">
            <i class="fas fa-shopping-cart me-2"></i> Carrito de Compras
        </h1>
        <p class="fd-section-subtitle mb-0">
            Revisa los medicamentos antes de procesar la venta.
        </p>
    </div>
    <?php if (!$cart_empty): ?>
    <a href="php/carrito_eliminar.php?vaciar=1"
       class="btn btn-outline-danger px-3 py-2"
       onclick="return confirm('¿Seguro que deseas vaciar el carrito completo?');">
        <i class="fas fa-trash-alt me-2"></i> Vaciar Carrito
    </a>
    <?php endif; ?>
</div>

<?= render_flash(); ?>

<?php if ($cart_empty): ?>
    <div class="card shadow-sm border-0" style="border-radius:var(--borde-radio-lg);text-align:center;padding:4rem 2rem;background:var(--fondo-tarjeta);">
        <div class="card-body">
            <div style="font-size:4rem;color:var(--texto-placeholder);margin-bottom:1.5rem;">
                <i class="fas fa-shopping-basket"></i>
            </div>
            <h3 class="fw-bold" style="color:var(--fd-azul);font-family:var(--fuente-titulo);">El carrito está vacío</h3>
            <p class="text-muted mb-4">No has agregado ningún medicamento a tu carrito aún.</p>
            <a href="index.php?vista=productos" class="btn fd-btn-primary px-4 py-2" style="border-radius:var(--borde-radio);">
                <i class="fas fa-pills me-2"></i> Explorar Productos
            </a>
        </div>
    </div>
<?php else: ?>
    <!-- v6: resumen de cantidades con error (lo llena js/carrito_validacion.js) -->
    <div id="carrito-aviso" class="alert alert-danger py-2 px-3 mb-3" role="alert" style="display:none"></div>

    <div class="row g-4">
        <!-- Tabla de Productos -->
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm" style="border-radius:var(--borde-radio-lg);background:var(--fondo-tarjeta);overflow:hidden;">
                <form action="php/carrito_actualizar.php" method="POST" id="formActualizarCarrito"
                      data-tasa="<?= (float) $tasa_cambio ?>"
                      data-url-stock="php/carrito_stock_disponible.php">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0" style="min-width:600px;">
                            <thead style="background:var(--fd-azul-light);color:var(--fd-azul);">
                                <tr>
                                    <th class="ps-4 py-3 fw-semibold border-0">Producto</th>
                                    <th class="py-3 fw-semibold border-0">Precio USD</th>
                                    <th class="py-3 fw-semibold border-0">Precio Bs.</th>
                                    <th class="py-3 fw-semibold text-center border-0" style="width:130px;">Cantidad</th>
                                    <th class="py-3 fw-semibold text-end border-0">Subtotal Bs.</th>
                                    <th class="py-3 border-0" style="width:60px;"></th>
                                </tr>
                            </thead>
                            <tbody class="border-top-0">
                                <?php foreach ($carrito as $id => $item):
                                    $precio_bs_item = $item['precio'] * $tasa_cambio;
                                    $subtotal_usd   = $item['precio'] * $item['cantidad'];
                                    $subtotal_bs    = $precio_bs_item * $item['cantidad'];
                                ?>
                                <tr id="fila-item-<?= e((string) $id) ?>">
                                    <td class="ps-4 py-3">
                                        <div class="fw-bold" style="color:var(--texto-principal);font-size:1.05rem;"><?= e($item['nombre']) ?></div>
                                        <div style="font-size:.85rem;color:var(--texto-secundario);">ID: <?= (int) $item['id'] ?><?php if (isset($item['iva_pct'])): ?> · <?= (float) $item['iva_pct'] > 0 ? 'IVA ' . rtrim(rtrim(number_format((float) $item['iva_pct'], 2, '.', ''), '0'), '.') . '% incluido' : 'Exento de IVA' ?><?php endif; ?><?php if ((int) ($item['unidades'] ?? 1) > 1): ?> · <?= (int) $item['unidades'] ?> uds. c/u<?php endif; ?></div>
                                    </td>
                                    <td class="py-3" style="color:var(--fd-verde-medio);font-weight:600;">
                                        $<?= number_format($item['precio'], 2) ?>
                                    </td>
                                    <td class="py-3" style="font-weight:600;color:var(--fd-azul)">
                                        Bs. <?= number_format($precio_bs_item, 2, ',', '.') ?>
                                    </td>
                                    <td class="py-3">
                                        <input type="number" name="cantidades[<?= e((string) $id) ?>]"
                                               class="form-control text-center" value="<?= (int) $item['cantidad'] ?>"
                                               min="1" max="9999" step="1" inputmode="numeric" required
                                               data-precio="<?= (float) $item['precio'] ?>"
                                               data-nombre="<?= e($item['nombre']) ?>"
                                               aria-label="Cantidad de <?= e($item['nombre']) ?>"
                                               style="border-radius:.5rem;background:var(--fondo-input);border:1px solid var(--borde-color);">
                                    </td>
                                    <td class="py-3 text-end">
                                        <div class="fw-bold" style="color:var(--texto-principal);" data-subtotal-bs>
                                            Bs. <?= number_format($subtotal_bs, 2, ',', '.') ?>
                                        </div>
                                        <div style="font-size:.85rem;color:var(--texto-secundario);" data-subtotal-usd>
                                            $<?= number_format($subtotal_usd, 2) ?>
                                        </div>
                                    </td>
                                    <td class="py-3 text-center">
                                        <button type="button"
                                                class="fd-remove-btn"
                                                title="Quitar <?= e($item['nombre']) ?>"
                                                onclick="confirmarEliminar('<?= e((string) $id) ?>', '<?= e(addslashes($item['nombre'])) ?>')">
                                            <i class="fas fa-times"></i>
                                        </button>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </form>
            </div>
        </div>

        <!-- Resumen y Checkout -->
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm" style="border-radius:var(--borde-radio-lg);background:var(--fondo-tarjeta);">
                <div class="card-body p-4">
                    <h4 class="fw-bold mb-4" style="color:var(--fd-azul);font-family:var(--fuente-titulo);">Resumen de Venta</h4>

                    <div class="d-flex justify-content-between mb-3" style="font-size:1.1rem;color:var(--texto-secundario);">
                        <span>Subtotal USD</span>
                        <span id="subtotal_usd_label" class="fw-semibold">$<?= number_format($total_usd, 2) ?></span>
                    </div>

                    <div class="p-3 mb-3" style="background:var(--fd-azul-light);border-radius:var(--borde-radio);">
                        <div class="d-flex justify-content-between align-items-center">
                            <span style="font-size:.9rem;color:var(--fd-azul);font-weight:600;">
                                <i class="fas fa-coins me-1"></i> Tasa BCV
                            </span>
                            <span class="fw-bold" style="color:var(--fd-azul);">
                                Bs. <?= number_format($tasa_cambio, 2, ',', '.') ?>
                            </span>
                        </div>
                        <div class="d-flex justify-content-between align-items-center mt-1">
                            <small style="color:var(--texto-secundario);">
                                <?= $tasa_fecha ? 'Actualizada: '.e(date('d/m/Y H:i', strtotime($tasa_fecha))) : 'Tasa manual' ?>
                            </small>
                            <?php if (puede_gestionar_usuarios()): ?>
                            <span class="d-inline-flex gap-1">
                                <a href="php/tasa_guardar.php?accion=bcv" class="btn btn-sm btn-outline-primary py-0 px-2"
                                   title="Traer la tasa oficial del BCV ahora">
                                    <i class="fas fa-sync-alt"></i> Actualizar
                                </a>
                                <a href="index.php?vista=tasacion" class="btn btn-sm btn-outline-primary py-0 px-2">
                                    Tasación
                                </a>
                            </span>
                            <?php else: ?>
                            <small style="color:var(--texto-secundario);">Fijada por el administrador</small>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="d-flex justify-content-between mb-3" style="font-size:1.1rem;color:var(--texto-secundario);">
                        <span>Total en Bolívares</span>
                        <span id="total_bs_label" class="fw-semibold" style="color:var(--fd-azul);">
                            Bs. <?= number_format($total_bs, 2, ',', '.') ?>
                        </span>
                    </div>

                    <hr class="my-4" style="border-color:var(--borde-color);opacity:.5;">

                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <span class="fs-5 fw-bold" style="color:var(--texto-principal);">TOTAL USD</span>
                        <span id="total_usd_label" class="fs-2 fw-bold" style="color:var(--fd-verde-medio);">$<?= number_format($total_usd, 2) ?></span>
                    </div>

                    <!-- v6: el cobro (formas de pago, vuelto y cliente) tiene su propia pantalla -->
                    <a href="index.php?vista=pago" id="btn-pagar" class="btn fd-btn-primary w-100 py-3 fs-5 shadow-sm" style="border-radius:var(--borde-radio);">
                        <i class="fas fa-cash-register me-2"></i> Pagar
                    </a>
                </div>
            </div>
        </div>
    </div>

    <!-- v6: dos validaciones de la cantidad, como en el formulario de medicamento:
         · js/carrito_validacion.js — FORMATO (entero de 1 a 9999, sin ceros a la
           izquierda, aviso desde 100), vista previa de totales y «Pagar» bloqueado.
         · js/carrito_stock.js — BASE DE DATOS con fetch (AJAX) a
           php/carrito_stock_disponible.php: ¿hay stock para esa cantidad?
         Va primero el de formato: el de stock usa su función actualizar(). -->
    <style>
    .fd-validacion { font-size:.75rem; margin-top:.3rem; min-height:0; text-align:center; line-height:1.3; }
    .fd-validacion:empty { display:none; }
    .fd-validacion--error { color:#DC2626; font-weight:600; }
    .fd-validacion--aviso { color:#B45309; font-weight:600; }
    .fd-validacion--ok    { color:var(--fd-verde-medio); font-weight:600; }
    .fd-validacion--cargando { color:var(--texto-secundario); font-style:italic; }
    .fd-validacion--ok::before    { content:'\2714  '; }
    .fd-validacion--error::before { content:'\2716  '; }
    .fd-validacion--aviso::before { content:'\26A0  '; }
    .form-control.fd-campo-aviso, .form-control.fd-campo-aviso:focus {
        border-color:#F59E0B; box-shadow:0 0 0 .2rem rgba(245,158,11,.2);
    }
    </style>
    <script src="js/carrito.js?v=<?= (int) @filemtime(__DIR__ . '/../js/carrito.js') ?>"></script>

    <script>
        // Actualizar cantidad al cambiar. Respaldo: si cargó
        // js/carrito_validacion.js, ese script revisa la cantidad antes de enviar.
        if (!window.FDValidacionCarrito) {
            document.querySelectorAll('input[name^="cantidades"]').forEach(input => {
                input.addEventListener('change', function() {
                    document.getElementById('formActualizarCarrito').submit();
                });
            });
        }

        // ── Modal de confirmación para eliminar ──────────────
        var _itemIdEliminar = null;

        function confirmarEliminar(itemId, nombre) {
            _itemIdEliminar = itemId;
            document.getElementById('modal-eliminar-msg').textContent =
                '«' + nombre + '» será quitado de tu carrito.';
            document.getElementById('modal-eliminar-btn').href =
                'php/carrito_eliminar.php?id=' + itemId;
            document.getElementById('modal-eliminar').style.display = 'flex';
            var fila = document.getElementById('fila-item-' + itemId);
            if (fila) fila.style.outline = '2px solid #FCA5A5';
        }

        function cerrarModalEliminar() {
            document.getElementById('modal-eliminar').style.display = 'none';
            if (_itemIdEliminar) {
                var fila = document.getElementById('fila-item-' + _itemIdEliminar);
                if (fila) fila.style.outline = '';
            }
            _itemIdEliminar = null;
        }

        // Cerrar al hacer click fuera del modal
        document.getElementById('modal-eliminar').addEventListener('click', function(e) {
            if (e.target === this) cerrarModalEliminar();
        });

        // Cerrar con tecla Escape
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') cerrarModalEliminar();
        });

        // Animación de slide-out al confirmar
        document.getElementById('modal-eliminar-btn').addEventListener('click', function() {
            if (_itemIdEliminar) {
                var fila = document.getElementById('fila-item-' + _itemIdEliminar);
                if (fila) fila.classList.add('fd-removing');
            }
        });
    </script>
<?php endif; ?>
