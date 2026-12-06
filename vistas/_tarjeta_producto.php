<?php
/**
 * vistas/_tarjeta_producto.php  (v13)
 * Tarjeta de un medicamento en la ventana Productos. La incluye
 * vistas/productos.php dentro de la sección de cada departamento.
 *   $p           fila del medicamento (producto + categoría + productor)
 *   $dep_cant    unidades que hay EN ESTE departamento (lotes activos)
 *   $otros_deps  [['nombre' =>, 'cant' =>], ...] otros departamentos con unidades
 * Usa además $u, $es_personal, $tasa_cambio, $lotes_por_producto y
 * $botones_carrito de productos.php. Agregar al carrito sigue usando el
 * stock total del medicamento (la venta descuenta por lotes, FEFO).
 */
// v15: el estado de la tarjeta se mide sobre el ESTANTE (lo vendible).
// producto_stock es el total (estante + almacén) y no sirve para decidir
// si se puede vender.
            $estante_p  = (int) ($p['stock_estante'] ?? $p['producto_stock']);
            $minimo_p   = (int) $p['producto_stock_minimo'] > 0 ? (int) $p['producto_stock_minimo'] : STOCK_MINIMO;
            $bajo = $estante_p > 0 && $estante_p < $minimo_p;
            $sin_stock = $estante_p <= 0;
            $vencido = !empty($p['fecha_vencimiento']) && strtotime($p['fecha_vencimiento']) < time();
            $foto_url = !empty($p['producto_foto']) ? UPLOAD_URL . $p['producto_foto'] : '';
            // v10: precio que paga el cliente (con IVA) y formas de venta
            $modos      = producto_modos_venta($p);
            $modo_ppal  = reset($modos);
            $iva_pct_p  = (float) $modo_ppal['iva_pct'];
            $es_paq     = producto_es_paquete($p);
            $precio_bs = (!$es_paq && $iva_pct_p <= 0 && !empty($p['producto_precio_bs']))
                ? (float) $p['producto_precio_bs']
                : $modo_ppal['final'] * $tasa_cambio;
            $uds_paq    = $es_paq ? (int) $p['unidades_por_paquete'] : 1;
        ?>
        <div class="fd-product-card <?= $sin_stock ? 'fd-product-card--agotado' : '' ?> <?= $vencido ? 'fd-product-card--vencido' : '' ?>">
            <!-- Imagen del producto -->
            <div class="fd-product-card__img-wrap">
                <?php if ($foto_url): ?>
                    <img src="<?= e($foto_url) ?>" alt="<?= e($p['producto_nombre']) ?>"
                         class="fd-product-card__img"
                         loading="lazy">
                <?php else: ?>
                    <div class="fd-product-card__img-placeholder">
                        <i class="fas fa-pills"></i>
                    </div>
                <?php endif; ?>

                <!-- Badges superpuestos -->
                <div class="fd-product-card__badges">
                    <?php if ((int) $p['requiere_receta'] === 1): ?>
                        <span class="fd-product-card__badge fd-product-card__badge--rx">
                            <i class="fas fa-file-prescription me-1"></i> Rx
                        </span>
                    <?php endif; ?>
                    <?php if ($vencido): ?>
                        <span class="fd-product-card__badge fd-product-card__badge--vencido">
                            <i class="fas fa-exclamation-circle me-1"></i> Vencido
                        </span>
                    <?php elseif ($bajo && !$sin_stock): ?>
                        <span class="fd-product-card__badge fd-product-card__badge--bajo">
                            <i class="fas fa-exclamation-triangle me-1"></i> Stock bajo
                        </span>
                    <?php endif; ?>
                </div>

                <!-- Overlay de agotado -->
                <?php if ($sin_stock): ?>
                    <div class="fd-product-card__overlay">
                        <span>AGOTADO</span>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Cuerpo de la tarjeta -->
            <div class="fd-product-card__body">
                <!-- Categoría -->
                <span class="fd-product-card__categoria">
                    <?= e($p['categoria_nombre'] ?? 'Sin categoría') ?>
                </span>

                <!-- Nombre -->
                <h3 class="fd-product-card__nombre">
                    <?= e($p['producto_nombre']) ?>
                </h3>

                <!-- Concentración -->
                <?php if (!empty($p['concentracion'])): ?>
                    <p class="fd-product-card__concentracion"><?= e($p['concentracion']) ?></p>
                <?php endif; ?>

                <!-- Código -->
                <code class="fd-product-card__codigo"><?= e($p['producto_codigo']) ?></code>

                <!-- Productor -->
                <?php if (!empty($p['productor_nombre'])): ?>
                    <div class="fd-product-card__productor">
                        <i class="fas fa-industry me-1"></i>
                        <?= e($p['productor_nombre']) ?>
                        <?php if (!empty($p['productor_pais'])): ?>
                            <span class="fd-product-card__pais">· <?= e($p['productor_pais']) ?></span>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <!-- v13: otros departamentos donde también hay unidades -->
                <?php if (!empty($otros_deps)): ?>
                    <div class="fd-product-card__departamentos">
                        <span style="font-size:.7rem;color:var(--texto-secundario)">También en:</span>
                        <?php foreach (array_slice($otros_deps, 0, 3) as $od): ?>
                            <span class="fd-product-card__dep-badge" title="<?= (int) $od['cant'] ?> uds."><?= e($od['nombre']) ?></span>
                        <?php endforeach; ?>
                        <?php if (count($otros_deps) > 3): ?>
                            <span class="fd-product-card__dep-mas">+<?= count($otros_deps) - 3 ?></span>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <!-- Precio y Stock -->
                <div class="fd-product-card__footer-info">
                    <div class="fd-product-card__precios">
                        <?php if ($es_paq): ?>
                            <div style="font-size:.7rem;font-weight:700;color:var(--texto-secundario)">PAQUETE x<?= $uds_paq ?></div>
                        <?php endif; ?>
                        <div class="fd-product-card__precio-usd">
                            <?= moneda($modo_ppal['final']) ?>
                        </div>
                        <div class="fd-product-card__precio-bs">
                            Bs. <?= number_format($precio_bs, 2, ',', '.') ?>
                        </div>
                        <?php if (isset($modos['unidad'])): ?>
                            <div style="font-size:.72rem;color:var(--texto-secundario)">
                                Unidad: <strong><?= moneda($modos['unidad']['final']) ?></strong>
                            </div>
                        <?php endif; ?>
                        <div style="font-size:.68rem;color:var(--texto-secundario)">
                            <?= $iva_pct_p > 0 ? 'IVA ' . rtrim(rtrim(number_format($iva_pct_p, 2, '.', ''), '0'), '.') . '% incluido' : 'Exento de IVA' ?>
                        </div>
                    </div>
                    <div class="fd-product-card__stock">
                        <?php if ($sin_stock): ?>
                            <span class="fd-product-card__stock-badge fd-product-card__stock-badge--cero">
                                Agotado
                            </span>
                        <?php elseif ($bajo): ?>
                            <span class="fd-product-card__stock-badge fd-product-card__stock-badge--bajo">
                                <i class="fas fa-exclamation-triangle me-1"></i> <?= (int) $dep_cant ?> uds. aquí
                            </span>
                        <?php else: ?>
                            <span class="fd-product-card__stock-badge fd-product-card__stock-badge--ok">
                                <?= (int) $dep_cant ?> uds. aquí
                            </span>
                        <?php endif; ?>
                        <?php if ($es_paq && !$sin_stock): ?>
                            <div style="font-size:.72rem;color:var(--texto-secundario);text-align:right">
                                = <?= intdiv((int) $dep_cant, $uds_paq) ?> paq.
                                <?= (int) $dep_cant % $uds_paq ? '+ ' . ((int) $dep_cant % $uds_paq) . ' sueltas' : '' ?>
                            </div>
                        <?php endif; ?>
                        <?php if ($es_personal && (int) $p['lotes_total'] > 0): ?>
                            <div style="font-size:.72rem;color:var(--texto-secundario);margin-top:4px;line-height:1.3;text-align:right"
                                 title="El estante es lo vendible; el almacén baja al trasladar unidades a un departamento">
                                <i class="fas fa-warehouse me-1"></i>Almacén: <strong><?= (int) $p['stock_almacen'] ?></strong>
                                · Total: <strong><?= (int) $p['producto_stock'] ?></strong>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Fecha de vencimiento -->
                <?php if (!empty($p['fecha_vencimiento'])): ?>
                    <div class="fd-product-card__vencimiento <?= $vencido ? 'fd-product-card__vencimiento--rojo' : '' ?>">
                        <i class="fas fa-calendar-alt me-1"></i>
                        Vence: <?= e(date('d-m-Y', strtotime($p['fecha_vencimiento']))) ?>
                    </div>
                <?php endif; ?>

                <!-- v5: asignaciones (lotes) del medicamento -->
                <?php if ($u['admin'] || $u['agregador']):
                    $n_lotes = $lotes_por_producto[(int) $p['producto_id']] ?? 0;
                ?>
                    <a href="index.php?vista=asignaciones&producto=<?= (int) $p['producto_id'] ?>"
                       style="display:inline-block;margin-top:6px;font-size:.75rem;font-weight:600;text-decoration:none;color:var(--fd-azul)"
                       title="Ver y gestionar los lotes de este medicamento">
                        <i class="fas fa-boxes-stacked me-1"></i>
                        <?= $n_lotes ?> lote<?= $n_lotes !== 1 ? 's' : '' ?> · gestionar
                    </a>
                <?php endif; ?>
            </div>

            <!-- Acciones -->
            <div class="fd-product-card__actions">
                <?php
                $es_admin     = ($u['admin'] ?? false);
                $es_agregador = ($u['agregador'] ?? false);
                $es_cliente   = !$es_admin && !$es_agregador;
                ?>

                <?php if ($es_admin): ?>
                <!-- Admin: Edit + Delete + Add to cart -->
                <a class="fd-action-btn fd-action-btn--edit"
                   href="index.php?vista=producto_form&id=<?= (int) $p['producto_id'] ?>"
                   title="Editar medicamento" data-bs-toggle="tooltip" data-bs-placement="top">
                    <i class="fas fa-pen-to-square"></i> Editar
                </a>
                <!-- v14/v18: no se borra, se desactiva con su motivo (se puede
                     reactivar salvo pérdida/robo/vencido/dañado). El modal se
                     gestiona por delegación (ver script al final): funciona en
                     TODAS las tarjetas, no solo en la primera. -->
                <form method="POST" action="php/producto_eliminar.php" style="display:inline"
                      class="fd-form-baja-prod">
                    <?= csrf_input() ?>
                    <input type="hidden" name="id" value="<?= (int) $p['producto_id'] ?>">
                    <input type="hidden" name="motivo" value="">
                    <button type="submit" class="fd-action-btn fd-action-btn--delete"
                            data-nombre="<?= e($p['producto_nombre']) ?>"
                            title="Desactivar medicamento" data-bs-toggle="tooltip" data-bs-placement="top">
                        <i class="fas fa-box-archive"></i> Desactivar
                    </button>
                </form>
                <?= $botones_carrito($p, $modos, false) ?>

                <?php elseif ($es_agregador): ?>
                <!-- Agregador: Edit + Add to cart -->
                <a class="fd-action-btn fd-action-btn--edit"
                   href="index.php?vista=producto_form&id=<?= (int) $p['producto_id'] ?>"
                   title="Editar medicamento" data-bs-toggle="tooltip" data-bs-placement="top">
                    <i class="fas fa-pen-to-square"></i> Editar
                </a>
                <?= $botones_carrito($p, $modos, false) ?>

                <?php else: ?>
                <!-- Cliente / Visitante: solo Agregar al carrito -->
                <?= $botones_carrito($p, $modos, true) ?>
                <?php endif; ?>
            </div>
        </div>
<?php /* Modal + JS una sola vez. La vinculación es por DELEGACIÓN de eventos
         sobre document: antes el script se imprimía en la primera tarjeta y
         solo cubría los formularios ya renderizados, así que el resto enviaba
         el motivo vacío y el servidor respondía con el error "falta motivo". */
if (empty($GLOBALS['fd_baja_prod_js'])):
    $GLOBALS['fd_baja_prod_js'] = true; ?>
<div class="modal fade" id="modal-baja-prod" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="fas fa-box-archive me-2"></i> Dar de baja medicamento
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p class="mb-3">
                    Vas a dar de baja <strong id="baja-prod-nombre">este medicamento</strong>.
                    Dejará de aparecer en el catálogo y no se podrá vender; sus lotes,
                    ventas e historial se conservan.
                </p>
                <label class="form-label fw-semibold" for="baja-prod-motivo">Motivo de la baja *</label>
                <select class="form-select" id="baja-prod-motivo">
                    <option value="descontinuado">Descontinuado — ya no se vende (se puede reactivar)</option>
                    <option value="agotado">Agotado temporalmente (se puede reactivar)</option>
                    <option value="vencido">Vencido (retirado) — NO se podrá reactivar</option>
                    <option value="danado">Dañado / deteriorado — NO se podrá reactivar</option>
                    <option value="perdida">Pérdida (no se encuentra) — NO se podrá reactivar</option>
                    <option value="robo">Robo / hurto — NO se podrá reactivar</option>
                    <option value="otro">Otro</option>
                </select>
                <div class="alert alert-warning py-2 px-3 mt-2 mb-0" id="baja-prod-aviso"
                     style="display:none;font-size:.85rem">
                    <i class="fas fa-lock me-1"></i> Por este motivo el registro
                    <strong>no se podrá reactivar</strong>: la mercancía nueva debe
                    registrarse con una entrada al almacén.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-danger" id="baja-prod-confirmar">
                    <i class="fas fa-box-archive me-1"></i> Confirmar baja
                </button>
            </div>
        </div>
    </div>
</div>
<script>
(function () {
    'use strict';
    var pendiente = null;   // formulario de baja que espera la confirmación
    var modalEl   = document.getElementById('modal-baja-prod');
    var selMotivo = document.getElementById('baja-prod-motivo');
    var aviso     = document.getElementById('baja-prod-aviso');
    var BLOQUEAN  = ['vencido', 'danado', 'perdida', 'robo'];

    function pintarAviso() {
        aviso.style.display = BLOQUEAN.indexOf(selMotivo.value) >= 0 ? '' : 'none';
    }
    selMotivo.addEventListener('change', pintarAviso);

    // Delegación: el evento submit de CUALQUIER tarjeta pasa por aquí,
    // aunque la tarjeta se haya renderizado después de este script.
    document.addEventListener('submit', function (ev) {
        var form = ev.target;
        if (!form || !form.classList || !form.classList.contains('fd-form-baja-prod')) {
            return;
        }
        ev.preventDefault();
        pendiente = form;
        var btn = form.querySelector('button');
        document.getElementById('baja-prod-nombre').textContent =
            (btn && btn.dataset.nombre) ? btn.dataset.nombre : 'este medicamento';
        selMotivo.value = 'descontinuado';
        pintarAviso();
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    });

    document.getElementById('baja-prod-confirmar').addEventListener('click', function () {
        if (!pendiente) return;
        pendiente.querySelector('input[name=motivo]').value = selMotivo.value;
        bootstrap.Modal.getOrCreateInstance(modalEl).hide();
        pendiente.submit();   // .submit() no re-dispara el evento: no hay bucle
        pendiente = null;
    });
})();
</script>
<?php endif; ?>
