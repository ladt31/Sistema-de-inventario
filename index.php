<?php
// ============================================================
// index.php — Farmacia
// Enrutador principal con Bootstrap 5 (local, sin CDN)
// ============================================================

require_once __DIR__ . '/config/helpers.php';

$paginasPublicas = [
    'login'          => 'auth/login.php',
    'logout'         => 'auth/logout.php',
    'register'       => 'auth/register.php',
    'forgot_password'=> 'auth/forgot_password.php',
    'ticket'         => 'ventas/ticket.php',
];
$paginaPublica = $_GET['_pagina'] ?? '';
if (is_string($paginaPublica) && isset($paginasPublicas[$paginaPublica])) {
    require __DIR__ . '/' . $paginasPublicas[$paginaPublica];
    exit;
}

requiereLogin();

$vista    = preg_replace('/[^a-zA-Z0-9_]/', '', $_GET['vista'] ?? 'inicio');
$vistaMap = [
    'inicio'        => 'vistas/inicio.php',
    'user_list'     => 'vistas/user_list.php',
    'user_update'   => 'vistas/user_update.php',
    'productos'     => 'vistas/productos.php',
    'producto_form' => 'vistas/producto_form.php',
    // v14: los medicamentos desactivados tienen su propia pantalla
    'productos_desactivados' => 'vistas/productos_desactivados.php',
    'carrito'       => 'vistas/carrito.php',
    'ventas_listado'=> 'vistas/ventas_listado.php',
    'stock_bajo'    => 'vistas/stock_bajo.php',
    // v5
    'tasacion'      => 'vistas/tasacion.php',      // solo administradores
    'categorias'    => 'vistas/categorias.php',    // administradores y agregadores
    'asignaciones'  => 'vistas/asignaciones.php',  // administradores y agregadores
    // v6
    'pago'          => 'vistas/pago.php',          // pantalla de cobro (desde el carrito)
    // v7
    'reportes'      => 'vistas/reportes.php',      // reportes PDF (administradores y agregadores)
    'entradas'      => 'vistas/entradas.php',      // historial y corrección de entradas de mercancía
    'formas_pago'   => 'vistas/formas_pago.php',   // agregar/editar/activar formas de pago (solo administradores)
    'configuracion' => 'vistas/configuracion.php', // datos fiscales de la empresa (solo administradores)
    // v16
    'auditoria'     => 'vistas/auditoria.php',     // bitácora de auditoría (solo administradores)
];

// No hay nada que cobrar con el carrito vacío
// v13: CREAR un medicamento se hace en Gestión › Asignaciones (editar sigue en su ficha)
if ($vista === 'producto_form' && empty($_GET['id'])) {
    header('Location: index.php?vista=asignaciones&medicamento=nuevo');
    exit;
}
if ($vista === 'pago' && empty($_SESSION['carrito'])) {
    header('Location: index.php?vista=carrito');
    exit;
}

// Vistas restringidas solo a administradores
$vistas_admin = ['user_list', 'user_update', 'tasacion', 'configuracion', 'formas_pago', 'auditoria'];
if (in_array($vista, $vistas_admin) && !puede_gestionar_usuarios()) {
    header('Location: index.php?vista=inicio&acceso=denegado');
    exit;
}

// Vistas restringidas a administradores y operadores (agregadores)
$vistas_operativas = ['stock_bajo', 'categorias', 'asignaciones', 'reportes', 'entradas', 'productos_desactivados'];
if (in_array($vista, $vistas_operativas) && !puede_gestionar_usuarios() && !puede_agregar()) {
    header('Location: index.php?vista=inicio&acceso=denegado');
    exit;
}

$archivo_vista = $vistaMap[$vista] ?? 'vistas/inicio.php';

$nombre_usuario = sesion('usuario_nombre', 'Usuario');
$rol_usuario    = sesion('usuario_rol', 'Invitado');
$csrfToken      = generarCsrf();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Panel de administración · Farmacia">
    <title>Panel · Farmacia</title>
    <!-- Detección de modo oscuro — ANTES del CSS para evitar parpadeo -->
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
    <!-- Bootstrap 5 LOCAL (sin CDN) -->
    <link rel="stylesheet" href="css/vendor/bootstrap.min.css">
    <!-- Font Awesome (iconos) -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer">
    <!-- Estilos propios -->
    <link rel="stylesheet" href="css/style.css?v=<?= time() ?>">
    <!-- Limpiar Service Workers residuales de versiones anteriores -->
    <script>
        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.getRegistrations().then(regs => {
                regs.forEach(r => r.unregister());
            });
        }
    </script>

</head>
<body>

<!-- ======================================================
     NAVBAR BOOTSTRAP 5
     ====================================================== -->
<nav class="navbar navbar-expand-lg fd-navbar <?= !puede_gestionar_usuarios() ? 'd-none d-lg-flex' : '' ?>">
    <div class="container-fluid px-4">

        <!-- MARCA -->
        <a class="navbar-brand d-flex align-items-center gap-2" href="index.php">
            <span class="fd-brand-name">Farmacia</span>
        </a>

        <!-- Botón hamburguesa (móvil) -->
        <button class="navbar-toggler border-0" type="button"
                data-bs-toggle="collapse" data-bs-target="#navMenu"
                aria-controls="navMenu" aria-expanded="false"
                aria-label="Menú">
            <span class="navbar-toggler-icon"></span>
        </button>

        <!-- ENLACES -->
        <div class="collapse navbar-collapse" id="navMenu">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <li class="nav-item">
                    <a class="nav-link <?= $vista === 'inicio'    ? 'active' : '' ?>"
                       href="index.php?vista=inicio">Inicio</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= ($vista === 'productos' || $vista === 'producto_form') ? 'active' : '' ?>"
                       href="index.php?vista=productos">Productos</a>
                </li>
                <li class="nav-item">
                    <a class="nav-link <?= ($vista === 'ventas_listado') ? 'active' : '' ?>"
                       href="index.php?vista=ventas_listado"><?= (puede_gestionar_usuarios() || puede_agregar()) ? 'Ventas' : 'Mis Ventas' ?></a>
                </li>
                <?php if (puede_gestionar_usuarios() || puede_agregar()): ?>
                <li class="nav-item">
                    <a class="nav-link <?= $vista === 'stock_bajo' ? 'active' : '' ?>"
                       href="index.php?vista=stock_bajo"
                       title="Stock bajo y agotados">
                        <i class="fas fa-exclamation-triangle me-1"></i> Alertas Stock
                    </a>
                </li>
                <?php endif; ?>
                <?php if (puede_gestionar_usuarios() || puede_agregar()): ?>
                <li class="nav-item">
                    <a class="nav-link" href="organizacion.php" title="Catálogo organizativo de departamentos y laboratorios">Departamentos & Productores</a>
                </li>
                <?php endif; ?>
                <?php if (puede_gestionar_usuarios() || puede_agregar()): ?>
                <!-- v5: Gestión (Asignaciones, Categorías y, solo admin, Tasación) -->
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle <?= in_array($vista, ['asignaciones', 'entradas', 'categorias', 'reportes', 'tasacion', 'configuracion', 'formas_pago', 'auditoria'], true) ? 'active' : '' ?>"
                       href="#" id="navGestion" role="button"
                       data-bs-toggle="dropdown" aria-expanded="false">Gestión</a>
                    <ul class="dropdown-menu" aria-labelledby="navGestion">
                        <li>
                            <a class="dropdown-item <?= $vista === 'asignaciones' ? 'active' : '' ?>"
                               href="index.php?vista=asignaciones">Asignaciones (lotes)</a>
                        </li>
                        <li>
                            <a class="dropdown-item <?= $vista === 'entradas' ? 'active' : '' ?>"
                               href="index.php?vista=entradas">Historial de entradas</a>
                        </li>
                        <li>
                            <a class="dropdown-item <?= $vista === 'categorias' ? 'active' : '' ?>"
                               href="index.php?vista=categorias">Categorías</a>
                        </li>
                        <li>
                            <a class="dropdown-item <?= $vista === 'reportes' ? 'active' : '' ?>"
                               href="index.php?vista=reportes"><i class="fas fa-file-pdf me-1"></i> Reportes PDF</a>
                        </li>
                        <?php if (puede_gestionar_usuarios()): ?>
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <a class="dropdown-item <?= $vista === 'tasacion' ? 'active' : '' ?>"
                               href="index.php?vista=tasacion">Tasación <span class="badge bg-secondary ms-1">Admin</span></a>
                        </li>
                        <li>
                            <a class="dropdown-item <?= $vista === 'configuracion' ? 'active' : '' ?>"
                               href="index.php?vista=configuracion"><i class="fas fa-cog me-1"></i> Configuración <span class="badge bg-secondary ms-1">Admin</span></a>
                        </li>
                        <li>
                            <a class="dropdown-item <?= $vista === 'auditoria' ? 'active' : '' ?>"
                               href="index.php?vista=auditoria"><i class="fas fa-clipboard-list me-1"></i> Auditoría <span class="badge bg-secondary ms-1">Admin</span></a>
                        </li>
                        <?php endif; ?>
                    </ul>
                </li>
                <?php endif; ?>
                <?php if(puede_gestionar_usuarios()): ?>
                <li class="nav-item">
                    <a class="nav-link <?= $vista === 'user_list' ? 'active' : '' ?>"
                       href="index.php?vista=user_list&pagina=1">Usuarios</a>
                </li>
                <?php endif; ?>
            </ul>

            <!-- WIDGET CARRITO -->
            <?php
            $cart_count = 0;
            $cart_total = 0.00;
            if (isset($_SESSION['carrito']) && is_array($_SESSION['carrito'])) {
                foreach ($_SESSION['carrito'] as $item) {
                    $cart_count += $item['cantidad'];
                    $cart_total += $item['precio'] * $item['cantidad'];
                }
            }
            ?>
            <ul class="navbar-nav ms-auto align-items-center me-3">
                <li class="nav-item">
                    <a href="index.php?vista=carrito" class="d-flex align-items-center text-decoration-none px-3 py-2 fd-cart-widget" style="background:var(--fd-azul-light);border-radius:99px;color:var(--fd-azul);transition:background .2s, transform .2s">
                        <div class="position-relative">
                            <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" fill="currentColor" viewBox="0 0 16 16">
                              <path d="M0 1.5A.5.5 0 0 1 .5 1H2a.5.5 0 0 1 .485.379L2.89 3H14.5a.5.5 0 0 1 .49.598l-1 5a.5.5 0 0 1-.465.401l-9.397.472L4.415 11H13a.5.5 0 0 1 0 1H4a.5.5 0 0 1-.491-.408L2.01 3.607 1.61 2H.5a.5.5 0 0 1-.5-.5z"/>
                              <path d="M5 12a2 2 0 1 0 0 4 2 2 0 0 0 0-4zm7 0a2 2 0 1 0 0 4 2 2 0 0 0 0-4zm-7 1a1 1 0 1 1 0 2 1 1 0 0 1 0-2zm7 0a1 1 0 1 1 0 2 1 1 0 0 1 0-2z"/>
                            </svg>
                            <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill" style="background:var(--fd-azul);font-size:0.65rem;transform:translate(-25%, -25%) !important">
                                <?= $cart_count ?>
                            </span>
                        </div>
                        <div class="ms-2 fw-bold" style="line-height:1">
                            <span style="font-size:0.75rem;vertical-align:top;margin-right:1px">$</span><span class="fs-5"><?= number_format($cart_total, 2) ?></span>
                        </div>
                    </a>
                </li>
            </ul>

            <!-- DROPDOWN DE PERFIL -->
            <ul class="navbar-nav align-items-center">
                <li class="nav-item dropdown">

                    <!-- Botón avatar con inicial -->
                    <button class="fd-nav-avatar" id="profileDropdown"
                            data-bs-toggle="dropdown" data-bs-auto-close="false"
                            aria-expanded="false" aria-label="Menú de perfil">
                        <?= strtoupper(substr($nombre_usuario, 0, 1)) ?>
                    </button>

                    <!-- Panel dropdown -->
                    <div class="dropdown-menu dropdown-menu-end fd-profile-dropdown"
                         aria-labelledby="profileDropdown">

                        <!-- Cabecera: nombre + email + rol -->
                        <div class="fd-profile-dropdown__header">
                            <div class="fd-profile-dropdown__avatar">
                                <?= strtoupper(substr($nombre_usuario, 0, 1)) ?>
                            </div>
                            <div class="fd-profile-dropdown__info">
                                <div class="fd-profile-dropdown__name"><?= e($nombre_usuario) ?></div>
                                <div class="fd-profile-dropdown__email"><?= e(sesion('usuario_email', '—')) ?></div>
                                <span class="fd-profile-dropdown__rol"><?= e($rol_usuario) ?></span>
                            </div>
                        </div>

                        <div class="dropdown-divider my-0"></div>

                        <!-- Perfil (colapsable) -->
                        <button class="fd-profile-dropdown__item fd-profile-dropdown__item--toggle w-100"
                                type="button"
                                id="btnPerfilToggle"
                                aria-expanded="false"
                                aria-controls="perfilPanel">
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

                        <!-- Panel de perfil expandido -->
                        <div class="fd-profile-panel-wrap" id="perfilPanel" style="display:none;">
                            <div class="fd-profile-panel">
                                <div class="fd-profile-panel__avatar">
                                    <?= strtoupper(substr($nombre_usuario, 0, 1)) ?>
                                </div>
                                <div class="fd-profile-panel__name"><?= e($nombre_usuario) ?></div>
                                <div class="fd-profile-panel__email"><?= e(sesion('usuario_email', '—')) ?></div>
                                <div class="fd-profile-panel__rows">
                                    <div class="fd-profile-panel__row">
                                        <span>Rol</span>
                                        <span class="fd-profile-dropdown__rol"><?= e($rol_usuario) ?></span>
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
                        <form action="logout.php" method="GET" id="form-logout" style="margin:0">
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
     CONTENIDO DE LA VISTA
     ====================================================== -->
<main class="fd-main">
    <!-- v18: el contenido no se estira sin límite en pantallas anchas -->
    <div class="container-fluid px-4" style="max-width: 1500px;">
        <?php if (!empty($_SESSION['esquema_error'])): ?>
        <div class="alert alert-danger" role="alert">
            <strong>La base de datos no pudo actualizarse a la versión <?= (int) ESQUEMA_VERSION ?>.</strong>
            Importa <code>sql/migracion_v5.sql</code> y <code>sql/migracion_v6.sql</code> (en ese orden) desde phpMyAdmin.
            <?php if (puede_gestionar_usuarios()): ?>
                <br><small>Detalle: <?= e($_SESSION['esquema_error']) ?></small>
            <?php endif; ?>
        </div>
        <?php endif; ?>
        <?php
        if (is_file($archivo_vista)) {
            include $archivo_vista;
        } else {
            echo '<div class="alert alert-warning">Vista no encontrada.</div>';
        }
        ?>
    </div>
</main>

<!-- FOOTER -->
<footer class="fd-footer">
    <div class="container-fluid px-4">
        <div class="fd-footer__inner">
            <div class="fd-footer__brand">
                <span class="fd-footer__name">Farmacia</span>
            </div>
            <div class="fd-footer__copy">
                &copy; <?= date('Y') ?> Farmacia &mdash; Sistema de gestión v5
            </div>
            <div class="fd-footer__links">
                <a href="index.php?vista=inicio">Inicio</a>
                <a href="index.php?vista=productos">Productos</a>
                <?php if (puede_gestionar_usuarios()): ?>
                <a href="index.php?vista=tasacion">Tasación</a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</footer>

<!-- Bootstrap JS (local) -->
<script src="js/bootstrap.bundle.min.js"></script>
<!-- Validación en vivo (AJAX) de los campos con data-validar -->
<script src="js/validacion_ajax.js"></script>

<script>
/* Auto-dismiss flash alerts after 5s */
(function() {
    document.querySelectorAll('.alert.alert-dismissible').forEach(function(el) {
        setTimeout(function() {
            el.style.transition = 'opacity .5s ease, transform .5s ease';
            el.style.opacity = '0';
            el.style.transform = 'translateY(-6px)';
            setTimeout(function() { el.remove(); }, 500);
        }, 5000);
    });
})();
</script>

<script>
(function () {
    const ddBtn = document.getElementById('profileDropdown');
    const menu = ddBtn?.nextElementSibling;

    document.addEventListener('click', function (e) {
        if (!ddBtn || !menu) return;
        if (!ddBtn.contains(e.target) && !menu.contains(e.target)) {
            const bsDD = bootstrap.Dropdown.getInstance(ddBtn);
            if (bsDD) bsDD.hide();
        }
    });

    const btnPerfil  = document.getElementById('btnPerfilToggle');
    const panelPerfil = document.getElementById('perfilPanel');
    const chevron    = btnPerfil?.querySelector('.fd-profile-dropdown__chevron');

    if (btnPerfil && panelPerfil) {
        btnPerfil.addEventListener('click', function (e) {
            e.stopPropagation();
            const abierto = panelPerfil.style.display !== 'none';
            if (abierto) {
                panelPerfil.style.maxHeight = panelPerfil.scrollHeight + 'px';
                panelPerfil.style.overflow  = 'hidden';
                requestAnimationFrame(() => {
                    panelPerfil.style.transition = 'max-height .3s ease, opacity .25s ease';
                    panelPerfil.style.maxHeight  = '0';
                    panelPerfil.style.opacity    = '0';
                });
                setTimeout(() => {
                    panelPerfil.style.display = 'none';
                    panelPerfil.style.transition = '';
                    panelPerfil.style.opacity    = '';
                    panelPerfil.style.maxHeight  = '';
                    panelPerfil.style.overflow   = '';
                }, 300);
                btnPerfil.setAttribute('aria-expanded', 'false');
                if (chevron) chevron.style.transform = '';
            } else {
                panelPerfil.style.display   = 'block';
                panelPerfil.style.overflow  = 'hidden';
                panelPerfil.style.maxHeight = '0';
                panelPerfil.style.opacity   = '0';
                requestAnimationFrame(() => {
                    panelPerfil.style.transition = 'max-height .3s ease, opacity .25s ease';
                    panelPerfil.style.maxHeight  = panelPerfil.scrollHeight + 'px';
                    panelPerfil.style.opacity    = '1';
                });
                setTimeout(() => {
                    panelPerfil.style.transition = '';
                    panelPerfil.style.maxHeight  = '';
                    panelPerfil.style.overflow   = '';
                }, 300);
                btnPerfil.setAttribute('aria-expanded', 'true');
                if (chevron) chevron.style.transform = 'rotate(180deg)';
            }
        });
    }

    if (ddBtn) {
        ddBtn.addEventListener('hidden.bs.dropdown', function () {
            if (panelPerfil && panelPerfil.style.display !== 'none') {
                panelPerfil.style.display = 'none';
                if (btnPerfil) btnPerfil.setAttribute('aria-expanded', 'false');
                if (chevron) chevron.style.transform = '';
            }
        });
    }
})();
</script>
<?php if (!puede_gestionar_usuarios()): ?>
<div class="d-block d-lg-none fd-bottom-nav">
    <a href="index.php?vista=inicio" class="fd-bottom-nav-item <?= $vista === 'inicio' ? 'active' : '' ?>">
        <div class="fd-nav-icon-bg"><svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor" viewBox="0 0 16 16"><path d="M8.707 1.5a1 1 0 0 0-1.414 0L.646 8.146a.5.5 0 0 0 .708.708L8 2.207l6.646 6.647a.5.5 0 0 0 .708-.708L13 5.793V2.5a.5.5 0 0 0-.5-.5h-1a.5.5 0 0 0-.5.5v1.293L8.707 1.5Z"/><path d="m8 3.293 6 6V13.5a1.5 1.5 0 0 1-1.5 1.5h-9A1.5 1.5 0 0 1 2 13.5V9.293l6-6Z"/></svg></div>
        Inicio
    </a>
    <a href="index.php?vista=productos" class="fd-bottom-nav-item <?= ($vista === 'productos' && empty($_GET['ofertas'])) ? 'active' : '' ?>">
        <div class="fd-nav-icon-bg"><svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor" viewBox="0 0 16 16"><path fill-rule="evenodd" d="M2.5 12a.5.5 0 0 1 .5-.5h10a.5.5 0 0 1 0 1H3a.5.5 0 0 1-.5-.5zm0-4a.5.5 0 0 1 .5-.5h10a.5.5 0 0 1 0 1H3a.5.5 0 0 1-.5-.5zm0-4a.5.5 0 0 1 .5-.5h10a.5.5 0 0 1 0 1H3a.5.5 0 0 1-.5-.5z"/></svg></div>
        Categorías
    </a>
    <a href="index.php?vista=productos&ofertas=1" class="fd-bottom-nav-item <?= (!empty($_GET['ofertas'])) ? 'active' : '' ?>">
        <div class="fd-nav-icon-bg"><svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor" viewBox="0 0 16 16"><path d="M2 2a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v13.5a.5.5 0 0 1-.777.416L8 13.101l-5.223 2.815A.5.5 0 0 1 2 15.5V2zm2-1a1 1 0 0 0-1 1v12.566l4.723-2.482a.5.5 0 0 1 .554 0L13 14.566V2a1 1 0 0 0-1-1H4z"/></svg></div>
        Ofertas
    </a>
    <a href="index.php?vista=carrito" class="fd-bottom-nav-item <?= in_array($vista, ['carrito', 'pago'], true) ? 'active' : '' ?>">
        <div class="fd-nav-icon-bg"><svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor" viewBox="0 0 16 16"><path d="M0 1.5A.5.5 0 0 1 .5 1H2a.5.5 0 0 1 .485.379L2.89 3H14.5a.5.5 0 0 1 .49.598l-1 5a.5.5 0 0 1-.465.401l-9.397.472L4.415 11H13a.5.5 0 0 1 0 1H4a.5.5 0 0 1-.491-.408L2.01 3.607 1.61 2H.5a.5.5 0 0 1-.5-.5z"/></svg></div>
        Carrito
    </a>
    <a href="index.php?vista=inicio&perfil=1" class="fd-bottom-nav-item <?= (!empty($_GET['perfil'])) ? 'active' : '' ?>">
        <div class="fd-nav-icon-bg"><svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor" viewBox="0 0 16 16"><path d="M3 14s-1 0-1-1 1-4 6-4 6 3 6 4-1 1-1 1H3zm5-6a3 3 0 1 0 0-6 3 3 0 0 0 0 6z"/></svg></div>
        Perfil
    </a>
</div>
<?php endif; ?>
</body>
</html>
