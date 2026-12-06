<?php
// ============================================================
// login.php — Farmacia (v2 mejorado)
// Página de inicio de sesión con protección anti-fuerza bruta
// ============================================================

require_once __DIR__ . '/../config/auth.php';

// Si ya está autenticado y NO viene de un logout, redirigir al dashboard
$viene_de_logout = isset($_GET['sesion']) && $_GET['sesion'] === 'cerrada';
if (!$viene_de_logout && estaAutenticado()) {
    header('Location: index.php');
    exit;
}

$error   = '';
$usuario = '';

// Limpiar intentos viejos una vez cada cierto tiempo
limpiar_intentos_viejos();

// Verificar si la IP está bloqueada
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (ip_esta_bloqueada()) {
        aud_registrar('sesion', 'iniciar_sesion',
            'Acceso bloqueado: la IP superó los ' . MAX_LOGIN_ATTEMPTS . ' intentos fallidos.',
            ['resultado' => 'error']);
        $error = 'Demasiados intentos fallidos. Tu IP ha sido bloqueada por ' . LOGIN_BLOCK_MINUTES . ' minutos.';
    }
}

// Procesar el formulario cuando se envía
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$error) {

    // Verificar token CSRF
    if (!verificarCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Token de seguridad inválido. Recarga la página e inténtalo de nuevo.';
    } else {
        $usuario = trim($_POST['usuario'] ?? '');
        $contrasena = $_POST['contrasena'] ?? '';

        if (empty($usuario) || empty($contrasena)) {
            $error = 'Por favor, completa todos los campos.';
        } elseif (iniciarSesion($usuario, $contrasena)) {
            // Login exitoso — registrar y limpiar bloqueos
            registrar_intento_login($usuario, 1);
            aud_registrar('sesion', 'iniciar_sesion', 'Inicio de sesión: @' . $usuario);
            header('Location: index.php');
            exit;
        } else {
            // Login fallido — registrar intento
            registrar_intento_login($usuario, 0);
            aud_registrar('sesion', 'iniciar_sesion',
                'Intento fallido de inicio de sesión con el usuario «' . $usuario . '».',
                ['usuario_nombre' => $usuario, 'resultado' => 'error']);
            $error = 'Usuario o contraseña incorrectos.';
        }
    }
}

$csrfToken  = generarCsrf();
$sesionCerrada = isset($_GET['sesion']) && $_GET['sesion'] === 'cerrada';
$registroOk    = false; // Registro público deshabilitado
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Inicia sesión en Farmacia — Medicamentos al mejor precio.">
    <title>Iniciar sesión · Farmacia</title>
    <link rel="stylesheet" href="css/style.css">
    <!-- Font Awesome (iconos) -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer">
    <script>
        window.addEventListener('unhandledrejection', function(e) { if (e.reason && typeof e.reason === 'object') e.preventDefault(); });
        if ('serviceWorker' in navigator) navigator.serviceWorker.getRegistrations().then(r => r.forEach(s => s.unregister()));
    </script>
    <style>
        /* ═══════════════════════════════════════════════════
           LOGIN — Rediseño premium dos paneles
           ═══════════════════════════════════════════════════ */
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        body.login-v2 {
            min-height: 100dvh;
            display: flex;
            align-items: stretch;
            background: var(--fondo-pagina);
            font-family: var(--fuente-base);
            overflow: hidden;
        }

        /* ── Panel izquierdo (marca) ── */
        .lv2-brand {
            flex: 0 0 42%;
            background: linear-gradient(145deg, #0a1535 0%, #1e3a8a 45%, #162D6B 100%);
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 3rem 2.5rem;
            position: relative;
            overflow: hidden;
        }

        /* Decoración geométrica de fondo */
        .lv2-brand::before {
            content: '';
            position: absolute;
            width: 500px; height: 500px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(245,196,0,.12) 0%, transparent 70%);
            top: -100px; right: -150px;
            pointer-events: none;
        }
        .lv2-brand::after {
            content: '';
            position: absolute;
            width: 300px; height: 300px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(16,185,129,.10) 0%, transparent 70%);
            bottom: -60px; left: -80px;
            pointer-events: none;
        }

        /* Cruz médica decorativa */
        .lv2-cross {
            position: absolute;
            top: 2rem; right: 2rem;
            width: 60px; height: 60px;
            opacity: .06;
        }

        .lv2-brand__logo {
            width: 76px; height: 76px;
            border-radius: 50%;
            background: var(--fd-amarillo);
            display: flex; align-items: center; justify-content: center;
            margin-bottom: 1.5rem;
            box-shadow: 0 0 0 8px rgba(245,196,0,.15), 0 8px 32px rgba(245,196,0,.35);
            position: relative; z-index: 1;
        }
        .lv2-brand__logo img {
            width: 100%; height: 100%;
            object-fit: cover; border-radius: 50%;
        }

        .lv2-brand__name {
            font-family: var(--fuente-titulo);
            font-size: 2rem; font-weight: 900;
            color: var(--fd-amarillo);
            letter-spacing: -.5px;
            line-height: 1.1;
            position: relative; z-index: 1;
            text-align: center;
        }
        .lv2-brand__name span { color: #7AE3A0; }

        .lv2-brand__tagline {
            font-size: .9rem;
            color: rgba(255,255,255,.6);
            margin-top: .5rem;
            margin-bottom: 2.5rem;
            font-weight: 500;
            position: relative; z-index: 1;
            text-align: center;
        }

        .lv2-brand__features {
            list-style: none;
            position: relative; z-index: 1;
            width: 100%;
        }
        .lv2-brand__features li {
            display: flex;
            align-items: center;
            gap: .75rem;
            padding: .65rem .85rem;
            border-radius: .65rem;
            margin-bottom: .5rem;
            background: rgba(255,255,255,.06);
            color: rgba(255,255,255,.85);
            font-size: .82rem;
            font-weight: 500;
            border: 1px solid rgba(255,255,255,.07);
        }
        .lv2-brand__features li i {
            width: 32px; height: 32px;
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            flex-shrink: 0;
            font-size: .85rem;
        }
        .lv2-brand__features li:nth-child(1) i { background: rgba(245,196,0,.2); color: var(--fd-amarillo); }
        .lv2-brand__features li:nth-child(2) i { background: rgba(16,185,129,.2); color: #34d399; }
        .lv2-brand__features li:nth-child(3) i { background: rgba(99,102,241,.2); color: #a5b4fc; }

        .lv2-brand__footer {
            position: absolute;
            bottom: 1.5rem;
            font-size: .65rem;
            color: rgba(255,255,255,.25);
            z-index: 1;
        }

        /* ── Panel derecho (formulario) ── */
        .lv2-form-panel {
            flex: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 2rem 1.5rem;
            background: var(--fondo-pagina);
            position: relative;
        }

        .lv2-form-panel::before {
            content: '';
            position: absolute;
            inset: 0;
            background:
                radial-gradient(ellipse at 80% 20%, rgba(30,58,138,.06) 0%, transparent 55%),
                radial-gradient(ellipse at 20% 90%, rgba(245,196,0,.05) 0%, transparent 50%);
            pointer-events: none;
        }

        .lv2-card {
            width: 100%; max-width: 400px;
            background: var(--fondo-tarjeta);
            border-radius: 1.5rem;
            box-shadow: 0 8px 40px rgba(15,30,78,.12), 0 2px 8px rgba(0,0,0,.05);
            padding: 2.5rem 2rem;
            position: relative; z-index: 1;
            border: 1px solid var(--borde-color);
            animation: fadeInUp .35s ease both;
        }

        .lv2-card::before {
            content: '';
            position: absolute; top: 0; left: 0; right: 0; height: 4px;
            background: linear-gradient(90deg, var(--fd-azul), var(--fd-verde), var(--fd-amarillo));
            border-radius: 1.5rem 1.5rem 0 0;
        }

        .lv2-card__title {
            font-family: var(--fuente-titulo);
            font-size: 1.6rem; font-weight: 900;
            color: var(--fd-azul);
            margin-bottom: .25rem;
        }
        .lv2-card__subtitle {
            font-size: .85rem;
            color: var(--texto-secundario);
            margin-bottom: 1.75rem;
            font-weight: 500;
        }

        /* Alertas */
        .lv2-alerta {
            display: flex; align-items: flex-start; gap: .6rem;
            padding: .75rem 1rem; border-radius: .75rem;
            font-size: .82rem; margin-bottom: 1.25rem;
            font-weight: 500; border: 1px solid transparent;
        }
        .lv2-alerta--error   { background: #FEF2F2; color: #991B1B; border-color: #FECACA; }
        .lv2-alerta--exito   { background: var(--fd-verde-light); color: var(--fd-verde); border-color: rgba(21,128,61,.15); }
        .lv2-alerta--info    { background: var(--fd-azul-light); color: var(--fd-azul); border-color: rgba(30,58,138,.12); }

        /* Campos */
        .lv2-field { margin-bottom: 1.15rem; }
        .lv2-field label {
            display: block;
            font-size: .78rem; font-weight: 700;
            color: var(--fd-azul);
            margin-bottom: .4rem;
        }
        .lv2-field label .req { color: #DC2626; margin-left: 2px; }

        .lv2-input-wrap {
            position: relative;
        }
        .lv2-input-wrap i {
            position: absolute;
            left: .95rem; top: 50%;
            transform: translateY(-50%);
            color: var(--texto-placeholder);
            font-size: .82rem;
            pointer-events: none;
            transition: color .2s;
        }
        .lv2-input-wrap input {
            width: 100%;
            padding: .75rem 1rem .75rem 2.6rem;
            font-size: .9rem;
            font-family: var(--fuente-base);
            color: var(--texto-principal);
            background: var(--fondo-input);
            border: 2px solid var(--borde-color);
            border-radius: .75rem;
            outline: none;
            transition: border-color .2s, box-shadow .2s, background .2s;
        }
        .lv2-input-wrap input::placeholder { color: var(--texto-placeholder); font-size: .82rem; }
        .lv2-input-wrap input:focus {
            border-color: var(--fd-azul);
            box-shadow: 0 0 0 4px rgba(30,58,138,.10);
            background: var(--fondo-tarjeta);
        }
        .lv2-input-wrap input:focus + i,
        .lv2-input-wrap:focus-within i { color: var(--fd-azul); }
        /* Icon que está ANTES del input — manejar con :focus-within en wrap */
        .lv2-input-wrap:focus-within i { color: var(--fd-azul); }

        /* Enlace "¿Olvidaste?" */
        .lv2-forgot {
            text-align: right;
            margin-top: -.5rem;
            margin-bottom: 1.5rem;
        }
        .lv2-forgot a {
            font-size: .78rem; color: var(--texto-secundario);
            text-decoration: none; font-weight: 600;
            transition: color .2s;
        }
        .lv2-forgot a:hover { color: var(--fd-azul); }

        /* Botón principal */
        .lv2-btn {
            display: flex; align-items: center; justify-content: center; gap: .6rem;
            width: 100%; padding: .85rem 1rem;
            background: linear-gradient(135deg, var(--fd-azul) 0%, #162D6B 100%);
            color: var(--fd-amarillo);
            font-family: var(--fuente-titulo);
            font-size: 1rem; font-weight: 800;
            border: none; border-radius: .85rem;
            cursor: pointer;
            box-shadow: 0 4px 0 #0a1535, 0 6px 20px rgba(30,58,138,.35);
            transition: transform .15s, box-shadow .15s;
            letter-spacing: .2px;
        }
        .lv2-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 0 #0a1535, 0 10px 28px rgba(30,58,138,.4);
        }
        .lv2-btn:active {
            transform: translateY(2px);
            box-shadow: 0 2px 0 #0a1535, 0 2px 8px rgba(30,58,138,.2);
        }
        .lv2-btn:disabled { opacity: .65; cursor: not-allowed; transform: none; }

        /* Divisor y pie */
        .lv2-divider {
            display: flex; align-items: center; gap: .75rem;
            margin: 1.5rem 0;
            color: var(--texto-placeholder); font-size: .78rem;
        }
        .lv2-divider::before, .lv2-divider::after {
            content: ''; flex: 1; height: 1px;
            background: var(--borde-color);
        }

        .lv2-footer {
            text-align: center;
            font-size: .82rem; color: var(--texto-secundario);
        }
        .lv2-footer a { color: var(--fd-azul); font-weight: 700; text-decoration: none; }
        .lv2-footer a:hover { color: var(--fd-verde); }

        /* Timer bloqueo */
        .lv2-timer {
            text-align: center; font-size: .72rem;
            color: #DC2626; font-weight: 600;
            margin-top: .6rem; display: none;
        }
        .lv2-timer.active { display: block; }

        /* ── Responsive: móvil oculta panel izquierdo ── */
        @media (max-width: 768px) {
            body.login-v2 { flex-direction: column; overflow-y: auto; }
            .lv2-brand {
                flex: 0 0 auto;
                padding: 2rem 1.5rem 1.5rem;
                min-height: unset;
            }
            .lv2-brand__name { font-size: 1.5rem; }
            .lv2-brand__features { display: none; }
            .lv2-brand__tagline { margin-bottom: 0; }
            .lv2-brand__footer { display: none; }
            .lv2-form-panel { padding: 1.5rem 1rem; }
            .lv2-card { padding: 1.75rem 1.25rem; }
        }
    </style>
</head>
<body class="login-v2">

<!-- ── Panel izquierdo: MARCA ── -->
<div class="lv2-brand">
    <!-- Cruz médica decorativa -->
    <svg class="lv2-cross" xmlns="http://www.w3.org/2000/svg" fill="white" viewBox="0 0 16 16">
        <path d="M6 0a2 2 0 0 0-2 2v2H2a2 2 0 0 0-2 2v4a2 2 0 0 0 2 2h2v2a2 2 0 0 0 2 2h4a2 2 0 0 0 2-2v-2h2a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2h-2V2a2 2 0 0 0-2-2z"/>
    </svg>

    <div class="lv2-brand__name">Farmacia</div>
    <div class="lv2-brand__tagline">Medicamentos al mejor precio</div>

    <ul class="lv2-brand__features">
        <li>
            <i class="fas fa-shield-alt"></i>
            Plataforma segura y confiable
        </li>
        <li>
            <i class="fas fa-boxes"></i>
            Gestión de inventario en tiempo real
        </li>
        <li>
            <i class="fas fa-chart-line"></i>
            Control de ventas y reportes
        </li>
    </ul>

    <div class="lv2-brand__footer">© <?= date('Y') ?> Farmacia</div>
</div>

<!-- ── Panel derecho: FORMULARIO ── -->
<div class="lv2-form-panel">
    <div class="lv2-card">
        <h1 class="lv2-card__title">Bienvenido</h1>
        <p class="lv2-card__subtitle">Ingresa tus credenciales para acceder al sistema</p>

        <?php if ($sesionCerrada): ?>
            <div class="lv2-alerta lv2-alerta--info">
                <i class="fas fa-info-circle" style="margin-top:1px"></i>
                <span>Sesión cerrada correctamente.</span>
            </div>
        <?php endif; ?>

        <?php if ($registroOk): ?>
            <div class="lv2-alerta lv2-alerta--exito">
                <i class="fas fa-check-circle" style="margin-top:1px"></i>
                <span>Cuenta creada correctamente. Ya puedes iniciar sesión.</span>
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div class="lv2-alerta lv2-alerta--error">
                <i class="fas fa-exclamation-circle" style="margin-top:1px"></i>
                <span><?= e($error) ?></span>
            </div>
        <?php endif; ?>

        <form action="login.php" method="POST" novalidate autocomplete="off" id="form-login">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

            <div class="lv2-field">
                <label for="usuario">Usuario o correo <span class="req">*</span></label>
                <div class="lv2-input-wrap">
                    <i class="fas fa-user"></i>
                    <input type="text" id="usuario" name="usuario"
                           value="<?= e($usuario) ?>"
                           placeholder="Tu usuario o correo electrónico"
                           autocomplete="username"
                           required autofocus maxlength="60">
                </div>
            </div>

            <div class="lv2-field">
                <label for="contrasena">Contraseña <span class="req">*</span></label>
                <div class="lv2-input-wrap">
                    <i class="fas fa-lock"></i>
                    <input type="password" id="contrasena" name="contrasena"
                           placeholder="Tu contraseña"
                           autocomplete="current-password"
                           required maxlength="128">
                </div>
            </div>

            <div class="lv2-forgot">
                <a href="forgot_password.php" id="link-olvido-clave">¿Olvidaste tu contraseña?</a>
            </div>

            <button type="submit" class="lv2-btn" id="btn-login">
                <i class="fas fa-sign-in-alt"></i>
                Entrar al sistema
            </button>

            <div class="lv2-timer" id="loginTimer"></div>
        </form>

        <!-- Registro deshabilitado: solo el administrador crea cuentas -->
    </div>
</div>

<script>
(function() {
    const form = document.getElementById('form-login');
    const btn  = document.getElementById('btn-login');
    if (form) {
        form.addEventListener('submit', function() {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Entrando…';
        });
    }
})();
</script>
</body>
</html>
