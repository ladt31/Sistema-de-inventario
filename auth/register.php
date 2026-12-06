<?php
// ============================================================
// register.php — Farmacia
// Registro de nuevos usuarios (público)
// ============================================================

require_once __DIR__ . '/../config/auth.php';

// Si ya está autenticado, redirigir al dashboard
if (estaAutenticado()) {
    header('Location: index.php');
    exit;
}

$error   = '';
$campos  = [
    'nombre'   => '',
    'apellido' => '',
    'email'    => '',
    'usuario'  => '',
];

// Procesar el formulario cuando se envía
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Verificar token CSRF
    if (!verificarCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Token de seguridad inválido. Recarga la página e inténtalo de nuevo.';
    } else {
        // Guardar valores para repoblar el formulario
        $campos['nombre']   = trim($_POST['nombre']   ?? '');
        $campos['apellido'] = trim($_POST['apellido'] ?? '');
        $campos['email']    = trim($_POST['email']    ?? '');
        $campos['usuario']  = trim($_POST['usuario']  ?? '');

        $resultado = registrarUsuario([
            'nombre'     => $campos['nombre'],
            'apellido'   => $campos['apellido'],
            'email'      => $campos['email'],
            'usuario'    => $campos['usuario'],
            'contrasena' => $_POST['contrasena'] ?? '',
            'confirmar'  => $_POST['confirmar']  ?? '',
            'rol'        => 'visitante', // El admin asigna el rol después
        ]);

        if ($resultado['ok']) {
            // Auto-login: iniciamos sesión con las credenciales recién creadas
            iniciarSesion($campos['usuario'], $_POST['contrasena'] ?? '');
            header('Location: index.php');
            exit;
        } else {
            $error = $resultado['mensaje'];
        }
    }
}

$csrfToken = generarCsrf();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Crea tu cuenta en Farmacia — Medicamentos al mejor precio.">
    <title>Crear cuenta · Farmacia</title>
    <link rel="stylesheet" href="css/style.css">
    <!-- Font Awesome (iconos) -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" crossorigin="anonymous" referrerpolicy="no-referrer">
    <script>document.documentElement.style.overflow='hidden'</script>
    <!-- Limpiar Service Workers residuales de versiones anteriores -->
    <script>
        if ('serviceWorker' in navigator) {
            navigator.serviceWorker.getRegistrations().then(regs => {
                regs.forEach(r => r.unregister());
            });
        }
    </script>
</head>
<body class="pagina-auth">

<main class="contenedor-auth contenedor-auth--wide">

    <!-- MARCA -->
    <div class="marca">
        <div class="marca__nombre">Farmacia</div>
        <div class="marca__slogan">Medicamentos al mejor precio 💊</div>
    </div>

    <!-- TARJETA DE REGISTRO -->
    <div class="tarjeta">
        <h1 class="tarjeta__titulo">Crear cuenta</h1>
        <p class="tarjeta__subtitulo">Completa el formulario para registrarte en el sistema</p>

        <!-- Mensaje de error (servidor o validación del navegador) -->
        <div class="alerta alerta--error" role="alert" id="error-registro"<?= $error ? '' : ' style="display:none"' ?>>
            <?= $error ? '⚠️ ' . e($error) : '' ?>
        </div>

        <!-- Formulario -->
        <form action="register.php" method="POST" novalidate id="form-registro">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

            <!-- Nombre y Apellido -->
            <div class="fila-campos">
                <div class="grupo-campo">
                    <label for="nombre">Nombre <span class="requerido">*</span></label>
                    <input
                        type="text"
                        id="nombre"
                        name="nombre"
                        value="<?= e($campos['nombre']) ?>"
                        placeholder="Juan"
                        autocomplete="given-name"
                        pattern="[a-zA-ZáéíóúÁÉÍÓÚñÑ ]{3,40}"
                        required
                        autofocus
                    >
                </div>
                <div class="grupo-campo">
                    <label for="apellido">Apellido <span class="requerido">*</span></label>
                    <input
                        type="text"
                        id="apellido"
                        name="apellido"
                        value="<?= e($campos['apellido']) ?>"
                        placeholder="Pérez"
                        autocomplete="family-name"
                        pattern="[a-zA-ZáéíóúÁÉÍÓÚñÑ ]{3,40}"
                        required
                    >
                </div>
            </div>

            <div class="grupo-campo">
                <label for="email">
                    Correo electrónico
                    <span style="font-weight:400;color:var(--texto-secundario);font-size:.8rem">(opcional)</span>
                </label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    value="<?= e($campos['email']) ?>"
                    placeholder="correo@ejemplo.com"
                    autocomplete="email"
                    data-validar="correo"
                >
            </div>

            <div class="grupo-campo">
                <label for="usuario">Nombre de usuario <span class="requerido">*</span></label>
                <input
                    type="text"
                    id="usuario"
                    name="usuario"
                    value="<?= e($campos['usuario']) ?>"
                    placeholder="juanperez123"
                    autocomplete="username"
                    pattern="[a-zA-Z0-9_.]{4,20}"
                    minlength="4"
                    maxlength="20"
                    required
                    data-validar="usuario"
                >
            </div>

            <!-- Contraseñas -->
            <div class="fila-campos">
                <div class="grupo-campo">
                    <label for="contrasena">Contraseña <span class="requerido">*</span></label>
                    <input
                        type="password"
                        id="contrasena"
                        name="contrasena"
                        placeholder="Mín. 7 caracteres"
                        autocomplete="new-password"
                        minlength="7"
                        required
                    >
                </div>
                <div class="grupo-campo">
                    <label for="confirmar">Confirmar <span class="requerido">*</span></label>
                    <input
                        type="password"
                        id="confirmar"
                        name="confirmar"
                        placeholder="Repite la clave"
                        autocomplete="new-password"
                        required
                    >
                </div>
            </div>

            <button type="submit" class="btn btn--primario" id="btn-registro">
                Crear cuenta
            </button>
        </form>

        <div class="pie-form">
            ¿Ya tienes cuenta? <a href="login.php">Inicia sesión</a>
        </div>

    </div>

</main>

<!-- Validación en vivo: usuario y correo disponibles -->
<script src="js/validacion_ajax.js"></script>

<!-- Validación al enviar: avisa campo por campo si falta algo -->
<script>
(function () {
    const form     = document.getElementById('form-registro');
    const errorBox = document.getElementById('error-registro');
    if (!form || !errorBox) return;

    const LETRAS = /^[a-zA-ZáéíóúÁÉÍÓÚñÑ ]{3,40}$/;
    const reglas = [
        { id: 'nombre',     nombre: 'el nombre',          ok: v => LETRAS.test(v) },
        { id: 'apellido',   nombre: 'el apellido',        ok: v => LETRAS.test(v) },
        { id: 'email',      nombre: 'el correo',          opcional: true,
          ok: v => /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v) },
        { id: 'usuario',    nombre: 'el nombre de usuario (4-20 caracteres: letras, números, punto o guión bajo)',
          ok: v => /^[a-zA-Z0-9_.]{4,20}$/.test(v) },
        { id: 'contrasena', nombre: 'la contraseña (mínimo 7 caracteres)',
          ok: v => v.length >= 7 && v.length <= 72 },
        { id: 'confirmar',  nombre: 'confirmar la contraseña',
          ok: (v, f) => v !== '' && v === f.contrasena.value,
          mensaje: 'Las contraseñas no coinciden. Escríbela igual en ambos campos.' },
    ];

    form.addEventListener('submit', function (e) {
        const faltan = [];
        for (const r of reglas) {
            const campo = document.getElementById(r.id);
            if (!campo) continue;
            const v = campo.value.trim();
            if (v === '' && !r.opcional) {
                faltan.push({ texto: 'Falta ' + r.nombre + '.', campo: campo });
            } else if (v !== '' && !r.ok(v, form)) {
                faltan.push({ texto: r.mensaje || ('Revisa ' + r.nombre + '.'), campo: campo });
            }
        }
        if (faltan.length) {
            e.preventDefault();
            errorBox.innerHTML = '⚠️ ' + faltan.map(function (f) { return f.texto; }).join('<br>');
            errorBox.style.display = '';
            faltan[0].campo.focus();
        }
    });
})();
</script>
</body>
</html>
