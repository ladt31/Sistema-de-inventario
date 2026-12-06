<?php
// ============================================================
// forgot_password.php — Farmacia
// Recuperación de contraseña con código enviado al correo Gmail
// Flujo:  Paso 1 → Verificar usuario+email → enviar código
//         Paso 2 → Ingresar código recibido por correo
//         Paso 3 → Establecer nueva contraseña
// ============================================================

require_once __DIR__ . '/../config/auth.php';
require_once __DIR__ . '/../config/email.php';

// Si cancelan el proceso
if (isset($_GET['cancelar'])) {
    unset($_SESSION['reset_email'], $_SESSION['reset_step'], $_SESSION['reset_usuario'], $_SESSION['reset_intentos_codigo']);
    header('Location: forgot_password.php');
    exit;
}

// Si ya está autenticado, redirigir al home
if (estaAutenticado()) {
    header('Location: index.php');
    exit;
}

$paso   = 1;
$error  = '';
$exito  = '';
$info   = '';

// ---- PASO 1: Verificar usuario + email y enviar código ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['paso']) && $_POST['paso'] === '1') {

    if (!verificarCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Token de seguridad inválido. Recarga la página.';
    } elseif (recuperacion_bloqueada()) {
        $error = 'Demasiados intentos fallidos. Espera ' . LOGIN_BLOCK_MINUTES . ' minutos antes de volver a intentarlo.';
    } else {
        $usr   = trim($_POST['usuario'] ?? '');
        $email = trim($_POST['email']   ?? '');

        if (empty($usr) || empty($email)) {
            $error = 'Completa todos los campos.';
        } else {
            $pdo  = obtenerConexion();
            $stmt = $pdo->prepare(
                'SELECT usuario_id, usuario_email FROM usuario
                  WHERE usuario_usuario = :usr
                    AND usuario_email   = :email
                    AND usuario_activo  = 1
                  LIMIT 1'
            );
            $stmt->execute([':usr' => $usr, ':email' => $email]);
            $fila = $stmt->fetch();

            if ($fila) {
                // Crear la tabla si no existe (primera vez)
                try {
                    $pdo->exec("CREATE TABLE IF NOT EXISTS password_reset_codes (
                        reset_id    INT AUTO_INCREMENT PRIMARY KEY,
                        usuario_id  INT NOT NULL,
                        reset_code  VARCHAR(10) NOT NULL,
                        reset_email VARCHAR(100) NOT NULL,
                        created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                        expires_at  DATETIME NOT NULL,
                        used        TINYINT(1) NOT NULL DEFAULT 0,
                        INDEX idx_reset_code (reset_code),
                        INDEX idx_reset_expires (expires_at)
                    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
                } catch (\Exception $e) { /* ya existe */ }

                // Enviar código al correo
                $resultado = generar_codigo_recuperacion((int) $fila['usuario_id'], $fila['usuario_email']);

                if ($resultado['ok']) {
                    $_SESSION['reset_email']   = $fila['usuario_email'];
                    $_SESSION['reset_usuario'] = $usr;
                    $_SESSION['reset_step']    = 2;
                    $_SESSION['reset_intentos_codigo'] = 0;
                    $paso = 2;
                    $info = $resultado['mensaje'];
                } else {
                    $error = $resultado['mensaje'];
                }
            } else {
                registrar_fallo_recuperacion($usr);
                $error = 'No encontramos una cuenta con esos datos. Verifica tu usuario y correo.';
            }
        }
    }
}

// ---- PASO 2: Verificar el código enviado al correo ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['paso']) && $_POST['paso'] === '2') {

    if (!verificarCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Token de seguridad inválido. Recarga la página.';
    } elseif (empty($_SESSION['reset_email']) || empty($_SESSION['reset_step']) || $_SESSION['reset_step'] !== 2) {
        $error = 'Sesión expirada. Vuelve a empezar.';
        $paso  = 1;
    } else {
        $codigo = trim($_POST['codigo'] ?? '');

        if (empty($codigo)) {
            $error = 'Ingresa el código que recibiste en tu correo.';
            $paso  = 2;
        } else {
            // Incrementar intentos
            $_SESSION['reset_intentos_codigo'] = ($_SESSION['reset_intentos_codigo'] ?? 0) + 1;

            if ($_SESSION['reset_intentos_codigo'] > RESET_CODE_MAX_ATTEMPTS) {
                // Demasiados intentos: limpiar y volver al paso 1
                unset($_SESSION['reset_email'], $_SESSION['reset_step'], $_SESSION['reset_usuario'], $_SESSION['reset_intentos_codigo']);
                $error = 'Demasiados intentos fallidos. Solicita un nuevo código.';
                $paso  = 1;
            } else {
                $resultado = verificar_codigo_recuperacion($codigo, $_SESSION['reset_email']);

                if ($resultado['ok']) {
                    $_SESSION['reset_uid']  = $resultado['usuario_id'];
                    $_SESSION['reset_step'] = 3;
                    unset($_SESSION['reset_intentos_codigo']);
                    $paso = 3;
                } else {
                    $error = $resultado['mensaje'];
                    $paso  = 2;

                    $intentos_restantes = RESET_CODE_MAX_ATTEMPTS - $_SESSION['reset_intentos_codigo'];
                    if ($intentos_restantes > 0) {
                        $error .= ' (' . $intentos_restantes . ' intento' . ($intentos_restantes !== 1 ? 's' : '') . ' restante' . ($intentos_restantes !== 1 ? 's' : '') . ')';
                    }
                }
            }
        }
    }
}

// ---- Reenviar código ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reenviar']) && $_POST['reenviar'] === '1') {
    if (!verificarCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Token de seguridad inválido.';
        $paso  = 2;
    } elseif (!empty($_SESSION['reset_email']) && !empty($_SESSION['reset_usuario'])) {
        $pdo  = obtenerConexion();
        $stmt = $pdo->prepare(
            'SELECT usuario_id FROM usuario
              WHERE usuario_usuario = :usr AND usuario_email = :email AND usuario_activo = 1
              LIMIT 1'
        );
        $stmt->execute([':usr' => $_SESSION['reset_usuario'], ':email' => $_SESSION['reset_email']]);
        $fila = $stmt->fetch();

        if ($fila) {
            $resultado = generar_codigo_recuperacion((int) $fila['usuario_id'], $_SESSION['reset_email']);
            $_SESSION['reset_intentos_codigo'] = 0;
            $paso = 2;
            if ($resultado['ok']) {
                $info = 'Nuevo código enviado. Revisa tu correo.';
            } else {
                $error = $resultado['mensaje'];
            }
        } else {
            $paso = 1;
            $error = 'No se pudo reenviar el código. Inténtalo de nuevo.';
        }
    } else {
        $paso  = 1;
        $error = 'Sesión expirada. Vuelve a empezar.';
    }
}

// ---- PASO 3: Establecer nueva contraseña ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['paso']) && $_POST['paso'] === '3') {

    if (!verificarCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Token de seguridad inválido. Recarga la página.';
    } elseif (empty($_SESSION['reset_uid']) || empty($_SESSION['reset_step']) || $_SESSION['reset_step'] !== 3) {
        $error = 'Sesión expirada. Vuelve a empezar.';
        $paso  = 1;
    } else {
        $clave1 = $_POST['contrasena'] ?? '';
        $clave2 = $_POST['confirmar']  ?? '';

        if (strlen($clave1) < 7) {
            $error = 'La contraseña debe tener al menos 7 caracteres.';
            $paso  = 3;
        } elseif ($clave1 !== $clave2) {
            $error = 'Las contraseñas no coinciden.';
            $paso  = 3;
        } else {
            $hash = password_hash($clave1, PASSWORD_BCRYPT, ['cost' => 10]);
            $pdo  = obtenerConexion();
            $stmt = $pdo->prepare(
                'UPDATE usuario SET usuario_clave = :clave WHERE usuario_id = :id'
            );
            $stmt->execute([':clave' => $hash, ':id' => $_SESSION['reset_uid']]);

            // Limpiar toda la sesión de reset
            unset($_SESSION['reset_uid'], $_SESSION['reset_step'], $_SESSION['reset_email'],
                  $_SESSION['reset_usuario'], $_SESSION['reset_intentos_codigo']);

            $exito = 'Contraseña actualizada correctamente. Ya puedes iniciar sesión.';
            $paso  = 0; // Éxito
        }
    }
}

// Recuperar paso de sesión (si llega por GET después de un POST anterior)
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    if (!empty($_SESSION['reset_step']) && $_SESSION['reset_step'] === 2) {
        $paso = 2;
    } elseif (!empty($_SESSION['reset_step']) && $_SESSION['reset_step'] === 3) {
        $paso = 3;
    }
}

$csrfToken = generarCsrf();

// Título dinámico según el paso
$titulo_pagina = match($paso) {
    0 => '¡Contraseña actualizada!',
    2 => 'Verificar código',
    3 => 'Nueva contraseña',
    default => 'Recuperar contraseña',
};
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Recupera el acceso a tu cuenta de Farmacia.">
    <title><?= e($titulo_pagina) ?> · Farmacia</title>
    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer">
    <script>
        window.addEventListener('unhandledrejection', function(e) { if (e.reason && typeof e.reason === 'object') e.preventDefault(); });
        if ('serviceWorker' in navigator) navigator.serviceWorker.getRegistrations().then(r => r.forEach(s => s.unregister()));
    </script>
    <style>
        /* ═══════════════════════════════════════════════════
           FORGOT PASSWORD — Mismo diseño premium del login
           ═══════════════════════════════════════════════════ */
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

        body.forgot-v2 {
            min-height: 100dvh;
            display: flex;
            align-items: stretch;
            background: var(--fondo-pagina);
            font-family: var(--fuente-base);
            overflow: hidden;
        }

        /* ── Panel izquierdo (marca) ── */
        .fv2-brand {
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
        .fv2-brand::before {
            content: '';
            position: absolute;
            width: 500px; height: 500px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(245,196,0,.12) 0%, transparent 70%);
            top: -100px; right: -150px;
            pointer-events: none;
        }
        .fv2-brand::after {
            content: '';
            position: absolute;
            width: 300px; height: 300px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(16,185,129,.10) 0%, transparent 70%);
            bottom: -60px; left: -80px;
            pointer-events: none;
        }

        .fv2-cross {
            position: absolute;
            top: 2rem; right: 2rem;
            width: 60px; height: 60px;
            opacity: .06;
        }

        .fv2-brand__logo {
            width: 76px; height: 76px;
            border-radius: 50%;
            background: var(--fd-amarillo, #F5C400);
            display: flex; align-items: center; justify-content: center;
            margin-bottom: 1.5rem;
            box-shadow: 0 0 0 8px rgba(245,196,0,.15), 0 8px 32px rgba(245,196,0,.35);
            position: relative; z-index: 1;
        }
        .fv2-brand__logo img {
            width: 100%; height: 100%;
            object-fit: cover; border-radius: 50%;
        }
        .fv2-brand__name {
            font-family: var(--fuente-titulo);
            font-size: 2rem; font-weight: 900;
            color: var(--fd-amarillo, #F5C400);
            letter-spacing: -.5px; line-height: 1.1;
            position: relative; z-index: 1;
            text-align: center;
        }
        .fv2-brand__name span { color: #7AE3A0; }
        .fv2-brand__tagline {
            font-size: .9rem;
            color: rgba(255,255,255,.6);
            margin-top: .5rem; margin-bottom: 2.5rem;
            font-weight: 500;
            position: relative; z-index: 1;
            text-align: center;
        }

        .fv2-brand__features {
            list-style: none;
            position: relative; z-index: 1;
            width: 100%;
        }
        .fv2-brand__features li {
            display: flex; align-items: center; gap: .75rem;
            padding: .65rem .85rem; border-radius: .65rem;
            margin-bottom: .5rem;
            background: rgba(255,255,255,.06);
            color: rgba(255,255,255,.85);
            font-size: .82rem; font-weight: 500;
            border: 1px solid rgba(255,255,255,.07);
        }
        .fv2-brand__features li i {
            width: 32px; height: 32px; border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            flex-shrink: 0; font-size: .85rem;
        }
        .fv2-brand__features li:nth-child(1) i { background: rgba(245,196,0,.2); color: var(--fd-amarillo, #F5C400); }
        .fv2-brand__features li:nth-child(2) i { background: rgba(16,185,129,.2); color: #34d399; }
        .fv2-brand__features li:nth-child(3) i { background: rgba(99,102,241,.2); color: #a5b4fc; }
        .fv2-brand__footer {
            position: absolute; bottom: 1.5rem;
            font-size: .65rem; color: rgba(255,255,255,.25); z-index: 1;
        }

        /* ── Panel derecho (formulario) ── */
        .fv2-form-panel {
            flex: 1;
            display: flex; align-items: center; justify-content: center;
            padding: 2rem 1.5rem;
            background: var(--fondo-pagina);
            position: relative;
        }
        .fv2-form-panel::before {
            content: '';
            position: absolute; inset: 0;
            background:
                radial-gradient(ellipse at 80% 20%, rgba(30,58,138,.06) 0%, transparent 55%),
                radial-gradient(ellipse at 20% 90%, rgba(245,196,0,.05) 0%, transparent 50%);
            pointer-events: none;
        }

        .fv2-card {
            width: 100%; max-width: 420px;
            background: var(--fondo-tarjeta);
            border-radius: 1.5rem;
            box-shadow: 0 8px 40px rgba(15,30,78,.12), 0 2px 8px rgba(0,0,0,.05);
            padding: 2.5rem 2rem;
            position: relative; z-index: 1;
            border: 1px solid var(--borde-color);
            animation: fadeInUp .35s ease both;
        }
        .fv2-card::before {
            content: '';
            position: absolute; top: 0; left: 0; right: 0; height: 4px;
            background: linear-gradient(90deg, var(--fd-azul, #1E3A8A), var(--fd-verde, #16A34A), var(--fd-amarillo, #F5C400));
            border-radius: 1.5rem 1.5rem 0 0;
        }

        /* Steps indicator */
        .fv2-steps {
            display: flex; align-items: center; justify-content: center;
            gap: .5rem; margin-bottom: 1.75rem;
        }
        .fv2-step {
            width: 32px; height: 32px; border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-size: .75rem; font-weight: 800;
            font-family: var(--fuente-titulo);
            border: 2px solid var(--borde-color, #E2E8F0);
            color: var(--texto-placeholder, #94A3B8);
            background: var(--fondo-input, #F8FAFC);
            transition: all .3s;
        }
        .fv2-step--active {
            border-color: var(--fd-azul, #1E3A8A);
            background: var(--fd-azul, #1E3A8A);
            color: var(--fd-amarillo, #F5C400);
            box-shadow: 0 2px 8px rgba(30,58,138,.25);
        }
        .fv2-step--done {
            border-color: var(--fd-verde, #16A34A);
            background: var(--fd-verde, #16A34A);
            color: white;
        }
        .fv2-step-line {
            width: 32px; height: 2px;
            background: var(--borde-color, #E2E8F0);
            transition: background .3s;
        }
        .fv2-step-line--done { background: var(--fd-verde, #16A34A); }

        .fv2-icon {
            text-align: center;
            font-size: 2.75rem;
            margin-bottom: .75rem;
            line-height: 1;
        }

        .fv2-title {
            font-family: var(--fuente-titulo);
            font-size: 1.5rem; font-weight: 900;
            color: var(--fd-azul, #1E3A8A);
            text-align: center;
            margin-bottom: .35rem;
        }
        .fv2-subtitle {
            font-size: .85rem;
            color: var(--texto-secundario);
            text-align: center;
            margin-bottom: 1.5rem;
            font-weight: 500;
            line-height: 1.4;
        }

        /* Alertas */
        .fv2-alerta {
            display: flex; align-items: flex-start; gap: .6rem;
            padding: .75rem 1rem; border-radius: .75rem;
            font-size: .82rem; margin-bottom: 1.25rem;
            font-weight: 500; border: 1px solid transparent;
        }
        .fv2-alerta--error { background: #FEF2F2; color: #991B1B; border-color: #FECACA; }
        .fv2-alerta--exito { background: #F0FDF4; color: #15803D; border-color: #BBF7D0; }
        .fv2-alerta--info  { background: #EFF6FF; color: #1E3A8A; border-color: #BFDBFE; }

        /* Campos */
        .fv2-field { margin-bottom: 1.15rem; }
        .fv2-field label {
            display: block;
            font-size: .78rem; font-weight: 700;
            color: var(--fd-azul, #1E3A8A);
            margin-bottom: .4rem;
        }
        .fv2-field label .req { color: #DC2626; margin-left: 2px; }

        .fv2-input-wrap { position: relative; }
        .fv2-input-wrap i {
            position: absolute; left: .95rem; top: 50%;
            transform: translateY(-50%);
            color: var(--texto-placeholder);
            font-size: .82rem; pointer-events: none;
            transition: color .2s;
        }
        .fv2-input-wrap input {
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
        .fv2-input-wrap input::placeholder { color: var(--texto-placeholder); font-size: .82rem; }
        .fv2-input-wrap input:focus {
            border-color: var(--fd-azul, #1E3A8A);
            box-shadow: 0 0 0 4px rgba(30,58,138,.10);
            background: var(--fondo-tarjeta);
        }
        .fv2-input-wrap:focus-within i { color: var(--fd-azul, #1E3A8A); }

        /* Código inputs */
        .fv2-codigo {
            display: flex; justify-content: center;
            gap: 10px; margin: 1.5rem 0;
        }
        .fv2-codigo input {
            width: 50px; height: 58px;
            text-align: center;
            font-size: 1.6rem; font-weight: 800;
            font-family: var(--fuente-titulo);
            border: 2px solid var(--borde-color, #E2E8F0);
            border-radius: .75rem;
            outline: none;
            background: var(--fondo-input, #F8FAFC);
            color: var(--texto-principal, #1E293B);
            transition: all .2s;
        }
        .fv2-codigo input:focus {
            border-color: var(--fd-azul, #1E3A8A);
            box-shadow: 0 0 0 4px rgba(30,58,138,.12);
            background: var(--fondo-tarjeta, white);
        }
        .fv2-codigo input.filled {
            border-color: var(--fd-verde, #16A34A);
            background: #F0FDF4;
            color: #15803D;
        }

        /* Botón principal */
        .fv2-btn {
            display: flex; align-items: center; justify-content: center; gap: .6rem;
            width: 100%; padding: .85rem 1rem;
            background: linear-gradient(135deg, var(--fd-azul, #1E3A8A) 0%, #162D6B 100%);
            color: var(--fd-amarillo, #F5C400);
            font-family: var(--fuente-titulo);
            font-size: 1rem; font-weight: 800;
            border: none; border-radius: .85rem;
            cursor: pointer;
            box-shadow: 0 4px 0 #0a1535, 0 6px 20px rgba(30,58,138,.35);
            transition: transform .15s, box-shadow .15s;
            letter-spacing: .2px;
        }
        .fv2-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 0 #0a1535, 0 10px 28px rgba(30,58,138,.4);
        }
        .fv2-btn:active {
            transform: translateY(2px);
            box-shadow: 0 2px 0 #0a1535, 0 2px 8px rgba(30,58,138,.2);
        }

        .fv2-btn--success {
            background: linear-gradient(135deg, #15803D 0%, #166534 100%);
            color: white;
            box-shadow: 0 4px 0 #14532d, 0 6px 20px rgba(22,101,52,.35);
        }
        .fv2-btn--success:hover {
            box-shadow: 0 6px 0 #14532d, 0 10px 28px rgba(22,101,52,.4);
        }

        /* Reenviar */
        .fv2-reenviar {
            text-align: center; margin-top: 1.25rem;
            font-size: .82rem; color: var(--texto-secundario);
        }
        .fv2-reenviar button {
            background: none; border: none;
            color: var(--fd-azul, #1E3A8A);
            font-weight: 700; cursor: pointer;
            text-decoration: underline; font-size: .82rem;
            transition: color .2s;
        }
        .fv2-reenviar button:hover { color: var(--fd-verde, #16A34A); }

        /* Footer links */
        .fv2-footer {
            text-align: center; margin-top: 1.5rem;
        }
        .fv2-footer a {
            font-size: .82rem; color: var(--texto-secundario);
            text-decoration: none; font-weight: 600;
            transition: color .2s;
        }
        .fv2-footer a:hover { color: var(--fd-azul, #1E3A8A); }

        /* Divider */
        .fv2-divider {
            display: flex; align-items: center; gap: .75rem;
            margin: 1.25rem 0;
            color: var(--texto-placeholder); font-size: .78rem;
        }
        .fv2-divider::before, .fv2-divider::after {
            content: ''; flex: 1; height: 1px;
            background: var(--borde-color);
        }

        /* Responsive */
        @media (max-width: 768px) {
            body.forgot-v2 { flex-direction: column; overflow-y: auto; }
            .fv2-brand {
                flex: 0 0 auto;
                padding: 2rem 1.5rem 1.5rem;
                min-height: unset;
            }
            .fv2-brand__name { font-size: 1.5rem; }
            .fv2-brand__features { display: none; }
            .fv2-brand__tagline { margin-bottom: 0; }
            .fv2-brand__footer { display: none; }
            .fv2-form-panel { padding: 1.5rem 1rem; }
            .fv2-card { padding: 1.75rem 1.25rem; }
            .fv2-codigo input { width: 44px; height: 52px; font-size: 1.3rem; }
        }

        @keyframes fadeInUp {
            from { opacity: 0; transform: translateY(16px); }
            to   { opacity: 1; transform: translateY(0); }
        }
        @keyframes pulse { 0%,100% { transform: scale(1); } 50% { transform: scale(1.05); } }
    </style>
</head>
<body class="forgot-v2">

<!-- ── Panel izquierdo: MARCA ── -->
<div class="fv2-brand">
    <svg class="fv2-cross" xmlns="http://www.w3.org/2000/svg" fill="white" viewBox="0 0 16 16">
        <path d="M6 0a2 2 0 0 0-2 2v2H2a2 2 0 0 0-2 2v4a2 2 0 0 0 2 2h2v2a2 2 0 0 0 2 2h4a2 2 0 0 0 2-2v-2h2a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2h-2V2a2 2 0 0 0-2-2z"/>
    </svg>

    <div class="fv2-brand__name">Farmacia</div>
    <div class="fv2-brand__tagline">Medicamentos al mejor precio</div>

    <ul class="fv2-brand__features">
        <li>
            <i class="fas fa-envelope-circle-check"></i>
            Verificación segura por correo electrónico
        </li>
        <li>
            <i class="fas fa-shield-halved"></i>
            Código de 6 dígitos con expiración automática
        </li>
        <li>
            <i class="fas fa-lock"></i>
            Tu contraseña se almacena cifrada
        </li>
    </ul>

    <div class="fv2-brand__footer">© <?= date('Y') ?> Farmacia</div>
</div>

<!-- ── Panel derecho: FORMULARIO ── -->
<div class="fv2-form-panel">
    <div class="fv2-card">

        <!-- Indicador de pasos -->
        <?php if ($paso >= 1 && $paso <= 3): ?>
        <div class="fv2-steps">
            <div class="fv2-step <?= $paso === 1 ? 'fv2-step--active' : ($paso > 1 ? 'fv2-step--done' : '') ?>">
                <?= $paso > 1 ? '<i class="fas fa-check" style="font-size:.65rem"></i>' : '1' ?>
            </div>
            <div class="fv2-step-line <?= $paso > 1 ? 'fv2-step-line--done' : '' ?>"></div>
            <div class="fv2-step <?= $paso === 2 ? 'fv2-step--active' : ($paso > 2 ? 'fv2-step--done' : '') ?>">
                <?= $paso > 2 ? '<i class="fas fa-check" style="font-size:.65rem"></i>' : '2' ?>
            </div>
            <div class="fv2-step-line <?= $paso > 2 ? 'fv2-step-line--done' : '' ?>"></div>
            <div class="fv2-step <?= $paso === 3 ? 'fv2-step--active' : '' ?>">3</div>
        </div>
        <?php endif; ?>

        <?php if ($paso === 0): ?>
            <!-- ✅ ÉXITO FINAL -->
            <div style="text-align:center;padding:.5rem 0">
                <div class="fv2-icon" style="font-size:3.5rem;animation:pulse .6s ease">🎉</div>
                <h1 class="fv2-title" style="color:#15803D">¡Contraseña actualizada!</h1>
                <p class="fv2-subtitle"><?= e($exito) ?></p>
                <a href="login.php" class="fv2-btn fv2-btn--success" style="text-decoration:none;margin-top:1rem">
                    <i class="fas fa-sign-in-alt"></i> Ir al inicio de sesión
                </a>
            </div>

        <?php elseif ($paso === 3): ?>
            <!-- PASO 3: Nueva contraseña -->
            <div class="fv2-icon">🔐</div>
            <h1 class="fv2-title">Nueva contraseña</h1>
            <p class="fv2-subtitle">Elige una contraseña segura para tu cuenta</p>

            <?php if ($error): ?>
                <div class="fv2-alerta fv2-alerta--error">
                    <i class="fas fa-exclamation-circle" style="margin-top:1px"></i>
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>

            <form action="forgot_password.php" method="POST" novalidate>
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="paso" value="3">

                <div class="fv2-field">
                    <label for="contrasena">Nueva contraseña <span class="req">*</span></label>
                    <div class="fv2-input-wrap">
                        <i class="fas fa-lock"></i>
                        <input type="password" id="contrasena" name="contrasena"
                               placeholder="Mínimo 7 caracteres"
                               autocomplete="new-password"
                               minlength="7" required autofocus>
                    </div>
                </div>

                <div class="fv2-field">
                    <label for="confirmar">Confirmar contraseña <span class="req">*</span></label>
                    <div class="fv2-input-wrap">
                        <i class="fas fa-lock"></i>
                        <input type="password" id="confirmar" name="confirmar"
                               placeholder="Repite la contraseña"
                               autocomplete="new-password" required>
                    </div>
                </div>

                <button type="submit" class="fv2-btn" id="btn-nueva-clave">
                    <i class="fas fa-save"></i> Guardar contraseña
                </button>
            </form>

            <div class="fv2-footer">
                <a href="forgot_password.php?cancelar=1"><i class="fas fa-arrow-left me-1"></i> Cancelar y volver a empezar</a>
            </div>

        <?php elseif ($paso === 2): ?>
            <!-- PASO 2: Ingresar código del correo -->
            <div class="fv2-icon">📧</div>
            <h1 class="fv2-title">Verificar código</h1>
            <p class="fv2-subtitle">Ingresa el código de <strong><?= RESET_CODE_LENGTH ?> dígitos</strong> que enviamos a tu correo</p>

            <?php if ($info): ?>
                <div class="fv2-alerta fv2-alerta--info">
                    <i class="fas fa-envelope" style="margin-top:1px"></i>
                    <span><?= e($info) ?></span>
                </div>
            <?php endif; ?>

            <?php if ($error): ?>
                <div class="fv2-alerta fv2-alerta--error">
                    <i class="fas fa-exclamation-circle" style="margin-top:1px"></i>
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>

            <form action="forgot_password.php" method="POST" novalidate id="form-codigo">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="paso" value="2">
                <input type="hidden" name="codigo" id="codigo-hidden" value="">

                <div class="fv2-codigo" id="codigo-boxes">
                    <?php for ($i = 0; $i < RESET_CODE_LENGTH; $i++): ?>
                        <input type="text"
                               inputmode="numeric"
                               pattern="\d"
                               maxlength="1"
                               class="codigo-digit"
                               data-idx="<?= $i ?>"
                               autocomplete="off"
                               <?= $i === 0 ? 'autofocus' : '' ?>
                               required>
                    <?php endfor; ?>
                </div>

                <button type="submit" class="fv2-btn" id="btn-verificar-codigo">
                    <i class="fas fa-check-circle"></i> Verificar código
                </button>
            </form>

            <div class="fv2-reenviar">
                ¿No recibiste el código?
                <form action="forgot_password.php" method="POST" style="display:inline">
                    <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                    <input type="hidden" name="reenviar" value="1">
                    <button type="submit">Reenviar código</button>
                </form>
            </div>

            <div class="fv2-footer">
                <a href="forgot_password.php?cancelar=1"><i class="fas fa-arrow-left me-1"></i> Volver a empezar</a>
            </div>

            <script>
            (function() {
                const digits = document.querySelectorAll('.codigo-digit');
                const hidden = document.getElementById('codigo-hidden');
                const form   = document.getElementById('form-codigo');

                function updateHidden() {
                    let code = '';
                    digits.forEach(d => { code += d.value; });
                    hidden.value = code;
                }

                digits.forEach((input, idx) => {
                    input.addEventListener('input', function() {
                        const v = this.value.replace(/\D/g, '');
                        this.value = v.charAt(0) || '';
                        if (this.value) {
                            this.classList.add('filled');
                            if (idx < digits.length - 1) digits[idx + 1].focus();
                        } else {
                            this.classList.remove('filled');
                        }
                        updateHidden();

                        let all = true;
                        digits.forEach(d => { if (!d.value) all = false; });
                        if (all) {
                            updateHidden();
                            form.requestSubmit ? form.requestSubmit() : form.submit();
                        }
                    });

                    input.addEventListener('keydown', function(e) {
                        if (e.key === 'Backspace' && !this.value && idx > 0) {
                            digits[idx - 1].focus();
                            digits[idx - 1].value = '';
                            digits[idx - 1].classList.remove('filled');
                            updateHidden();
                        }
                    });

                    input.addEventListener('paste', function(e) {
                        e.preventDefault();
                        const pasted = (e.clipboardData.getData('text') || '').replace(/\D/g, '');
                        pasted.split('').forEach((ch, i) => {
                            if (digits[i]) {
                                digits[i].value = ch;
                                digits[i].classList.add('filled');
                            }
                        });
                        updateHidden();
                        const last = Math.min(pasted.length, digits.length) - 1;
                        if (last >= 0) digits[last].focus();
                        if (pasted.length >= digits.length) {
                            form.requestSubmit ? form.requestSubmit() : form.submit();
                        }
                    });

                    input.addEventListener('focus', function() { this.select(); });
                });
            })();
            </script>

        <?php else: ?>
            <!-- PASO 1: Verificar identidad -->
            <div class="fv2-icon">🔑</div>
            <h1 class="fv2-title">¿Olvidaste tu contraseña?</h1>
            <p class="fv2-subtitle">Ingresa tu usuario y correo electrónico.<br>Te enviaremos un código de verificación.</p>

            <?php if ($error): ?>
                <div class="fv2-alerta fv2-alerta--error">
                    <i class="fas fa-exclamation-circle" style="margin-top:1px"></i>
                    <span><?= e($error) ?></span>
                </div>
            <?php endif; ?>

            <form action="forgot_password.php" method="POST" novalidate id="form-paso1">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="paso" value="1">

                <div class="fv2-field">
                    <label for="usuario">Nombre de usuario <span class="req">*</span></label>
                    <div class="fv2-input-wrap">
                        <i class="fas fa-user"></i>
                        <input type="text" id="usuario" name="usuario"
                               placeholder="Tu nombre de usuario"
                               autocomplete="username"
                               required autofocus maxlength="60">
                    </div>
                </div>

                <div class="fv2-field">
                    <label for="email">Correo electrónico <span class="req">*</span></label>
                    <div class="fv2-input-wrap">
                        <i class="fas fa-envelope"></i>
                        <input type="email" id="email" name="email"
                               placeholder="El correo registrado en tu cuenta"
                               autocomplete="email"
                               required maxlength="100">
                    </div>
                </div>

                <button type="submit" class="fv2-btn" id="btn-verificar">
                    <i class="fas fa-paper-plane"></i> Enviar código de verificación
                </button>
            </form>

            <div class="fv2-divider">o bien</div>

            <div class="fv2-footer" style="margin-top:0">
                <a href="login.php"><i class="fas fa-arrow-left me-1"></i> Volver al inicio de sesión</a>
            </div>

        <?php endif; ?>

    </div>
</div>

<script>
(function() {
    // Deshabilitar botón al enviar para evitar doble click
    document.querySelectorAll('form').forEach(function(f) {
        f.addEventListener('submit', function() {
            var btn = f.querySelector('button[type="submit"]');
            if (btn && !btn.disabled) {
                btn.disabled = true;
                var orig = btn.innerHTML;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Procesando…';
                setTimeout(function() { btn.disabled = false; btn.innerHTML = orig; }, 8000);
            }
        });
    });
})();
</script>

</body>
</html>

