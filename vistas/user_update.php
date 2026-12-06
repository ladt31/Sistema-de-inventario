<?php
// ============================================================
// vistas/user_update.php — Bootstrap 5
// ============================================================

if (!puede_gestionar_usuarios()) {
    echo '<div class="alert alert-danger"><strong>¡Acceso denegado!</strong> No tienes permisos.</div>';
    return;
}

$user_id  = isset($_GET['user_id_up']) ? (int)$_GET['user_id_up'] : 0;
$es_nuevo = ($user_id === 0);
$datos    = [];
$error    = '';
$exito    = '';

$pdo = conexion();

if (!empty($_GET['save_ok']))    $exito = htmlspecialchars($_GET['save_ok']);
if (!empty($_GET['save_error'])) {
    $error = match($_GET['save_error']) {
        'permisos' => 'No tienes permisos para editar usuarios.',
        'sin_id'   => 'No se especificó un usuario válido.',
        default    => 'Ocurrió un error al guardar los cambios.',
    };
}

// ---- MODO EDICIÓN: cargar datos ----
if (!$es_nuevo) {
    $stmt = $pdo->prepare(
        'SELECT u.*, r.rol_administrador, r.rol_visitante, r.rol_agregador
         FROM usuario u LEFT JOIN roles r ON u.rol_id = r.rol_id
         WHERE u.usuario_id = :id LIMIT 1'
    );
    $stmt->execute([':id' => $user_id]);
    $datos = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$datos) {
        echo '<div class="alert alert-warning">Usuario no encontrado.</div>';
        $pdo = null; return;
    }

    // v18: si venimos de un guardado fallido, lo escrito repuebla el formulario
    if (!empty($_SESSION['user_form_datos']) && is_array($_SESSION['user_form_datos'])) {
        foreach (['usuario_nombre', 'usuario_apellido', 'usuario_usuario', 'usuario_email', 'rol_usuario'] as $campo) {
            if (isset($_SESSION['user_form_datos'][$campo])) {
                $datos[$campo] = $_SESSION['user_form_datos'][$campo];
            }
        }
        unset($_SESSION['user_form_datos']);
    }

    $rol_actual = '';
    if ($datos['rol_administrador']) $rol_actual = 'administrador';
    elseif ($datos['rol_agregador']) $rol_actual = 'agregador';
    elseif ($datos['rol_visitante']) $rol_actual = 'visitante';

    // Jerarquía de administradores: la cuenta del Administrador Principal
    // solo la puede editar ella misma.
    $es_principal_fila = cuenta_es_admin_principal($datos);
    if ($es_principal_fila && !es_admin_principal()) {
        $pdo = null;
        echo '<div class="alert alert-danger"><strong>¡Acceso denegado!</strong>
              Solo el Administrador Principal puede modificar su propia cuenta.</div>';
        return;
    }
}

// ---- MODO CREACIÓN: procesar POST ----
if ($es_nuevo && $_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verificarCsrf($_POST['csrf_token'] ?? '')) {
        $error = 'Token de seguridad inválido. Recarga la página.';
    } else {
        $nombre      = limpiar_cadena($_POST['usuario_nombre']   ?? '');
        $apellido    = limpiar_cadena($_POST['usuario_apellido'] ?? '');
        $usuario     = limpiar_cadena($_POST['usuario_usuario']  ?? '');
        $email       = limpiar_cadena($_POST['usuario_email']    ?? '');
        $clave_1     = $_POST['usuario_clave_1'] ?? '';
        $clave_2     = $_POST['usuario_clave_2'] ?? '';
        $rol_usuario = limpiar_cadena($_POST['rol_usuario']      ?? '');
        $roles_validos = ['administrador', 'visitante', 'agregador'];

        if ($nombre === '' || $apellido === '' || $usuario === '' || $clave_1 === '' || $clave_2 === '') {
            $error = '¡No has llenado todos los campos obligatorios!';
        } elseif (empty($rol_usuario)) {
            $error = 'Debes seleccionar un rol para el usuario.';
        } elseif (!in_array($rol_usuario, $roles_validos)) {
            $error = 'El rol seleccionado no es válido.';
        } elseif ($rol_usuario === 'administrador' && !es_admin_principal()) {
            $error = 'Solo el Administrador Principal puede crear usuarios con rol de Administrador.';
        } elseif (verificar_datos('[a-zA-ZáéíóúÁÉÍÓÚñÑ ]{3,40}', $nombre)) {
            $error = 'El Nombre no coincide con el formato solicitado (letras, 3-40 caracteres).';
        } elseif (verificar_datos('[a-zA-ZáéíóúÁÉÍÓÚñÑ ]{3,40}', $apellido)) {
            $error = 'El Apellido no coincide con el formato solicitado (letras, 3-40 caracteres).';
        } elseif (verificar_datos('[a-zA-Z0-9_.]{4,20}', $usuario)) {
            $error = 'El Usuario debe tener 4-20 caracteres (letras, números, punto o guión bajo).';
        } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'El Email ingresado no es válido.';
        } elseif (verificar_datos('[a-zA-Z0-9$@.\-]{7,100}', $clave_1) ||
                  verificar_datos('[a-zA-Z0-9$@.\-]{7,100}', $clave_2)) {
            $error = 'La contraseña no cumple el formato (mínimo 7 caracteres).';
        } elseif ($clave_1 !== $clave_2) {
            $error = 'Las contraseñas que ingresaste no coinciden.';
        } else {
            $dup_u = $pdo->query("SELECT usuario_usuario FROM usuario WHERE usuario_usuario = " . $pdo->quote($usuario));
            if ($dup_u->rowCount() > 0) {
                $error = 'El Usuario ya está registrado, elige otro.';
            } elseif ($email !== '') {
                $dup_e = $pdo->query("SELECT usuario_email FROM usuario WHERE usuario_email = " . $pdo->quote($email));
                if ($dup_e->rowCount() > 0) $error = 'El Correo ya está registrado, elige otro.';
            }

            if ($error === '') {
                $hash  = password_hash($clave_1, PASSWORD_BCRYPT, ['cost' => 10]);
                $ra    = ($rol_usuario === 'administrador') ? 1 : 0;
                $rv    = ($rol_usuario === 'visitante')     ? 1 : 0;
                $rg    = ($rol_usuario === 'agregador')     ? 1 : 0;

                $pdo->beginTransaction();
                try {
                    $s = $pdo->prepare('INSERT INTO roles (rol_administrador,rol_visitante,rol_agregador) VALUES (:a,:v,:g)');
                    $s->execute([':a'=>$ra,':v'=>$rv,':g'=>$rg]);
                    $rid = $pdo->lastInsertId();

                    $s = $pdo->prepare('INSERT INTO usuario (usuario_nombre,usuario_apellido,usuario_usuario,usuario_clave,usuario_email,rol_id,usuario_activo) VALUES (:n,:ap,:u,:c,:e,:r,1)');
                    $s->execute([':n'=>$nombre,':ap'=>$apellido,':u'=>$usuario,':c'=>$hash,':e'=>$email,':r'=>$rid]);

                    $pdo->commit();
                    $nombre_rol_creado = match($rol_usuario) {
                        'administrador' => 'Administrador',
                        'agregador'     => 'Agregador',
                        default         => 'Vendedor',
                    };
                    $exito = 'Usuario registrado con éxito con el rol de <strong>' . $nombre_rol_creado . '</strong>.';
                    $datos = [];
                } catch (PDOException $ex) {
                    $pdo->rollBack();
                    $error = 'No se pudo registrar: ' . $ex->getMessage();
                }
            }
        }
    }
}

$pdo       = null;
$csrfToken = generarCsrf();
$titulo    = $es_nuevo ? 'Nuevo Usuario' : 'Editar Usuario';

// Jerarquía: solo el Administrador Principal reparte el rol de administrador
$puede_asignar_admin = es_admin_principal();
$objetivo_ya_admin   = !empty($datos['rol_administrador']);
$rol_bloqueado       = !$es_nuevo && !$puede_asignar_admin;

if (!$es_nuevo && !isset($rol_actual)) {
    $rol_actual = '';
    if (!empty($datos['rol_administrador'])) $rol_actual = 'administrador';
    elseif (!empty($datos['rol_agregador'])) $rol_actual = 'agregador';
    elseif (!empty($datos['rol_visitante'])) $rol_actual = 'visitante';
}
?>

<div class="row justify-content-center">
<div class="col-12 col-lg-8 col-xl-7">

    <!-- Volver -->
    <div class="mb-3 pt-2">
        <a href="index.php?vista=user_list&pagina=1" class="btn fd-btn-outline btn-sm">
            ← Volver al listado
        </a>
    </div>

    <!-- Tarjeta del formulario -->
    <div class="fd-form-card">
        <div class="fd-form-card__header">
            <h1 class="fd-form-card__title"><?= e($titulo) ?></h1>
            <p class="fd-form-card__subtitle">
                <?= $es_nuevo ? 'Completa los datos para crear una nueva cuenta' : 'Modifica los datos del usuario seleccionado' ?>
            </p>
        </div>
        <div class="fd-form-card__body">

            <?= render_flash() ?>

            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <strong>¡Error!</strong> <?= $error ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <?php if ($exito): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <strong>¡Listo!</strong> <?= $exito ?>
                    <?php if ($es_nuevo): ?>
                        <br><a href="index.php?vista=user_list&pagina=1" class="alert-link">← Ver listado</a>
                    <?php endif; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

            <form method="POST"
                  action="<?= $es_nuevo ? 'index.php?vista=user_update' : 'php/user_save.php' ?>"
                  novalidate>

                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <?php if (!$es_nuevo): ?>
                    <input type="hidden" name="usuario_id" value="<?= e((string)$user_id) ?>">
                <?php endif; ?>

                <!-- Nombre y Apellido -->
                <div class="row g-3 mb-3">
                    <div class="col-12 col-sm-6">
                        <label class="form-label fw-semibold">Nombre <span class="text-danger">*</span></label>
                        <input class="form-control" type="text" name="usuario_nombre"
                               value="<?= e($datos['usuario_nombre'] ?? '') ?>"
                               placeholder="Ej: Juan"
                               pattern="[a-zA-ZáéíóúÁÉÍÓÚñÑ ]{3,40}"
                               title="Solo letras, 3 a 40 caracteres" required>
                    </div>
                    <div class="col-12 col-sm-6">
                        <label class="form-label fw-semibold">Apellido <span class="text-danger">*</span></label>
                        <input class="form-control" type="text" name="usuario_apellido"
                               value="<?= e($datos['usuario_apellido'] ?? '') ?>"
                               placeholder="Ej: Pérez"
                               pattern="[a-zA-ZáéíóúÁÉÍÓÚñÑ ]{3,40}"
                               title="Solo letras, 3 a 40 caracteres" required>
                    </div>
                </div>

                <!-- Usuario -->
                <div class="mb-3">
                    <label class="form-label fw-semibold">Usuario <span class="text-danger">*</span></label>
                    <input class="form-control" type="text" name="usuario_usuario"
                           value="<?= e($datos['usuario_usuario'] ?? '') ?>"
                           placeholder="Ej: juanperez o juan_perez"
                           pattern="[a-zA-Z0-9_.]{4,20}" autocomplete="off"
                           data-validar="usuario" data-validar-param-excluir="<?= (int) $user_id ?>"
                           title="4-20 caracteres: letras, números, punto o guión bajo" required>
                    <div class="form-text">Letras, números, punto o guión bajo. 4–20 caracteres.</div>
                </div>

                <!-- Email -->
                <div class="mb-3">
                    <label class="form-label fw-semibold">
                        Correo electrónico <span class="text-muted fw-normal small">(opcional)</span>
                    </label>
                    <input class="form-control" type="email" name="usuario_email"
                           value="<?= e($datos['usuario_email'] ?? '') ?>"
                           placeholder="correo@ejemplo.com" autocomplete="off"
                           data-validar="correo" data-validar-param-excluir="<?= (int) $user_id ?>">
                </div>

                <!-- Contraseñas -->
                <div class="row g-3 mb-3">
                    <div class="col-12 col-sm-6">
                        <label class="form-label fw-semibold">
                            Contraseña
                            <?php if ($es_nuevo): ?>
                                <span class="text-danger">*</span>
                            <?php else: ?>
                                <span class="text-muted fw-normal small">(dejar en blanco para no cambiar)</span>
                            <?php endif; ?>
                        </label>
                        <input class="form-control" type="password" name="usuario_clave_1"
                               placeholder="Mínimo 7 caracteres"
                               pattern="[a-zA-Z0-9$@.\-]{7,100}"
                               <?= $es_nuevo ? 'required' : '' ?>>
                    </div>
                    <div class="col-12 col-sm-6">
                        <label class="form-label fw-semibold">
                            Confirmar contraseña
                            <?= $es_nuevo ? '<span class="text-danger">*</span>' : '' ?>
                        </label>
                        <input class="form-control" type="password" name="usuario_clave_2"
                               placeholder="Repite la contraseña"
                               <?= $es_nuevo ? 'required' : '' ?>>
                    </div>
                </div>

                <!-- Rol -->
                <div class="mb-4">
                    <label class="form-label fw-semibold">Rol <span class="text-danger">*</span></label>
                    <?php $admin_deshabilitado = !$puede_asignar_admin && !$objetivo_ya_admin; ?>
                    <?php if ($rol_bloqueado): ?>
                        <div class="alert alert-warning py-2 px-3 mt-2 mb-2" style="font-size:.85rem">
                            <i class="fas fa-lock me-1"></i>
                            Solo el <strong>Administrador Principal</strong> puede asignar o quitar el rol de
                            Administrador. Los demás roles sí los puedes cambiar.
                        </div>
                    <?php endif; ?>
                    <div class="d-flex gap-3 flex-wrap mt-1">

                        <label class="fd-rol-option<?= $admin_deshabilitado ? ' opacity-50' : '' ?>"
                               title="<?= $admin_deshabilitado ? 'Solo el Administrador Principal puede asignar este rol' : '' ?>">
                            <input type="radio" name="rol_usuario" value="administrador"
                                <?= (($rol_actual ?? '') === 'administrador') ? 'checked' : '' ?>
                                <?= $admin_deshabilitado ? 'disabled' : '' ?>>
                            <span class="fd-rol fd-rol--admin">Admin</span>
                            <small class="d-block text-muted mt-1">Acceso completo</small>
                        </label>

                        <label class="fd-rol-option">
                            <input type="radio" name="rol_usuario" value="agregador"
                                <?= (($rol_actual ?? '') === 'agregador') ? 'checked' : '' ?>>
                            <span class="fd-rol fd-rol--agregador">Agregador</span>
                            <small class="d-block text-muted mt-1">Agrega y consulta</small>
                        </label>

                        <label class="fd-rol-option">
                            <input type="radio" name="rol_usuario" value="visitante"
                                <?= (($rol_actual ?? '') === 'visitante' || ($es_nuevo && empty($rol_actual))) ? 'checked' : '' ?>>
                            <span class="fd-rol fd-rol--visitante">Vendedor</span>
                            <small class="d-block text-muted mt-1">Consulta y vende</small>
                        </label>

                    </div>
                </div>

                <!-- ======== DOBLE AUTENTICACIÓN (solo edición) ======== -->
                <?php if (!$es_nuevo): ?>
                <hr class="my-4">
                <div class="alert alert-warning d-flex align-items-start gap-2 mb-3">
                    <span style="font-size:1.2rem">🔒</span>
                    <div>
                        <strong>Confirmación requerida</strong><br>
                        Ingresa <strong>tu propio usuario y contraseña</strong> para aplicar los cambios.
                    </div>
                </div>
                <div class="row g-3 mb-4">
                    <div class="col-12 col-sm-6">
                        <label class="form-label fw-semibold">Tu usuario <span class="text-danger">*</span></label>
                        <input class="form-control" type="text" name="administrador_usuario"
                               placeholder="Tu nombre de usuario"
                               pattern="[a-zA-Z0-9_.]{4,20}"
                               autocomplete="username" required>
                    </div>
                    <div class="col-12 col-sm-6">
                        <label class="form-label fw-semibold">Tu contraseña <span class="text-danger">*</span></label>
                        <input class="form-control" type="password" name="administrador_clave"
                               placeholder="Tu contraseña actual"
                               autocomplete="current-password" required>
                    </div>
                </div>
                <?php endif; ?>

                <!-- Botones -->
                <div class="d-flex gap-3 mt-2">
                    <button type="submit" class="btn fd-btn-primary">
                        <?= $es_nuevo ? '➕ Crear usuario' : '💾 Guardar cambios' ?>
                    </button>
                    <a href="index.php?vista=user_list&pagina=1" class="btn fd-btn-outline">
                        Cancelar
                    </a>
                </div>

            </form>
        </div>
    </div>

</div>
</div>
