<?php
// ============================================================
//  Departamentos & Productores  (módulo organizativo)
//  Integrado dentro del proyecto Farmacia.
//
//  - Catálogo de departamentos, productores/laboratorios y
//    asignaciones producto<->departamento.
//  - El inventario de PRODUCTOS vive en el sistema principal
//    (index.php?vista=productos). Si alguien pide ?tab=productos
//    se redirige allí para no duplicar el flujo de farmacia.
//  - Reutiliza la sesión, login y helpers del padre cuando existen.
//  - NO altera el flujo del sistema principal.
// ============================================================
$base   = __DIR__;
$parent = $base;

if ($parent && is_file($parent . '/config/helpers.php')) {
    require_once $parent . '/config/helpers.php';   // arranca sesion segura
    require_once $parent . '/config/auth.php';
    if (function_exists('requiereLogin')) {
        requiereLogin();
    }
    // Solo administradores y operadores (agregadores) pueden acceder al módulo
    if (!puede_gestionar_usuarios() && !puede_agregar()) {
        header('Location: index.php?vista=inicio&acceso=denegado');
        exit;
    }
} else {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}

// ── Cargar clases ─────
require_once $base . '/config/Database.php';
require_once $base . '/config/Security.php';
require_once $base . '/models/Model.php';
require_once $base . '/models/Departamento.php';
require_once $base . '/models/Productor.php';
require_once $base . '/models/Producto.php';
require_once $base . '/models/Asignacion.php';

// ── Instanciar modelos ────
$depModel        = new Departamento();
$prodModel       = new Productor();
$productoModel   = new Producto();   // se mantiene solo para Asignaciones
$asignacionModel = new Asignacion();

// ── Tab activo ────
//   Productos ya NO vive en este módulo: si alguien pide ?tab=productos
//   se le redirige al módulo de productos del sistema principal para
//   que el flujo de farmacia siga siendo único.
$tabsValidos = ['departamentos', 'productores'];
$tabPedido   = preg_replace('/[^a-z]/', '', $_GET['tab'] ?? 'departamentos');
// Productos y asignaciones viven ahora en el inventario principal
if ($tabPedido === 'asignaciones') {
    // v5: las asignaciones (lotes) tienen su propia vista en el sistema principal
    header('Location: index.php?vista=asignaciones');
    exit;
}
if ($tabPedido === 'productos') {
    header('Location: index.php?vista=productos');
    exit;
}
$tab = in_array($tabPedido, $tabsValidos, true) ? $tabPedido : 'departamentos';

// ── Datos para las vistas ────
$departamentos = $depModel->getAll();
$productores   = $prodModel->getAll();
// Métrica informativa: cuántos productos están asignados a departamentos
$totalAsignaciones = $asignacionModel->total();

// Usuarios del sistema (mismo origen que la sección Usuarios del padre).
// Se muestran en la columna "Usuarios" de Departamentos como en otras
// secciones; el dato vive en la BD compartida farma_descuento.
$usuariosSistema = [];
try {
    $pdo_mod = Database::getInstance();
    $usuariosSistema = $pdo_mod->query(
        "SELECT u.usuario_id, u.usuario_nombre, u.usuario_apellido,
                u.usuario_usuario, u.usuario_activo,
                r.rol_administrador, r.rol_agregador, r.rol_visitante
           FROM usuario u
           JOIN roles r ON r.rol_id = u.rol_id
          WHERE u.usuario_activo = 1
          ORDER BY r.rol_administrador DESC, r.rol_agregador DESC,
                   u.usuario_nombre"
    )->fetchAll();
} catch (Throwable $e) {
    // si la tabla no existe en una instancia minima, seguimos sin el listado
    $usuariosSistema = [];
}

// ── KPIs ───
$kpi = [
    'departamentos' => count($departamentos),
    'productores'   => count($productores),
];

// ── Token CSRF ────
$csrf = Security::token();

// ── Mapa de vistas ────
$vistaMap = [
    'departamentos' => $base . '/vistas/modulo/views/departamentos.php',
    'productores'   => $base . '/vistas/modulo/views/productores.php',
];

// ── Renderizar ──────────────────────────────────────────────
include $base . '/vistas/modulo/views/layout/header.php';
?>

        <!-- Breadcrumb -->
        <nav class="mod-breadcrumb" aria-label="breadcrumb">
            <a href="index.php">Panel Principal</a>
            <span class="sep">›</span>
            <span>Departamentos &amp; Productores</span>
            <span class="sep">›</span>
            <strong style="color:var(--fd-azul)"><?= ucfirst($tab) ?></strong>
        </nav>

        <!-- HERO con estética de farmacia (verde + azul + cruz médica) -->
        <div class="fd-hero mb-4">
            <div class="fd-hero__bg"></div>
            <div class="fd-hero__content">
                <div class="d-flex align-items-center gap-4 flex-wrap">
                    <div class="fd-hero__avatar" style="background:linear-gradient(135deg,#10b981 0%,#1b5e20 100%);display:flex;align-items:center;justify-content:center;color:#fff">
                        <!-- Cruz médica -->
                        <svg xmlns="http://www.w3.org/2000/svg" width="38" height="38" fill="currentColor" viewBox="0 0 16 16">
                            <path d="M6 0a2 2 0 0 0-2 2v2H2a2 2 0 0 0-2 2v4a2 2 0 0 0 2 2h2v2a2 2 0 0 0 2 2h4a2 2 0 0 0 2-2v-2h2a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2h-2V2a2 2 0 0 0-2-2H6z"/>
                        </svg>
                    </div>
                    <div class="flex-grow-1">
                        <div class="fd-hero__saludo">Gestión interna · Farmacia</div>
                        <h1 class="fd-hero__titulo">Departamentos &amp; Productores</h1>
                        <div class="d-flex align-items-center gap-2 mt-2 flex-wrap">
                            <span class="badge fd-hero__badge-rol" style="background:rgba(16,185,129,.18);color:#10b981">Catálogo organizativo</span>
                            <a href="index.php?vista=productos"
                               class="badge text-decoration-none"
                               style="background:var(--fd-azul-light);color:var(--fd-azul);padding:.4rem .85rem;border-radius:9999px;font-weight:600">
                                <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" fill="currentColor" viewBox="0 0 16 16" style="vertical-align:-2px;margin-right:4px"><path d="M11 1a1 1 0 0 0-1 1v4a1 1 0 0 0 1 1h.5l-.5 5.5A1.5 1.5 0 0 1 9.5 14h-3A1.5 1.5 0 0 1 5 12.5L4.5 7H5a1 1 0 0 0 1-1V2a1 1 0 0 0-1-1H4a1 1 0 1 0 0 2h1v3H4a1 1 0 0 0-1 1l.5 5.5A2.5 2.5 0 0 0 6 16h4a2.5 2.5 0 0 0 2.5-2.5L13 8a1 1 0 0 0-1-1h-1V4h1a1 1 0 1 0 0-2h-1z"/></svg>
                                Ir al inventario de medicamentos
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- KPI CARDS (2 tarjetas principales: deptos, productores) -->
        <div class="row g-3 mb-4">
            <div class="col-12 col-md-6">
                <div class="fd-kpi fd-kpi--azul h-100">
                    <div class="fd-kpi__icon">
                        <svg xmlns="http://www.w3.org/2000/svg" width="26" height="26" fill="currentColor" viewBox="0 0 16 16"><path d="M8.354 1.146a.5.5 0 0 0-.708 0l-6 6A.5.5 0 0 0 1.5 7.5v7a.5.5 0 0 0 .5.5h4.5a.5.5 0 0 0 .5-.5v-4h2v4a.5.5 0 0 0 .5.5H14a.5.5 0 0 0 .5-.5v-7a.5.5 0 0 0-.146-.354z"/></svg>
                    </div>
                    <div class="fd-kpi__num"><?= $kpi['departamentos'] ?></div>
                    <div class="fd-kpi__label">Departamentos</div>
                    <div class="fd-kpi__sub" style="font-size:.78rem;color:var(--texto-secundario);margin-top:.35rem">
                        <?= $totalAsignaciones ?> asignación<?= $totalAsignaciones === 1 ? '' : 'es' ?> de productos
                    </div>
                </div>
            </div>
            <div class="col-12 col-md-6">
                <div class="fd-kpi fd-kpi--verde h-100">
                    <div class="fd-kpi__icon">
                        <svg xmlns="http://www.w3.org/2000/svg" width="26" height="26" fill="currentColor" viewBox="0 0 16 16"><path d="M3 14s-1 0-1-1 1-4 6-4 6 3 6 4-1 1-1 1zm5-6a3 3 0 1 0 0-6 3 3 0 0 0 0 6"/></svg>
                    </div>
                    <div class="fd-kpi__num"><?= $kpi['productores'] ?></div>
                    <div class="fd-kpi__label">Productores / Laboratorios</div>
                    <div class="fd-kpi__sub" style="font-size:.78rem;color:var(--texto-secundario);margin-top:.35rem">
                        Origen del medicamento en el formulario de productos
                    </div>
                </div>
            </div>
        </div>

        <!-- TABS -->
        <div class="mod-tabs" role="tablist">
            <?php
            $tabDefs = [
                'departamentos' => ['icon' => 'M8.354 1.146a.5.5 0 0 0-.708 0l-6 6A.5.5 0 0 0 1.5 7.5v7a.5.5 0 0 0 .5.5h4.5a.5.5 0 0 0 .5-.5v-4h2v4a.5.5 0 0 0 .5.5H14a.5.5 0 0 0 .5-.5v-7a.5.5 0 0 0-.146-.354z', 'label' => 'Departamentos'],
                'productores'   => ['icon' => 'M3 14s-1 0-1-1 1-4 6-4 6 3 6 4-1 1-1 1zm5-6a3 3 0 1 0 0-6 3 3 0 0 0 0 6',           'label' => 'Productores'],
            ];
            foreach ($tabDefs as $key => $def):
                $active = $tab === $key ? 'active' : '';
            ?>
            <a href="?tab=<?= $key ?>" class="mod-tab <?= $active ?>" role="tab" aria-selected="<?= $active ? 'true' : 'false' ?>">
                <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="currentColor" viewBox="0 0 16 16"><path d="<?= $def['icon'] ?>"/></svg>
                <?= $def['label'] ?>
                <span class="badge"><?= $kpi[$key] ?></span>
            </a>
            <?php endforeach; ?>
            <!-- Acceso directo al inventario principal (donde sí viven los productos) -->
            <a href="index.php?vista=productos" class="mod-tab" role="tab"
               title="El catálogo de medicamentos vive en el sistema principal">
                <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" fill="currentColor" viewBox="0 0 16 16"><path d="M11 1a1 1 0 0 0-1 1v4a1 1 0 0 0 1 1h.5l-.5 5.5A1.5 1.5 0 0 1 9.5 14h-3A1.5 1.5 0 0 1 5 12.5L4.5 7H5a1 1 0 0 0 1-1V2a1 1 0 0 0-1-1H4a1 1 0 1 0 0 2h1v3H4a1 1 0 0 0-1 1l.5 5.5A2.5 2.5 0 0 0 6 16h4a2.5 2.5 0 0 0 2.5-2.5L13 8a1 1 0 0 0-1-1h-1V4h1a1 1 0 1 0 0-2h-1z"/></svg>
                Productos (inventario principal)
                <span class="badge" style="background:rgba(30,58,138,.15);color:var(--fd-azul)">↗</span>
            </a>
        </div>

        <!-- VISTA DINÁMICA -->
        <?php include $vistaMap[$tab]; ?>

<?php include $base . '/vistas/modulo/views/layout/footer.php'; ?>
