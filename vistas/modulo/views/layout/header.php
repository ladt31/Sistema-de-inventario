<?php
/**
 * vistas/modulo/views/layout/header.php
 * HEADER unificado con el design system de Farmacia.
 * Replica exactamente el navbar, avatar, carrito y dropdown de perfil
 * que se usan en index.php, para integrar visualmente el módulo.
 */
// Asegurar que existe el helper e() desde el padre
if (!function_exists('e')) {
    function e(?string $v): string { return htmlspecialchars($v ?? '', ENT_QUOTES|ENT_SUBSTITUTE, 'UTF-8'); }
}

$nombre_usuario_mod = $_SESSION['usuario']['nombre'] ?? $_SESSION['usuario_nombre'] ?? 'Usuario';
$rol_usuario_mod    = $_SESSION['usuario']['admin'] ? 'admin' : ($_SESSION['usuario']['agregador'] ? 'agregador' : ($_SESSION['usuario']['visitante'] ? 'visitante' : ($_SESSION['usuario_rol'] ?? 'Invitado')));
$email_usuario_mod  = $_SESSION['usuario']['email'] ?? $_SESSION['usuario_email'] ?? '—';

$vista_mod = preg_replace('/[^a-z]/', '', $_GET['tab'] ?? 'departamentos');

// Carrito (mismo widget que en index.php)
$cart_count_mod = 0;
$cart_total_mod = 0.00;
if (isset($_SESSION['carrito']) && is_array($_SESSION['carrito'])) {
    foreach ($_SESSION['carrito'] as $item) {
        $cart_count_mod += $item['cantidad'];
        $cart_total_mod += $item['precio'] * $item['cantidad'];
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Departamentos & Productores · Farmacia">
    <title>Departamentos & Productores · Farmacia</title>

    <!-- Detección de modo oscuro — ANTES del CSS -->
    <script>
        (function() {
            var d = document.documentElement;
            var mq = window.matchMedia('(prefers-color-scheme: dark)');
            d.setAttribute('data-bs-theme', mq.matches ? 'dark' : 'light');
            mq.addEventListener('change', function(e) {
                d.setAttribute('data-bs-theme', e.matches ? 'dark' : 'light');
            });
        })();
    </script>

    <!-- Bootstrap 5 LOCAL -->
    <link rel="stylesheet" href="css/vendor/bootstrap.min.css">
    <!-- Estilos del sistema (design system completo) -->
    <!-- Font Awesome (iconos) -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer">
    <link rel="stylesheet" href="css/style.css?v=<?= time() ?>">

    <!-- Estilos específicos del módulo (SOLO lo que no está en style.css) -->
    <style>
        /* ── Tabs ─────────────────────────────────────────── */
        .mod-tabs {
            display: flex; gap: .5rem; flex-wrap: wrap;
            margin-bottom: 2rem; background: var(--fondo-tarjeta);
            border-radius: 1rem; padding: .75rem;
            box-shadow: 0 4px 20px rgba(30,58,138,.08);
            border: 1px solid rgba(30,58,138,.07);
        }
        .mod-tab {
            display: inline-flex; align-items: center; gap: .5rem;
            padding: .6rem 1.2rem; border-radius: .65rem;
            font-size: .85rem; font-weight: 600;
            color: var(--texto-secundario); text-decoration: none;
            border: 2px solid transparent; transition: all .2s;
            background: transparent; cursor: pointer;
        }
        .mod-tab:hover  { background: var(--fd-azul-light); color: var(--fd-azul); text-decoration: none; }
        .mod-tab.active { background: var(--fd-azul); color: #fff; box-shadow: 0 4px 16px rgba(30,58,138,.3); }
        .mod-tab .badge { background: rgba(255,255,255,.2); color: inherit; font-size: .7rem; padding: .2rem .45rem; border-radius: 9999px; }
        .mod-tab.active .badge { background: rgba(255,255,255,.25); }

        /* ── Modal ────────────────────────────────────────── */
        .mod-modal-overlay { display:none; position:fixed; inset:0; background:rgba(15,30,78,.55); backdrop-filter:blur(4px); z-index:9998; align-items:center; justify-content:center; }
        .mod-modal-overlay.open { display:flex; animation: fadeOv .2s ease; }
        @keyframes fadeOv { from{opacity:0} to{opacity:1} }
        .mod-modal { background:var(--fondo-tarjeta); border-radius:1.25rem; box-shadow:0 24px 64px rgba(15,30,78,.28); max-width:560px; width:calc(100% - 2rem); max-height:90vh; overflow-y:auto; animation:slideM .25s cubic-bezier(.34,1.56,.64,1); position:relative; }
        @keyframes slideM { from{opacity:0;transform:scale(.92) translateY(16px)} to{opacity:1;transform:scale(1) translateY(0)} }
        .mod-modal-header { background:linear-gradient(135deg,var(--fd-azul) 0%,#162D6B 100%); color:#fff; padding:1.5rem 1.75rem 1.25rem; border-radius:1.25rem 1.25rem 0 0; display:flex; align-items:center; gap:1rem; }
        .mod-modal-header h3 { font-family:var(--fuente-titulo); font-size:1.15rem; font-weight:800; color:var(--fd-amarillo); margin:0; }
        .mod-modal-close { margin-left:auto; background:rgba(255,255,255,.12); border:none; color:#fff; width:32px; height:32px; border-radius:50%; cursor:pointer; display:flex; align-items:center; justify-content:center; font-size:1.2rem; transition:background .15s; }
        .mod-modal-close:hover { background:rgba(220,38,38,.6); }
        .mod-modal-body { padding:1.75rem; }

        /* ── Campos del formulario ────────────────────────── */
        .mod-field { margin-bottom: 1.1rem; }
        .mod-field label { display:block; font-size:.82rem; font-weight:600; color:var(--fd-azul); margin-bottom:5px; }
        .mod-field input, .mod-field textarea, .mod-field select {
            width:100%; padding:.65rem .9rem; font-size:.9rem;
            font-family:var(--fuente-base); color:var(--texto-principal);
            background:var(--fondo-input); border:2px solid var(--borde-color);
            border-radius:.6rem; outline:none; transition:border-color .2s, box-shadow .2s;
        }
        .mod-field textarea { resize:vertical; min-height:80px; }
        .mod-field input:focus, .mod-field textarea:focus, .mod-field select:focus { border-color:var(--fd-azul); box-shadow:0 0 0 3px rgba(30,58,138,.12); background:var(--fondo-tarjeta); }
        .mod-field .req { color:#DC2626; margin-left:2px; }
        .mod-field-grid { display:grid; grid-template-columns:1fr 1fr; gap:.85rem; }

        /* ── Toast ────────────────────────────────────────── */
        #mod-toast { position:fixed; bottom:1.5rem; right:1.5rem; z-index:99999; min-width:280px; max-width:400px; padding:.9rem 1.25rem; border-radius:.85rem; font-size:.875rem; font-weight:600; display:flex; align-items:center; gap:.65rem; box-shadow:0 12px 36px rgba(0,0,0,.18); transform:translateY(80px); opacity:0; transition:transform .35s cubic-bezier(.34,1.56,.64,1), opacity .3s; }
        #mod-toast.show { transform:translateY(0); opacity:1; }
        #mod-toast.ok  { background:var(--fd-verde-light); color:var(--fd-verde); border-left:4px solid var(--fd-verde); }
        #mod-toast.err { background:#FEF2F2; color:#DC2626; border-left:4px solid #DC2626; }

        /* ── Checkboxes asignación ────────────────────────── */
        .dep-checkbox-list { display:grid; grid-template-columns:1fr 1fr; gap:.6rem; max-height:280px; overflow-y:auto; padding:.25rem; }
        .dep-checkbox-item { display:flex; align-items:center; gap:.6rem; padding:.6rem .85rem; border:2px solid var(--borde-color); border-radius:.6rem; cursor:pointer; transition:border-color .15s, background .15s; font-size:.82rem; font-weight:500; }
        .dep-checkbox-item:has(input:checked) { border-color:var(--fd-azul); background:var(--fd-azul-light); color:var(--fd-azul); }
        .dep-checkbox-item input[type="checkbox"] { width:16px; height:16px; accent-color:var(--fd-azul); flex-shrink:0; }

        /* ── Asignaciones vista ───────────────────────────── */
        .dep-prod-list { list-style:none; margin:0; padding:.5rem 0; }
        .dep-prod-list li { display:flex; align-items:center; gap:.6rem; padding:.45rem .85rem; font-size:.8rem; border-bottom:1px solid rgba(30,58,138,.05); }
        .dep-prod-list li:last-child { border-bottom:none; }
        .dep-prod-dot { width:7px; height:7px; border-radius:50%; background:var(--fd-verde); flex-shrink:0; }

        /* ── Breadcrumb ───────────────────────────────────── */
        .mod-breadcrumb { display:flex; align-items:center; gap:.5rem; font-size:.8rem; color:var(--texto-secundario); margin-bottom:1.25rem; }
        .mod-breadcrumb a { color:var(--fd-azul); font-weight:600; text-decoration:none; }
        .mod-breadcrumb a:hover { color:var(--fd-verde); }
        .mod-breadcrumb .sep { color:var(--texto-placeholder); }

        /* ── Empty state ──────────────────────────────────── */
        .mod-empty { text-align:center; padding:3rem 1rem; color:var(--texto-secundario); }
        .mod-empty svg { opacity:.2; margin-bottom:.85rem; }

        /* ── Cabecera compacta: que el gestor se vea completo ──
           El héroe y los KPI ocupaban casi toda la primera pantalla
           y de la tabla de gestión solo se veían 1-2 filas. Aquí se
           reducen a una franja fina; el encabezado de la tabla queda
           fijo al hacer scroll. */
        .fd-hero { border-width:1px; box-shadow:0 2px 0 var(--fd-azul), var(--sombra-sm); }
        .fd-hero__content { padding:.8rem 1.1rem; }
        .fd-hero__avatar { width:40px; height:40px; }
        .fd-hero__avatar svg { width:22px !important; height:22px !important; }
        .fd-hero__saludo { display:none; }
        .fd-hero__titulo { font-size:1.15rem; }
        .fd-kpi { padding:.7rem .9rem; }
        .fd-kpi__icon { display:none; }
        .fd-kpi__num { font-size:1.35rem; margin-bottom:.1rem; }
        .fd-kpi__sub { margin-top:.15rem !important; }
        .mod-tabs { margin-bottom:1rem !important; padding:.45rem; }
        /* Encabezado de tabla siempre visible al hacer scroll */
        .fd-table thead th { position:sticky; top:0; z-index:5; }

        @media (max-width:576px) {
            .mod-field-grid { grid-template-columns:1fr; }
            .dep-checkbox-list { grid-template-columns:1fr; }
        }
    </style>
</head>
<body>

<!-- ======================================================
     NAVBAR BOOTSTRAP 5 (idéntico al de index.php)
     ====================================================== -->
<nav class="navbar navbar-expand-lg fd-navbar">
    <div class="container-fluid px-4">

        <!-- MARCA -->
        <a class="navbar-brand d-flex align-items-center gap-2" href="index.php">
            <span class="fd-brand-name">Farmacia</span>
        </a>

        <!-- Botón hamburguesa (móvil) -->
        <button class="navbar-toggler border-0" type="button"
                data-bs-toggle="collapse" data-bs-target="#navMod"
                aria-controls="navMod" aria-expanded="false"
                aria-label="Menú">
            <span class="navbar-toggler-icon"></span>
        </button>

        <!-- ENLACES -->
        <div class="collapse navbar-collapse" id="navMod">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <li class="nav-item">
                    <a class="nav-link" href="index.php?vista=inicio">Inicio</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="index.php?vista=productos">Productos</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="index.php?vista=ventas_listado">
                        <?= (function_exists('puede_gestionar_usuarios') && (puede_gestionar_usuarios() || puede_agregar()))
                              ? 'Ventas' : 'Mis Compras' ?>
                    </a>
                </li>
                <?php if (function_exists('puede_gestionar_usuarios') && (puede_gestionar_usuarios() || puede_agregar())): ?>
                <li class="nav-item">
                    <a class="nav-link" href="index.php?vista=stock_bajo"
                       title="Stock bajo y agotados">
                        <i class="fas fa-exclamation-triangle me-1"></i> Alertas Stock
                    </a>
                </li>
                <?php endif; ?>
                <li class="nav-item">
                    <a class="nav-link active" href="index.php">Departamentos &amp; Productores</a>
                </li>
                <?php if (function_exists('puede_gestionar_usuarios') && (puede_gestionar_usuarios() || puede_agregar())): ?>
                <!-- Gestión dropdown (igual que en index.php) -->
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle"
                       href="#" id="navGestionMod" role="button"
                       data-bs-toggle="dropdown" aria-expanded="false">Gestión</a>
                    <ul class="dropdown-menu" aria-labelledby="navGestionMod">
                        <li>
                            <a class="dropdown-item"
                               href="index.php?vista=asignaciones">Asignaciones (lotes)</a>
                        </li>
                        <li>
                            <a class="dropdown-item"
                               href="index.php?vista=entradas">Historial de entradas</a>
                        </li>
                        <li>
                            <a class="dropdown-item"
                               href="index.php?vista=categorias">Categorías</a>
                        </li>
                        <li>
                            <a class="dropdown-item"
                               href="index.php?vista=reportes"><i class="fas fa-file-pdf me-1"></i> Reportes PDF</a>
                        </li>
                        <?php if (function_exists('puede_gestionar_usuarios') && puede_gestionar_usuarios()): ?>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item"
                               href="index.php?vista=tasacion">Tasación <span class="badge bg-secondary ms-1">Admin</span></a>
                        </li>
                        <li>
                            <a class="dropdown-item"
                               href="index.php?vista=configuracion"><i class="fas fa-cog me-1"></i> Configuración <span class="badge bg-secondary ms-1">Admin</span></a>
                        </li>
                        <li>
                            <a class="dropdown-item"
                               href="index.php?vista=auditoria"><i class="fas fa-clipboard-list me-1"></i> Auditoría <span class="badge bg-secondary ms-1">Admin</span></a>
                        </li>
                        <?php endif; ?>
                    </ul>
                </li>
                <?php endif; ?>
                <?php if (function_exists('puede_gestionar_usuarios') && puede_gestionar_usuarios()): ?>
                <li class="nav-item">
                    <a class="nav-link" href="index.php?vista=user_list&pagina=1">Usuarios</a>
                </li>
                <?php endif; ?>
            </ul>

            <!-- WIDGET CARRITO (mismo que en index.php) -->
            <ul class="navbar-nav ms-auto align-items-center me-3">
                <li class="nav-item">
                    <a href="index.php?vista=carrito" class="d-flex align-items-center text-decoration-none px-3 py-2 fd-cart-widget" style="background:var(--fd-azul-light);border-radius:99px;color:var(--fd-azul);transition:background .2s, transform .2s">
                        <div class="position-relative">
                            <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" fill="currentColor" viewBox="0 0 16 16">
                              <path d="M0 1.5A.5.5 0 0 1 .5 1H2a.5.5 0 0 1 .485.379L2.89 3H14.5a.5.5 0 0 1 .49.598l-1 5a.5.5 0 0 1-.465.401l-9.397.472L4.415 11H13a.5.5 0 0 1 0 1H4a.5.5 0 0 1-.491-.408L2.01 3.607 1.61 2H.5a.5.5 0 0 1-.5-.5zM3.102 4l.84 4.479 9.144-.459L13.89 4z"/>
                              <path d="M5 12a2 2 0 1 0 0 4 2 2 0 0 0 0-4zm7 0a2 2 0 1 0 0 4 2 2 0 0 0 0-4zm-7 1a1 1 0 1 1 0 2 1 1 0 0 1 0-2zm7 0a1 1 0 1 1 0 2 1 1 0 0 1 0-2z"/>
                            </svg>
                            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill" style="background:var(--fd-azul);font-size:0.65rem;transform:translate(-25%, -25%) !important">
                                <?= $cart_count_mod ?>
                            </span>
                        </div>
                        <div class="ms-2 fw-bold" style="line-height:1">
                            <span style="font-size:0.75rem;vertical-align:top;margin-right:1px">$</span><span class="fs-5"><?= number_format($cart_total_mod, 2) ?></span>
                        </div>
                    </a>
                </li>
            </ul>

            <!-- DROPDOWN DE PERFIL (idéntico al de index.php) -->
            <ul class="navbar-nav align-items-center">
                <li class="nav-item dropdown">
                    <button class="fd-nav-avatar" id="profileDropdownMod"
                            data-bs-toggle="dropdown" data-bs-auto-close="false"
                            aria-expanded="false" aria-label="Menú de perfil">
                        <?= strtoupper(substr($nombre_usuario_mod, 0, 1)) ?>
                    </button>

                    <div class="dropdown-menu dropdown-menu-end fd-profile-dropdown"
                         aria-labelledby="profileDropdownMod">

                        <!-- Cabecera -->
                        <div class="fd-profile-dropdown__header">
                            <div class="fd-profile-dropdown__avatar">
                                <?= strtoupper(substr($nombre_usuario_mod, 0, 1)) ?>
                            </div>
                            <div class="fd-profile-dropdown__info">
                                <div class="fd-profile-dropdown__name"><?= e($nombre_usuario_mod) ?></div>
                                <div class="fd-profile-dropdown__email"><?= e($email_usuario_mod) ?></div>
                                <span class="fd-profile-dropdown__rol"><?= e($rol_usuario_mod) ?></span>
                            </div>
                        </div>

                        <div class="dropdown-divider my-0"></div>

                        <!-- Perfil (colapsable) -->
                        <button class="fd-profile-dropdown__item fd-profile-dropdown__item--toggle w-100"
                                type="button"
                                id="btnPerfilToggleMod"
                                aria-expanded="false"
                                aria-controls="perfilPanelMod">
                            <span class="fd-profile-dropdown__item-icon">
                                <svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" fill="currentColor" viewBox="0 0 16 16">
                                    <path d="M8 8a3 3 0 1 0 0-6 3 3 0 0 0 0 6m2-3a2 2 0 1 1-4 0 2 2 0 0 1 4 0m4 8c0 1-1 1-1 1H3s-1 0-1-1 1-4 6-4 6 3 6 4"/>
                                </svg>
                            </span>
                            <span class="flex-grow-1 text-start">Perfil</span>
                            <svg class="fd-profile-dropdown__chevron" xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="currentColor" viewBox="0 0 16 16">
                                <path fill-rule="evenodd" d="M1.646 4.646a.5.5 0 0 1 .708 0L8 10.293l5.646-5.647a.5.5 0 0 1 .708.708l-6 6a.5.5 0 0 1-.708 0l-6-6a.5.5 0 0 1 0-.708"/>
                            </svg>
                        </button>

                        <div class="fd-profile-panel-wrap" id="perfilPanelMod" style="display:none;">
                            <div class="fd-profile-panel">
                                <div class="fd-profile-panel__avatar">
                                    <?= strtoupper(substr($nombre_usuario_mod, 0, 1)) ?>
                                </div>
                                <div class="fd-profile-panel__name"><?= e($nombre_usuario_mod) ?></div>
                                <div class="fd-profile-panel__email"><?= e($email_usuario_mod) ?></div>
                                <div class="fd-profile-panel__rows">
                                    <div class="fd-profile-panel__row">
                                        <span>Rol</span>
                                        <span class="fd-profile-dropdown__rol"><?= e($rol_usuario_mod) ?></span>
                                    </div>
                                    <div class="fd-profile-panel__row">
                                        <span>Acceso</span>
                                        <span><?= (new DateTime('now', new DateTimeZone('America/Santo_Domingo')))->format('d/m/Y') ?></span>
                                    </div>
                                    <div class="fd-profile-panel__row">
                                        <span>Estado</span>
                                        <span class="fd-profile-panel__activo">● Activo</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Soporte -->
                        <div class="fd-profile-dropdown__item fd-profile-dropdown__item--disabled" style="cursor:default">
                            <span class="fd-profile-dropdown__item-icon">
                                <svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" fill="currentColor" viewBox="0 0 16 16">
                                    <path d="M8 1a5 5 0 0 0-5 5v1h1a1 1 0 0 1 1 1v3a1 1 0 0 1-1 1H3a1 1 0 0 1-1-1V6a7 7 0 0 1 14 0v6a1 1 0 0 1-1 1h-1a1 1 0 0 1-1-1V8a1 1 0 0 1 1-1h1V6a5 5 0 0 0-5-5"/>
                                </svg>
                            </span>
                            <span class="flex-grow-1">Soporte</span>
                            <span class="fd-soon-badge">Pronto</span>
                        </div>

                        <div class="dropdown-divider my-0"></div>

                        <!-- Cerrar sesión -->
                        <form action="auth/logout.php" method="GET" style="margin:0">
                            <button type="submit" class="fd-profile-dropdown__item fd-profile-dropdown__item--logout w-100">
                                <span class="fd-profile-dropdown__item-icon">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="17" height="17" fill="currentColor" viewBox="0 0 16 16">
                                        <path fill-rule="evenodd" d="M10 12.5a.5.5 0 0 1-.5.5h-8a.5.5 0 0 1-.5-.5v-9a.5.5 0 0 1 .5-.5h8a.5.5 0 0 1 .5.5v2a.5.5 0 0 0 1 0v-2A1.5 1.5 0 0 0 9.5 2h-8A1.5 1.5 0 0 0 0 3.5v9A1.5 1.5 0 0 0 1.5 14h8a1.5 1.5 0 0 0 1.5-1.5v-2a.5.5 0 0 0-1 0z"/>
                                        <path fill-rule="evenodd" d="M15.854 8.354a.5.5 0 0 0 0-.708l-3-3a.5.5 0 0 0-.708.708L14.293 7.5H5.5a.5.5 0 0 0 0 1h8.793l-2.147 2.146a.5.5 0 0 0 .708.708z"/>
                                    </svg>
                                </span>
                                Cerrar sesión
                            </button>
                        </form>
                    </div>
                </li>
            </ul>
        </div>
    </div>
</nav>

<!-- ======================================================
     CONTENIDO PRINCIPAL
     ====================================================== -->
<main class="fd-main">
    <div class="container-fluid px-4">
