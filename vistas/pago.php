<?php
/**
 * vistas/pago.php  (v6)
 * Pantalla de cobro: se llega desde el botón "Pagar" del carrito.
 *
 * A la izquierda van los datos del cliente (obligatorios, salvo factura
 * genérica) y las formas de pago (una o varias) con el monto de cada una; a la derecha un visor muestra el total, lo
 * recibido y lo que falta o el vuelto. El vuelto solo lo genera el
 * efectivo y lo autoriza un administrador con su clave.
 *
 * Las validaciones de aquí se repiten en php/venta_procesar.php.
 */
require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/inventario.php';
exigir_login();

$carrito = $_SESSION['carrito'] ?? [];
if (empty($carrito)) {
    redirigir('index.php?vista=carrito');
}

// Misma tasa que muestra el carrito
$tasa_cambio = tasa_cambio_auto();

$total_usd = 0.0;
$unidades  = 0;
foreach ($carrito as $item) {
    $total_usd += $item['precio'] * $item['cantidad'];
    $unidades  += (int) $item['cantidad'];
}
$total_bs = $total_usd * $tasa_cambio;

// v18: apartar temporalmente las unidades del carrito para que otro
// cajero no venda lo mismo mientras se cobra (se sueltan al volver al
// carrito, al completar la venta o al vencerse la reserva).
$pdo_res        = conexion();
$sesion_reserva = reserva_sesion_id();
$desglose_stock = [];
foreach ($carrito as $item) {
    $pid = (int) $item['id'];
    if (!isset($desglose_stock[$pid])) {
        $desglose_stock[$pid] = inv_ubicaciones($pdo_res, $pid);
    }
    $uds_apartar = (int) $item['cantidad'] * max(1, (int) ($item['unidades'] ?? 1));
    reserva_guardar($pdo_res, $sesion_reserva, $pid, $uds_apartar);
}

// Si la venta no pudo procesarse (falta dinero, clave del administrador
// incorrecta...) se recupera lo que el cajero ya había escrito.
$borrador = $_SESSION['pago_borrador'] ?? [];
unset($_SESSION['pago_borrador']);

$iconos = [
    'EFECTIVO_USD'  => 'fas fa-money-bill-wave',
    'EFECTIVO_BS'   => 'fas fa-coins',
    'PAGO_MOVIL'    => 'fas fa-mobile-screen-button',
    'TRANSFERENCIA' => 'fas fa-building-columns',
    'PUNTO_VENTA'   => 'fas fa-credit-card',
    'ZELLE'         => 'fas fa-bolt',
];

$pago_cfg = [
    'tasa'          => (float) $tasa_cambio,
    'total_usd'     => round($total_usd, 2),
    'total_bs'      => round($total_bs, 2),
    'tolerancia_bs' => pago_tolerancia_bs((float) $tasa_cambio),
    'metodos'       => [],
    'vuelto'        => [],
    'inicial'       => array_values(array_filter(
        $borrador['pagos'] ?? [],
        fn($p) => isset(metodos_pago_activos()[$p['metodo'] ?? ''])
    )),
    'vuelto_metodo' => $borrador['vuelto_metodo'] ?? '',
];
// Solo las formas de pago activas (Gestión > Configuración); la referencia
// es obligatoria y con el formato de referencia_regla() (config/helpers.php)
foreach (metodos_pago_activos() as $mp_codigo => $mp_etiqueta) {
    $regla = referencia_regla($mp_codigo);
    $pago_cfg['metodos'][$mp_codigo] = [
        'etiqueta'   => $mp_etiqueta,
        'icono'      => metodos_pago_tabla()[$mp_codigo]['icono'] ?? ($iconos[$mp_codigo] ?? 'fas fa-wallet'),
        'moneda'     => metodo_pago_moneda($mp_codigo),
        'efectivo'   => metodo_pago_es_efectivo($mp_codigo),
        'referencia' => metodo_pago_lleva_referencia($mp_codigo),
        'ref_regex'  => $regla['js'] ?? '',
        'ref_texto'  => $regla['texto'] ?? '',
    ];
}
// Vuelto entregado por un medio que lleva referencia (p. ej. Pago Móvil):
// la referencia es opcional, pero si se escribe debe tener su formato
$pago_cfg['vuelto_ref'] = [];
foreach (metodos_vuelto() as $mv_codigo => $mv_etiqueta) {
    if ($regla_v = referencia_regla($mv_codigo)) {
        $pago_cfg['vuelto_ref'][$mv_codigo] = ['regex' => $regla_v['js'], 'texto' => $regla_v['texto']];
    }
}
foreach (metodos_vuelto() as $mv_codigo => $mv_etiqueta) {
    $pago_cfg['vuelto'][$mv_codigo] = metodo_pago_moneda($mv_codigo);
}
$cliente_generico = !empty($borrador['cliente_generico']);
// Un administrador que cobra solo tiene que escribir su clave
$admin_defecto = $borrador['admin_usuario']
    ?? (puede_gestionar_usuarios() ? (usuario_actual()['login'] ?? '') : '');
?>

<style>
.fd-cobro-card {
    border-radius:var(--borde-radio-lg); background:var(--fondo-tarjeta);
    box-shadow:var(--sombra-sm); padding:1.25rem; margin-bottom:1rem;
}
.fd-cobro-card__titulo {
    font-family:var(--fuente-titulo); font-weight:800; font-size:1.05rem;
    color:var(--fd-azul); margin-bottom:.9rem;
    display:flex; align-items:center; gap:.5rem;
}
.fd-cobro-paso {
    width:26px; height:26px; border-radius:50%; flex:none;
    background:var(--fd-amarillo); color:#1E3A8A;
    display:inline-flex; align-items:center; justify-content:center;
    font-size:.85rem; font-weight:800;
}

/* Botones de forma de pago */
.fd-metodos { display:grid; grid-template-columns:repeat(3, 1fr); gap:.75rem; }
@media (max-width:575.98px) { .fd-metodos { grid-template-columns:repeat(2, 1fr); } }
.fd-metodo {
    position:relative; width:100%; min-height:104px;
    display:flex; flex-direction:column; align-items:center; justify-content:center; gap:.35rem;
    padding:.9rem .5rem; border-radius:var(--borde-radio-lg);
    border:2px solid var(--borde-color); background:var(--fondo-input);
    color:var(--texto-principal); font-weight:700; font-size:.92rem; line-height:1.2;
    cursor:pointer; transition:transform .1s, border-color .15s, box-shadow .15s, background .15s;
}
.fd-metodo i { font-size:1.6rem; color:var(--fd-azul-medio); }
.fd-metodo:hover, .fd-metodo:focus-visible {
    border-color:var(--fd-azul-medio); transform:translateY(-2px);
    box-shadow:var(--sombra-md); outline:none;
}
.fd-metodo:active { transform:translateY(0); }
.fd-metodo__moneda {
    font-size:.68rem; font-weight:800; padding:.05rem .55rem; border-radius:99px;
    background:var(--fd-azul-light); color:var(--fd-azul-medio);
}
.fd-metodo.en-uso { border-color:var(--fd-verde-medio); background:var(--fd-verde-light); }
.fd-metodo.en-uso::after {
    content:'\f00c'; font-family:'Font Awesome 6 Free'; font-weight:900;
    position:absolute; top:.4rem; right:.55rem; font-size:.8rem; color:var(--fd-verde-medio);
}

/* Pagos recibidos */
.fd-pago {
    border:1px solid var(--borde-color); border-radius:.85rem;
    padding:.75rem .85rem; margin-bottom:.65rem; background:var(--fondo-input);
}
.fd-pago__icono {
    width:34px; height:34px; border-radius:50%; flex:none;
    background:var(--fd-azul-light); color:var(--fd-azul-medio);
    display:inline-flex; align-items:center; justify-content:center;
}
.fd-pago__monto { font-size:1.15rem; font-weight:700; }
.fd-pago__equiv { font-size:.78rem; color:var(--texto-secundario); margin-top:.3rem; min-height:1.15em; }
.fd-billete {
    border:1px solid var(--borde-color); background:var(--fondo-tarjeta); color:var(--texto-principal);
    border-radius:99px; padding:.2rem .7rem; font-size:.8rem; font-weight:700; cursor:pointer;
}
.fd-billete:hover { border-color:var(--fd-azul-medio); color:var(--fd-azul-medio); }
.fd-pagos-vacio {
    text-align:center; padding:1.5rem 1rem; color:var(--texto-secundario);
    border:2px dashed var(--borde-color); border-radius:.85rem;
}

/* Visor de caja */
.fd-caja {
    background:linear-gradient(135deg, #1E3A8A, #172554); color:#fff;
    border-radius:var(--borde-radio-lg); padding:1.25rem 1.4rem;
    box-shadow:var(--sombra-lg);
}
.fd-caja__etq { font-size:.72rem; letter-spacing:.08em; text-transform:uppercase; font-weight:700; opacity:.75; }
.fd-caja__total {
    font-family:var(--fuente-titulo); font-size:2.7rem; font-weight:800;
    color:#F5C400; line-height:1.1;
}
.fd-caja__bs { font-size:1.05rem; font-weight:600; opacity:.9; }
.fd-caja__fila {
    display:flex; justify-content:space-between; align-items:baseline; gap:1rem;
    padding:.55rem 0; border-top:1px solid rgba(255,255,255,.16); margin-top:.9rem;
}
.fd-caja__saldo {
    border-radius:.85rem; padding:.75rem 1rem; margin-top:.35rem;
    background:rgba(255,255,255,.12); color:#fff;
    display:flex; justify-content:space-between; align-items:center; gap:1rem;
}
.fd-caja__saldo-monto { font-family:var(--fuente-titulo); font-size:1.6rem; font-weight:800; line-height:1.1; text-align:right; }
.fd-caja__saldo small { display:block; font-size:.78rem; font-weight:600; opacity:.85; text-align:right; }
.fd-caja__saldo--falta  { background:#FEE2E2; color:#991B1B; }
.fd-caja__saldo--ok     { background:#DCFCE7; color:#166534; }
.fd-caja__saldo--vuelto { background:#FEF3C7; color:#92400E; }
.fd-caja details { margin-top:.9rem; font-size:.85rem; }
.fd-caja summary { cursor:pointer; opacity:.85; font-weight:600; }
.fd-caja__item { display:flex; justify-content:space-between; gap:1rem; padding:.2rem 0; opacity:.9; }

/* Vuelto */
.fd-vuelto {
    border:2px dashed #F59E0B; border-radius:var(--borde-radio-lg);
    padding:1rem; background:rgba(245,158,11,.08); margin-top:1rem;
}
.fd-cobro-lateral { position:sticky; top:1rem; }

/* Qué falta para registrar la venta */
.fd-cobro-estado {
    border-radius:var(--borde-radio-lg); padding:.8rem 1rem; margin-top:1rem;
    font-size:.9rem; border:2px solid transparent;
}
.fd-cobro-estado ul { margin:.35rem 0 0; padding-left:1.2rem; }
.fd-cobro-estado--falta { background:#FEF3C7; color:#92400E; border-color:#FCD34D; }
.fd-cobro-estado--error { background:#FEE2E2; color:#991B1B; border-color:#DC2626; }
.fd-cobro-estado--listo { background:#DCFCE7; color:#166534; border-color:#86EFAC; }
.fd-btn-espera { opacity:.55; }
</style>

<div class="d-flex align-items-center justify-content-between flex-wrap gap-3 mb-4">
    <div>
        <h1 class="fd-section-title mb-1">
            <i class="fas fa-cash-register me-2"></i> Cobrar venta
        </h1>
        <p class="fd-section-subtitle mb-0">
            Elige una o varias formas de pago y confirma los montos.
        </p>
    </div>
    <a href="index.php?vista=carrito" class="btn fd-btn-outline px-3 py-2">
        <i class="fas fa-arrow-left me-2"></i> Volver al carrito
    </a>
</div>

<?= render_flash(); ?>

<form action="php/venta_procesar.php" method="POST" id="formVenta" autocomplete="off" novalidate>
    <?= csrf_input() ?>
    <div class="row g-4">

        <!-- ══════════ Formas de pago ══════════ -->
        <div class="col-lg-7">
            <!-- Paso 1: a nombre de quién sale la factura. Los datos son
                 obligatorios, salvo que se marque "Factura genérica" -->
            <div class="fd-cobro-card">
                <div class="fd-cobro-card__titulo">
                    <span class="fd-cobro-paso">1</span> Datos del cliente
                </div>
                <div class="row g-2">
                    <div class="col-sm-5">
                        <label class="form-label fw-semibold" for="cliente_documento" style="color:var(--texto-principal);">Cédula / RIF *</label>
                        <input class="form-control" type="text" name="cliente_documento" id="cliente_documento"
                               maxlength="30" placeholder="V-12345678" autocomplete="off"
                               data-validar="documento" data-validar-normalizar
                               value="<?= e($borrador['cliente_documento'] ?? '') ?>"
                               <?= $cliente_generico ? 'disabled' : 'autofocus' ?>>
                    </div>
                    <div class="col-sm-7">
                        <label class="form-label fw-semibold" for="cliente_nombre" style="color:var(--texto-principal);">Nombre o razón social *</label>
                        <input class="form-control" type="text" name="cliente_nombre" id="cliente_nombre"
                               maxlength="120" placeholder="Nombre y apellido"
                               value="<?= e($borrador['cliente_nombre'] ?? '') ?>"
                               <?= $cliente_generico ? 'disabled' : '' ?>>
                    </div>
                </div>
                <div class="form-check form-switch mt-3 mb-0">
                    <input class="form-check-input" type="checkbox" role="switch" name="cliente_generico"
                           id="cliente_generico" value="1" <?= $cliente_generico ? 'checked' : '' ?>>
                    <label class="form-check-label fw-semibold" for="cliente_generico" style="color:var(--texto-principal);">
                        Factura genérica
                        <span style="font-weight:400;color:var(--texto-secundario)">· el cliente no da sus datos</span>
                    </label>
                </div>
            </div>

            <div class="fd-cobro-card">
                <div class="fd-cobro-card__titulo">
                    <span class="fd-cobro-paso">2</span> ¿Cómo paga el cliente?
                </div>
                <div class="fd-metodos">
                    <?php foreach ($pago_cfg['metodos'] as $mp_codigo => $mp): ?>
                    <button type="button" class="fd-metodo" data-metodo="<?= e($mp_codigo) ?>">
                        <i class="<?= e($mp['icono']) ?>"></i>
                        <span><?= e($mp['etiqueta']) ?></span>
                        <span class="fd-metodo__moneda"><?= $mp['moneda'] === 'USD' ? 'Dólares' : 'Bolívares' ?></span>
                    </button>
                    <?php endforeach; ?>
                </div>
                <div class="form-text mt-2">
                    Toca una forma de pago para agregarla. Puedes combinar varias (cada una una sola vez).
                    Pago Móvil, Transferencia, Punto y Zelle piden su número de referencia.
                </div>
            </div>

            <div class="fd-cobro-card">
                <div class="fd-cobro-card__titulo">
                    <span class="fd-cobro-paso">3</span> Pagos recibidos
                </div>
                <div id="pagos_lista"></div>
                <div class="fd-pagos-vacio" id="pagos_vacio">
                    <i class="fas fa-hand-pointer d-block mb-2" style="font-size:1.5rem;opacity:.5"></i>
                    Aún no hay pagos. Elige arriba una forma de pago.
                </div>
                <div class="form-text mt-2">
                    El monto se puede cambiar: lo que falte se completa con otra forma de pago.
                    En efectivo escribe lo que entrega el cliente y el sistema calcula el vuelto.
                </div>
            </div>
        </div>

        <!-- ══════════ Visor de caja ══════════ -->
        <div class="col-lg-5">
            <div class="fd-cobro-lateral">
                <div class="fd-caja">
                    <div class="fd-caja__etq">Total a cobrar</div>
                    <div class="fd-caja__total">$<?= number_format($total_usd, 2) ?></div>
                    <div class="fd-caja__bs">
                        Bs. <?= number_format($total_bs, 2, ',', '.') ?>
                        <span style="opacity:.7;font-weight:400">· tasa <?= number_format($tasa_cambio, 2, ',', '.') ?></span>
                    </div>

                    <div class="fd-caja__fila">
                        <span class="fd-caja__etq">Recibido</span>
                        <span class="fw-bold" id="caja_recibido">Bs. 0,00</span>
                    </div>
                    <div class="fd-caja__saldo" id="caja_saldo" aria-live="polite">
                        <span class="fd-caja__etq" id="caja_saldo_etq" style="opacity:1">Restante</span>
                        <span>
                            <span class="fd-caja__saldo-monto" id="caja_saldo_monto"></span>
                            <small id="caja_saldo_equiv"></small>
                        </span>
                    </div>

                    <details>
                        <summary><?= (int) $unidades ?> <?= $unidades === 1 ? 'artículo' : 'artículos' ?> · ver detalle</summary>
                        <div class="mt-2">
                            <?php foreach ($carrito as $item): ?>
                            <div class="fd-caja__item">
                                <span><?= (int) $item['cantidad'] ?> × <?= e($item['nombre']) ?>
                                    <?php $d = $desglose_stock[(int) $item['id']] ?? null; ?>
                                    <?php if ($d): ?>
                                    <small style="opacity:.75">(estante <?= (int) $d['estante'] ?> · almacén <?= (int) $d['almacen'] ?>)</small>
                                    <?php endif; ?>
                                </span>
                                <span>$<?= number_format($item['precio'] * $item['cantidad'], 2) ?></span>
                            </div>
                            <?php endforeach; ?>
                            <div class="fd-caja__item" style="margin-top:.35rem;opacity:.65;font-size:.75rem">
                                <span><i class="fas fa-clock me-1"></i> Estas unidades quedan apartadas <?= (int) RESERVA_MINUTOS ?> min mientras cobras</span>
                                <span></span>
                            </div>
                        </div>
                    </details>
                </div>

                <!-- Vuelto del efectivo: lo autoriza un administrador -->
                <div class="fd-vuelto" id="caja_vuelto" style="display:none">
                    <div class="fw-bold" style="color:#92400E">
                        <i class="fas fa-hand-holding-dollar me-1"></i> Vuelto para el cliente
                    </div>
                    <div class="alert alert-warning py-2 px-3 mt-2 mb-0" id="vuelto_aviso" style="display:none;font-size:.85rem"></div>

                    <div id="vuelto_campos">
                        <label class="form-label fw-semibold mt-2 mb-1" for="vuelto_metodo" style="color:var(--texto-principal);">
                            Entregar el vuelto en
                        </label>
                        <select class="form-select" name="vuelto_metodo" id="vuelto_metodo">
                            <?php foreach (metodos_vuelto() as $mv_codigo => $mv_etiqueta): ?>
                                <option value="<?= e($mv_codigo) ?>"><?= e($mv_etiqueta) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input class="form-control mt-2" type="text" name="vuelto_referencia" id="vuelto_referencia"
                               maxlength="60" placeholder="Referencia del pago móvil (opcional)"
                               value="<?= e($borrador['vuelto_referencia'] ?? '') ?>" style="display:none">

                        <div class="mt-3 mb-1 fw-semibold" style="color:var(--texto-principal);">
                            <i class="fas fa-lock me-1"></i> Autorización del administrador
                        </div>
                        <div class="row g-2">
                            <div class="col-6">
                                <input class="form-control" type="text" name="admin_usuario" id="admin_usuario"
                                       maxlength="20" placeholder="Usuario admin" autocomplete="off"
                                       value="<?= e($admin_defecto) ?>">
                            </div>
                            <div class="col-6">
                                <input class="form-control" type="password" name="admin_clave" id="admin_clave"
                                       placeholder="Clave" autocomplete="new-password">
                            </div>
                        </div>
                        <div class="form-text">El vuelto solo se entrega con la clave de un administrador.</div>
                    </div>
                </div>

                <!-- Qué falta para poder registrar la venta (lo llena el script) -->
                <div class="fd-cobro-estado" id="cobro_estado" aria-live="polite"></div>

                <button type="submit" id="btn_procesar" class="btn fd-btn-primary w-100 py-3 fs-5 shadow-sm mt-3" style="border-radius:var(--borde-radio);">
                    <i class="fas fa-check-circle me-2"></i> Procesar Venta
                </button>
                <div class="form-text text-center">
                    La venta queda registrada, con su ticket, al pulsar este botón.
                </div>
            </div>
        </div>
    </div>
</form>

<!-- Plantilla de un pago recibido (la clona el script de abajo) -->
<template id="tpl_pago">
    <div class="fd-pago" data-pago>
        <input type="hidden" name="pago_metodo[]" data-pago-metodo>
        <div class="d-flex align-items-center gap-2 mb-2">
            <span class="fd-pago__icono"><i data-pago-icono></i></span>
            <span class="fw-bold flex-grow-1" data-pago-nombre style="color:var(--texto-principal)"></span>
            <button type="button" class="btn btn-sm btn-outline-danger" data-pago-quitar title="Quitar este pago">
                <i class="fas fa-times"></i>
            </button>
        </div>
        <div class="row g-2">
            <div class="col-sm-6">
                <div class="input-group">
                    <span class="input-group-text fw-bold" data-pago-simbolo>$</span>
                    <input class="form-control fd-pago__monto" type="number" name="pago_monto[]" data-pago-monto
                           step="0.01" min="0.01" inputmode="decimal" placeholder="Monto" aria-label="Monto">
                </div>
                <div class="fd-pago__equiv" data-pago-equiv></div>
            </div>
            <div class="col-sm-6">
                <input class="form-control" type="text" name="pago_referencia[]" data-pago-ref
                       maxlength="30" placeholder="N.º de referencia *" autocomplete="off"
                       data-validar="referencia">
                <div class="d-flex flex-wrap gap-1" data-pago-billetes></div>
            </div>
        </div>
    </div>
</template>

<script>
// Cada forma de pago se cobra en su moneda y todo se compara en bolívares.
// La venta solo se registra al pulsar "Procesar venta": mientras falte algo,
// el recuadro sobre el botón dice exactamente qué.
(function () {
    const CFG   = <?= json_encode($pago_cfg, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    const form  = document.getElementById('formVenta');
    const lista = document.getElementById('pagos_lista');
    const tpl   = document.getElementById('tpl_pago');
    if (!form || !lista || !tpl) return;

    const MAX_PAGOS    = 8;
    const BILLETES_USD = [5, 10, 20, 50, 100];
    const botones      = Array.from(document.querySelectorAll('[data-metodo]'));
    const elVacio      = document.getElementById('pagos_vacio');
    const elRecibido   = document.getElementById('caja_recibido');
    const elSaldo      = document.getElementById('caja_saldo');
    const elSaldoEtq   = document.getElementById('caja_saldo_etq');
    const elSaldoMonto = document.getElementById('caja_saldo_monto');
    const elSaldoEquiv = document.getElementById('caja_saldo_equiv');
    const cajaVuelto   = document.getElementById('caja_vuelto');
    const vueltoAviso  = document.getElementById('vuelto_aviso');
    const vueltoCampos = document.getElementById('vuelto_campos');
    const vueltoMetodo = document.getElementById('vuelto_metodo');
    const vueltoRef    = document.getElementById('vuelto_referencia');
    const adminUsuario = document.getElementById('admin_usuario');
    const adminClave   = document.getElementById('admin_clave');
    const generico     = document.getElementById('cliente_generico');
    const clienteDoc   = document.getElementById('cliente_documento');
    const clienteNom   = document.getElementById('cliente_nombre');
    const elEstado     = document.getElementById('cobro_estado');
    const btnProcesar  = document.getElementById('btn_procesar');
    const btnProcesarHtml = btnProcesar.innerHTML;
    // Forma general de cédula o RIF (v13: también C y cédulas de 5 a 8 números
    // con su dígito: V-5123456-8). Lo fino (dígito, J sin dígito) lo dice el AJAX.
    const DOCUMENTO    = /^[VEJGPC]?-?\d{5,9}(-\d)?$/i;
    let vueltoManual   = false;
    let intentado      = false;   // ya se pulsó "Procesar venta" faltando algo

    const r2  = n => Math.round((n + Number.EPSILON) * 100) / 100;
    const fmt = (n, loc) => n.toLocaleString(loc, { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const usd = n => '$' + fmt(n, 'en-US');
    const bs  = n => 'Bs. ' + fmt(n, 'de-DE');

    // v17: directorio de clientes — la cédula registrada trae su nombre.
    // Al salir del campo de documento se consulta y, si el nombre está
    // vacío, se rellena solo (con un breve destello verde).
    const clienteCache = {};
    function buscarClienteRegistrado() {
        const doc = clienteDoc.value.trim();
        if (doc === '' || generico.checked) return;
        const aplicar = function (r) {
            if (!r || !r.encontrado) return;
            clienteDoc.title = 'Cliente registrado: ' + r.compras + ' compra' + (r.compras === 1 ? '' : 's')
                + (r.ultima_compra ? ' · última: ' + String(r.ultima_compra).substring(0, 10) : '');
            if (clienteNom.value.trim() === '') {
                clienteNom.value = r.nombre;
                clienteNom.style.transition = 'box-shadow .3s';
                clienteNom.style.boxShadow = '0 0 0 4px rgba(22,163,74,.25)';
                setTimeout(function () { clienteNom.style.boxShadow = ''; }, 1200);
            }
        };
        if (Object.prototype.hasOwnProperty.call(clienteCache, doc)) {
            aplicar(clienteCache[doc]);
            return;
        }
        fetch('php/cliente_buscar.php?documento=' + encodeURIComponent(doc))
            .then(function (resp) { return resp.json(); })
            .then(function (r) { clienteCache[doc] = r; aplicar(r); })
            .catch(function () { /* sin directorio no pasa nada */ });
    }
    clienteDoc.addEventListener('blur', buscarClienteRegistrado);
    clienteDoc.addEventListener('change', buscarClienteRegistrado);

    const filas    = () => Array.from(lista.querySelectorAll('[data-pago]'));
    const campo    = (fila, nombre) => fila.querySelector('[data-pago-' + nombre + ']');
    const metodoDe = fila => CFG.metodos[campo(fila, 'metodo').value];
    const montoDe  = fila => { const n = parseFloat(campo(fila, 'monto').value); return n > 0 ? n : 0; };
    const enBs     = fila => metodoDe(fila).moneda === 'USD' ? montoDe(fila) * CFG.tasa : montoDe(fila);

    // Lo recibido, la parte en efectivo y la diferencia contra el total
    // (negativa = falta por pagar, positiva = vuelto)
    function estado() {
        let pagado = 0, efectivo = 0;
        filas().forEach(fila => {
            pagado += enBs(fila);
            if (metodoDe(fila).efectivo) efectivo += enBs(fila);
        });
        let dif = r2(pagado - CFG.total_bs);
        if (Math.abs(dif) <= CFG.tolerancia_bs) dif = 0;
        return { pagado: pagado, efectivo: r2(efectivo), dif: dif };
    }

    // Lo que falta por pagar sin contar esta fila, en la moneda de su método
    function restantePara(fila) {
        let otros = 0;
        filas().forEach(f => { if (f !== fila) otros += enBs(f); });
        const restante = CFG.total_bs - otros;
        if (restante <= CFG.tolerancia_bs) return 0;
        return metodoDe(fila).moneda === 'USD' ? r2(restante / CFG.tasa) : r2(restante);
    }

    // Todo lo que impide registrar la venta: [{ texto, campo }]
    function pendientes(e) {
        const faltan = [];
        if (!generico.checked) {
            if (clienteDoc.value.trim() === '') {
                faltan.push({ texto: 'La cédula o RIF del cliente (o marca «Factura genérica»)', campo: clienteDoc });
            } else if (!DOCUMENTO.test(clienteDoc.value.replace(/[.\s]/g, ''))) {
                faltan.push({ texto: 'Una cédula o RIF válido, por ejemplo V-12345678 o J-12345678-9', campo: clienteDoc });
            } else if (clienteDoc.dataset.validarEstado === 'invalido') {
                // Validación en vivo (AJAX): por ejemplo, dígito verificador del RIF
                faltan.push({ texto: avisoDe(clienteDoc) || 'Revisar la cédula o RIF del cliente', campo: clienteDoc });
            }
            if (clienteNom.value.trim().length < 3) {
                faltan.push({ texto: 'El nombre del cliente', campo: clienteNom });
            }
        }
        const todas = filas();
        if (!todas.length) {
            faltan.push({ texto: 'Elegir al menos una forma de pago', campo: null });
            return faltan;
        }
        todas.forEach(fila => {
            const m     = metodoDe(fila);
            const monto = campo(fila, 'monto');
            if (montoDe(fila) <= 0) {
                faltan.push({ texto: 'El monto de ' + m.etiqueta, campo: monto });
            } else if (/\.\d{3,}$/.test(monto.value)) {
                faltan.push({ texto: 'El monto de ' + m.etiqueta + ' con 2 decimales como máximo', campo: monto });
            }
            if (m.referencia) {
                const ref = campo(fila, 'ref');
                const val = ref.value.trim();
                if (val === '') {
                    faltan.push({ texto: 'La referencia de ' + m.etiqueta, campo: ref });
                } else if (m.ref_regex && !new RegExp(m.ref_regex).test(val)) {
                    faltan.push({ texto: 'Una referencia válida de ' + m.etiqueta + ': ' + m.ref_texto, campo: ref });
                } else if (ref.dataset.validarEstado === 'invalido') {
                    // Validación en vivo (AJAX): la referencia ya se usó en otra venta
                    faltan.push({ texto: avisoDe(ref) || 'Revisar la referencia de ' + m.etiqueta, campo: ref });
                }
            }
        });
        if (e.dif < 0) {
            faltan.push({ texto: 'Completar el pago: restan ' + usd(-e.dif / CFG.tasa) + ' (' + bs(-e.dif) + ')', campo: null });
        } else if (e.dif > 0 && e.efectivo <= 0) {
            faltan.push({ texto: 'Ajustar los montos: el pago supera el total y solo el efectivo genera vuelto', campo: null });
        } else if (e.dif > e.efectivo) {
            faltan.push({ texto: 'Ajustar los montos: el vuelto no puede ser mayor que el efectivo recibido', campo: null });
        } else if (e.dif > 0 && (adminUsuario.value.trim() === '' || adminClave.value === '')) {
            faltan.push({
                texto: 'El usuario y la clave del administrador que autoriza el vuelto',
                campo: adminUsuario.value.trim() === '' ? adminUsuario : adminClave,
            });
        }
        const reglaVuelto = CFG.vuelto_ref[vueltoMetodo.value];
        if (e.dif > 0 && reglaVuelto && vueltoRef.value.trim() !== ''
            && !new RegExp(reglaVuelto.regex).test(vueltoRef.value.trim())) {
            faltan.push({ texto: 'Una referencia válida para el vuelto: ' + reglaVuelto.texto, campo: vueltoRef });
        }
        return faltan;
    }

    // Mensaje que dejó la validación en vivo debajo de un campo
    function avisoDe(input) {
        return input._fdMensaje ? input._fdMensaje.textContent.trim() : '';
    }

    // Recuadro sobre el botón: qué falta, o que ya se puede registrar
    function pintarEstado(e) {
        const faltan = pendientes(e);
        const clase  = !faltan.length ? 'listo' : (intentado ? 'error' : 'falta');
        elEstado.className = 'fd-cobro-estado fd-cobro-estado--' + clase;
        elEstado.textContent = '';

        const titulo = document.createElement('div');
        titulo.className = 'fw-bold';
        titulo.textContent = faltan.length
            ? (intentado ? 'La venta NO se ha registrado. Falta:' : 'Para registrar la venta falta:')
            : 'Todo listo. Pulsa «Procesar venta» para registrarla.';
        elEstado.appendChild(titulo);
        if (faltan.length) {
            const ul = document.createElement('ul');
            faltan.forEach(f => {
                const li = document.createElement('li');
                li.textContent = f.texto;
                ul.appendChild(li);
            });
            elEstado.appendChild(ul);
        }
        btnProcesar.classList.toggle('fd-btn-espera', faltan.length > 0);

        // Tras un intento fallido se señalan los campos que hay que corregir
        form.querySelectorAll('.is-invalid').forEach(c => c.classList.remove('is-invalid'));
        if (intentado) {
            faltan.forEach(f => { if (f.campo) f.campo.classList.add('is-invalid'); });
        }
        return faltan;
    }

    function ponerMonto(fila, monto) {
        campo(fila, 'monto').value = monto > 0 ? monto.toFixed(2) : '';
        recalcular();
    }

    function pintarFila(fila) {
        const m = metodoDe(fila);
        const v = montoDe(fila);
        let equiv = '';
        if (v > 0) {
            equiv = '≈ ' + (m.moneda === 'USD' ? bs(v * CFG.tasa) : usd(v / CFG.tasa));
        } else if (m.efectivo) {
            equiv = 'Escribe lo que entrega el cliente';
        }
        campo(fila, 'equiv').textContent = equiv;
    }

    function recalcular() {
        const todas = filas();
        todas.forEach(pintarFila);
        elVacio.style.display = todas.length ? 'none' : '';
        const usados = todas.map(fila => campo(fila, 'metodo').value);
        botones.forEach(boton => {
            boton.classList.toggle('en-uso', usados.includes(boton.dataset.metodo));
            boton.disabled = todas.length >= MAX_PAGOS;
        });

        const e = estado();
        elRecibido.textContent = bs(e.pagado) + ' · ' + usd(e.pagado / CFG.tasa);

        // Vuelto: solo si hay efectivo que lo cubra
        const hayVuelto = e.dif > 0;
        const valido    = hayVuelto && e.efectivo > 0 && e.dif <= e.efectivo;
        cajaVuelto.style.display   = hayVuelto ? '' : 'none';
        vueltoCampos.style.display = valido ? '' : 'none';
        vueltoAviso.style.display  = hayVuelto && !valido ? '' : 'none';
        if (hayVuelto && !valido) {
            vueltoAviso.textContent = e.efectivo <= 0
                ? 'El pago supera el total y no hay efectivo. Solo el efectivo genera vuelto: ajusta los montos.'
                : 'El vuelto no puede ser mayor que el efectivo recibido. Revisa los montos.';
        }
        if (valido && !vueltoManual) {
            // Por defecto se devuelve en la misma moneda del efectivo recibido
            const efectivo = todas.find(fila => metodoDe(fila).efectivo);
            if (efectivo) vueltoMetodo.value = campo(efectivo, 'metodo').value;
        }
        vueltoRef.style.display = CFG.vuelto_ref[vueltoMetodo.value] ? '' : 'none';

        // Visor: lo que resta, monto cubierto o vuelto. Es solo el estado de
        // la cuenta; la venta no está hecha hasta pulsar "Procesar venta".
        elSaldo.className = 'fd-caja__saldo';
        if (e.dif < 0) {
            if (e.pagado > 0) elSaldo.classList.add('fd-caja__saldo--falta');
            elSaldoEtq.textContent   = 'Restante';
            elSaldoMonto.textContent = usd(-e.dif / CFG.tasa);
            elSaldoEquiv.textContent = bs(-e.dif);
        } else if (e.dif === 0) {
            elSaldo.classList.add('fd-caja__saldo--ok');
            elSaldoEtq.textContent   = 'Restante';
            elSaldoMonto.textContent = usd(0);
            elSaldoEquiv.textContent = 'Monto cubierto · sin vuelto';
        } else {
            const enDolares = CFG.vuelto[vueltoMetodo.value] === 'USD';
            elSaldo.classList.add('fd-caja__saldo--vuelto');
            elSaldoEtq.textContent   = valido ? 'Vuelto' : 'Excedente';
            elSaldoMonto.textContent = enDolares ? usd(e.dif / CFG.tasa) : bs(e.dif);
            elSaldoEquiv.textContent = '≈ ' + (enDolares ? bs(e.dif) : usd(e.dif / CFG.tasa));
        }

        pintarEstado(e);
    }

    function nuevaFila(codigo, datos) {
        const m = CFG.metodos[codigo];
        if (!m || filas().length >= MAX_PAGOS) return null;
        const fila = tpl.content.firstElementChild.cloneNode(true);
        campo(fila, 'metodo').value        = codigo;
        campo(fila, 'icono').className     = m.icono;
        campo(fila, 'nombre').textContent  = m.etiqueta;
        campo(fila, 'simbolo').textContent = m.moneda === 'USD' ? '$' : 'Bs.';
        campo(fila, 'monto').placeholder   = m.efectivo ? 'Monto recibido' : 'Monto';
        const ref = campo(fila, 'ref');
        ref.style.display = m.referencia ? '' : 'none';
        if (m.referencia) {
            // La validación en vivo envía el método junto con la referencia
            ref.dataset.validarParamMetodo = codigo;
            ref.placeholder = 'N.º de referencia *';
            ref.title       = 'Referencia: ' + m.ref_texto;
            ref.inputMode   = codigo === 'ZELLE' ? 'text' : 'numeric';
        } else {
            ref.removeAttribute('data-validar');
        }

        // Efectivo: atajos para el monto exacto y los billetes más comunes
        const billetes = campo(fila, 'billetes');
        if (m.efectivo) {
            const chip = (texto, valor) => {
                const b = document.createElement('button');
                b.type = 'button';
                b.className = 'fd-billete';
                b.textContent = texto;
                b.dataset.billete = valor;
                billetes.appendChild(b);
            };
            chip('Exacto', 'exacto');
            if (m.moneda === 'USD') BILLETES_USD.forEach(n => chip('$' + n, n));
        } else {
            billetes.style.display = 'none';
        }

        lista.appendChild(fila);
        if (datos) {
            campo(fila, 'monto').value = datos.monto > 0 ? Number(datos.monto).toFixed(2) : '';
            campo(fila, 'ref').value   = datos.referencia || '';
        } else {
            const restante = restantePara(fila);
            campo(fila, 'monto').value = restante > 0 ? restante.toFixed(2) : '';
        }
        return fila;
    }

    botones.forEach(boton => boton.addEventListener('click', function () {
        // Cada forma de pago va una sola vez: si ya está, se lleva al monto
        const existente = filas().find(f => campo(f, 'metodo').value === boton.dataset.metodo);
        if (existente) {
            campo(existente, 'monto').focus();
            campo(existente, 'monto').select();
            existente.animate([{ boxShadow: '0 0 0 3px rgba(245,196,0,.9)' }, { boxShadow: 'none' }], { duration: 900 });
            return;
        }
        const fila = nuevaFila(boton.dataset.metodo);
        if (!fila) return;
        recalcular();
        campo(fila, 'monto').focus();
        campo(fila, 'monto').select();
    }));
    lista.addEventListener('input', function (ev) {
        if (ev.target.matches('[data-pago-monto], [data-pago-ref]')) recalcular();
    });
    // La validación en vivo (js/validacion_ajax.js) terminó: actualizar lo que falta
    form.addEventListener('fd:validado', recalcular);
    vueltoRef.addEventListener('input', recalcular);
    lista.addEventListener('click', function (ev) {
        const fila = ev.target.closest('[data-pago]');
        if (!fila) return;
        if (ev.target.closest('[data-pago-quitar]')) {
            fila.remove();
            recalcular();
            return;
        }
        const billete = ev.target.closest('[data-billete]');
        if (billete) {
            ponerMonto(fila, billete.dataset.billete === 'exacto' ? restantePara(fila) : Number(billete.dataset.billete));
        }
    });
    // Factura genérica: los datos del cliente dejan de ser obligatorios
    generico.addEventListener('change', function () {
        [clienteDoc, clienteNom].forEach(c => { c.disabled = generico.checked; });
        recalcular();
        if (!generico.checked) clienteDoc.focus();
    });
    [clienteDoc, clienteNom, adminUsuario, adminClave].forEach(c => c.addEventListener('input', recalcular));
    vueltoMetodo.addEventListener('change', function () {
        vueltoManual = true;
        recalcular();
    });

    form.addEventListener('submit', function (ev) {
        const faltan = pendientes(estado());
        if (faltan.length) {
            ev.preventDefault();
            intentado = true;
            pintarEstado(estado());
            elEstado.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
            // En pantallas anchas el recuadro queda fijo a la vista: se lleva
            // el cursor al primer campo por corregir
            const primero = faltan.find(f => f.campo);
            if (primero && window.matchMedia('(min-width: 992px)').matches) primero.campo.focus();
            return;
        }
        // Evita registrar la misma venta dos veces por un doble clic
        btnProcesar.disabled  = true;
        btnProcesar.innerHTML = '<i class="fas fa-spinner fa-spin me-2"></i> Registrando la venta…';
    });
    // Si se vuelve con "atrás" tras un envío, el botón debe quedar usable
    window.addEventListener('pageshow', function () {
        btnProcesar.disabled  = false;
        btnProcesar.innerHTML = btnProcesarHtml;
    });

    // Estado inicial: lo que el cajero ya había escrito, si venía de un error
    CFG.inicial.forEach(p => nuevaFila(p.metodo, p));
    if (CFG.vuelto[CFG.vuelto_metodo]) {
        vueltoMetodo.value = CFG.vuelto_metodo;
        vueltoManual = true;
    }
    recalcular();
})();
</script>
