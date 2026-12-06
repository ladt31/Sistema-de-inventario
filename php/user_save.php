<?php
// ============================================================
// php/user_save.php — Farmacia
// Handler de edición de usuario con doble autenticación.
// El administrador debe confirmar con sus propias credenciales
// antes de que se aplique cualquier cambio.
// Origen: código original provisto, integrado al proyecto.
// ============================================================

require_once __DIR__ . '/../php/main.php';

// -- Seguridad: solo usuarios autenticados --
requiereLogin();

// Solo administradores pueden editar usuarios
if (!puede_gestionar_usuarios()) {
    header('Location: ../index.php?vista=user_list&pagina=1&save_error=permisos');
    exit();
}

// v18: cualquier error de validación vuelve AL FORMULARIO (con el
// mensaje exacto arriba y lo escrito repoblado), no a una página suelta.
$fail = function (string $mensaje) use (&$id): void {
    $datos = $_POST;
    unset($datos['usuario_clave_1'], $datos['usuario_clave_2'], $datos['administrador_clave']);
    $_SESSION['user_form_datos'] = $datos;
    flash('danger', $mensaje);
    redirigir('../index.php?vista=user_update&user_id_up=' . (int) $id);
    exit;
};

// -- Token CSRF (el formulario de vistas/user_update.php lo envía como csrf_token) --
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !verificarCsrf($_POST['csrf_token'] ?? '')) {
    $fail('Token de seguridad inválido. Recarga la página e inténtalo de nuevo.');
}

// ============================================================
// 1. Verificar que el usuario a editar existe
// ============================================================
$id = limpiar_cadena($_POST['usuario_id'] ?? '');

if (empty($id) || !ctype_digit($id)) {
    header('Location: ../index.php?vista=user_list&pagina=1&save_error=sin_id');
    exit();
}

$check_usuario = conexion()->prepare(
    'SELECT u.*, r.rol_administrador, r.rol_visitante, r.rol_agregador
     FROM usuario u
     LEFT JOIN roles r ON u.rol_id = r.rol_id
     WHERE u.usuario_id = :id'
);
$check_usuario->execute([':id' => (int) $id]);

if ($check_usuario->rowCount() <= 0) {
    $fail('El usuario no existe en el sistema.');
} else {
    $datos = $check_usuario->fetch(PDO::FETCH_ASSOC);
}
$check_usuario = null;

// ============================================================
// 2. Doble autenticación: verificar credenciales del admin
// ============================================================
$es_admin = es_admin();

// ============================================================
// 2.b Jerarquía de administradores
//     Solo el Administrador Principal (admin@farmadescuento.com)
//     reparte el rol de administrador. Los administradores que él
//     asigna pueden gestionar usuarios, pero no tocar su cuenta ni
//     retirarle el rol a otro administrador.
// ============================================================
$soy_principal      = es_admin_principal();
$objetivo_principal = cuenta_es_admin_principal($datos);
$objetivo_es_admin  = (int) ($datos['rol_administrador'] ?? 0) === 1;

if ($objetivo_principal && !$soy_principal) {
    $fail('La cuenta del Administrador Principal solo puede ser modificada por ella misma.');
}

$admin_usuario = limpiar_cadena($_POST['administrador_usuario'] ?? '');
$admin_clave   = $_POST['administrador_clave'] ?? '';   // sin limpiar para el verify

// Campos obligatorios de confirmación
if ($admin_usuario === '' || $admin_clave === '') {
    $fail('No has llenado todos los campos que son obligatorios (tu USUARIO y CLAVE de confirmación).');
}

// Formato del usuario administrador
if (verificar_datos('[a-zA-Z0-9_.]{4,20}', $admin_usuario)) {
    $fail('Tu USUARIO no coincide con el formato solicitado.');
}

if (verificar_datos('[a-zA-Z0-9$@.\-]{7,100}', $admin_clave)) {
    $fail('Tu CLAVE no coincide con el formato solicitado.');
}

// Verificar que sean las credenciales del admin en sesión
$check_admin = conexion()->prepare(
    'SELECT usuario_usuario, usuario_clave
     FROM usuario
     WHERE usuario_usuario = :u
       AND usuario_id = :id'
);
// El id del admin en sesión vive en $_SESSION['usuario']['id'] (v3) o en
// $_SESSION['usuario_id'] (sistema antiguo); se acepta cualquiera.
$id_sesion = (int) ($_SESSION['usuario']['id'] ?? $_SESSION['usuario_id'] ?? 0);
$check_admin->execute([
    ':u'  => $admin_usuario,
    ':id' => $id_sesion,
]);

if ($check_admin->rowCount() == 1) {
    $fila_admin = $check_admin->fetch(PDO::FETCH_ASSOC);

    if ($fila_admin['usuario_usuario'] !== $admin_usuario ||
        !password_verify($admin_clave, $fila_admin['usuario_clave'])) {
        $fail('La Clave de confirmación es incorrecta.');
    }
} else {
    $fail('El Usuario de confirmación es incorrecto o no coincide con tu sesión actual.');
}
$check_admin = null;

// ============================================================
// 3. Recoger y limpiar los datos a actualizar
// ============================================================
$nombre   = limpiar_cadena($_POST['usuario_nombre']   ?? '');
$apellido = limpiar_cadena($_POST['usuario_apellido'] ?? '');
$usuario  = limpiar_cadena($_POST['usuario_usuario']  ?? '');
$email    = limpiar_cadena($_POST['usuario_email']    ?? '');
$clave_1  = $_POST['usuario_clave_1'] ?? '';
$clave_2  = $_POST['usuario_clave_2'] ?? '';

// Solo los administradores pueden cambiar el rol del usuario
$rol_usuario = '';
if ($es_admin) {
    $rol_usuario = limpiar_cadena($_POST['rol_usuario'] ?? '');
}

// ============================================================
// 4. Validaciones de campos obligatorios (se avisa campo por campo)
// ============================================================
if ($nombre === '') {
    $fail('Falta el nombre del usuario.');
}
if ($apellido === '') {
    $fail('Falta el apellido del usuario.');
}
if ($usuario === '') {
    $fail('Falta el nombre de usuario.');
}

// Solo el admin puede cambiar el rol — validar si es admin
if ($es_admin) {
    if (empty($rol_usuario)) {
        $fail('Debes seleccionar un rol para el usuario.');
    }

    $roles_validos = ['administrador', 'visitante', 'agregador'];
    if (!in_array($rol_usuario, $roles_validos)) {
        $fail('El rol seleccionado no es válido.');
    }

    // La cuenta principal conserva siempre su rol de administrador
    if ($objetivo_principal && $rol_usuario !== 'administrador') {
        $fail('La cuenta del Administrador Principal debe conservar el rol de Administrador.');
    }

    if (!$soy_principal) {
        // Solo el Principal puede ascender a alguien a administrador
        if ($rol_usuario === 'administrador' && !$objetivo_es_admin) {
            $fail('Solo el Administrador Principal puede asignar el rol de Administrador.');
        }
        // Ni retirarle el rol a otro administrador
        if ($objetivo_es_admin && $rol_usuario !== 'administrador') {
            $fail('Solo el Administrador Principal puede quitar el rol de Administrador.');
        }
    }
}

// ============================================================
// 5. Validaciones de formato (mismo regex que el código original)
// ============================================================
if (verificar_datos('[a-zA-ZáéíóúÁÉÍÓÚñÑ ]{3,40}', $nombre)) {
    $fail('El Nombre no coincide con el formato solicitado.');
}

if (verificar_datos('[a-zA-ZáéíóúÁÉÍÓÚñÑ ]{3,40}', $apellido)) {
    $fail('El Apellido no coincide con el formato solicitado.');
}

if (verificar_datos('[a-zA-Z0-9_.]{4,20}', $usuario)) {
    $fail('El Usuario no coincide con el formato solicitado (letras, números, punto o guión bajo, 4-20 caracteres).');
}

// ============================================================
// 6. Validar email (solo si cambió y no está vacío)
// ============================================================
if ($email !== '' && $email !== $datos['usuario_email']) {
    if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $check_email = conexion()->prepare(
            'SELECT usuario_email FROM usuario WHERE usuario_email = :e'
        );
        $check_email->execute([':e' => $email]);
        if ($check_email->rowCount() > 0) {
            $fail('El Correo que intenta ingresar ya se encuentra registrado, por favor elija otro.');
        }
        $check_email = null;
    } else {
        $fail('El Email ingresado no es válido.');
    }
}

// ============================================================
// 7. Validar usuario (solo si cambió)
// ============================================================
if ($usuario !== $datos['usuario_usuario']) {
    $check_usu = conexion()->prepare(
        'SELECT usuario_usuario FROM usuario
         WHERE usuario_usuario = :u
           AND usuario_id != :id'
    );
    $check_usu->execute([':u' => $usuario, ':id' => (int) $id]);
    if ($check_usu->rowCount() > 0) {
        $fail('El Usuario que intenta ingresar ya se encuentra registrado, por favor elija otro.');
    }
    $check_usu = null;
}

// ============================================================
// 8. Validar y hashear contraseña (opcional en edición)
// ============================================================
if ($clave_1 !== '' || $clave_2 !== '') {
    if (verificar_datos('[a-zA-Z0-9$@.\-]{7,100}', $clave_1) ||
        verificar_datos('[a-zA-Z0-9$@.\-]{7,100}', $clave_2)) {
        $fail('Las Claves no coinciden con el formato solicitado.');
    }

    if ($clave_1 !== $clave_2) {
        $fail('Las Claves que ha ingresado no coinciden.');
    }

    $clave = password_hash($clave_1, PASSWORD_BCRYPT, ['cost' => 10]);
} else {
    // Sin cambio de contraseña: conservar la actual
    $clave = $datos['usuario_clave'];
}

// ============================================================
// 9. Calcular flags de rol (solo admin)
// ============================================================
if ($es_admin) {
    $rol_administrador = ($rol_usuario === 'administrador') ? 1 : 0;
    $rol_visitante     = ($rol_usuario === 'visitante')     ? 1 : 0;
    $rol_agregador     = ($rol_usuario === 'agregador')     ? 1 : 0;
}

// ============================================================
// 10. Ejecutar actualización en transacción
// ============================================================
$conexion = conexion();
$conexion->beginTransaction();

try {
    // Actualizar roles primero (solo si es administrador)
    if ($es_admin) {
        $actualizar_roles = $conexion->prepare(
            'UPDATE roles SET
                 rol_administrador = :admin,
                 rol_visitante     = :visitante,
                 rol_agregador     = :agregador
             WHERE rol_id = :rol_id'
        );
        $actualizar_roles->execute([
            ':admin'     => $rol_administrador,
            ':visitante' => $rol_visitante,
            ':agregador' => $rol_agregador,
            ':rol_id'    => $datos['rol_id'],
        ]);
    }

    // Actualizar datos del usuario
    $actualizar_usuario = $conexion->prepare(
        'UPDATE usuario SET
             usuario_nombre   = :nombre,
             usuario_apellido = :apellido,
             usuario_usuario  = :usuario,
             usuario_clave    = :clave,
             usuario_email    = :email
         WHERE usuario_id = :id'
    );
    $actualizar_usuario->execute([
        ':nombre'   => $nombre,
        ':apellido' => $apellido,
        ':usuario'  => $usuario,
        ':clave'    => $clave,
        ':email'    => $email,
        ':id'       => $id,
    ]);

    $conexion->commit();

    // v16: la edición del usuario queda en la bitácora (sin la clave)
    aud_registrar('usuarios', 'editar',
        'Editó la cuenta de @' . $usuario . ' (' . $nombre . ' ' . $apellido . ')'
        . ($es_admin ? ' · rol ' . $rol_usuario : '')
        . ($clave_1 !== '' ? ' · cambió la contraseña' : ''),
        [
            'referencia_id' => (int) $id,
            'detalle'       => [
                'usuario'     => $usuario,
                'email'       => $email,
                'rol'         => $es_admin ? $rol_usuario : null,
                'nombre'      => $nombre . ' ' . $apellido,
                'clave_nueva' => $clave_1 !== '',
                'antes'       => [
                    'usuario' => $datos['usuario_usuario'] ?? null,
                    'email'   => $datos['usuario_email'] ?? null,
                ],
            ],
        ]);

    // Determinar mensaje de éxito
    if ($es_admin) {
        $nombre_rol_actualizado = match($rol_usuario) {
            'administrador' => 'Administrador',
            'agregador'     => 'Agregador',
            default         => 'Vendedor',
        };
        $msg_exito = urlencode('El usuario se actualizó con éxito. Rol asignado: ' . $nombre_rol_actualizado . '.');
    } else {
        $msg_exito = urlencode('El usuario se actualizó con éxito.');
    }

    // Redirigir al listado con mensaje de éxito
    header('Location: ../index.php?vista=user_list&pagina=1&save_ok=' . $msg_exito);
    exit();

} catch (PDOException $e) {
    $conexion->rollBack();
    // v18: también vuelve al formulario con el error visible
    $_SESSION['user_form_datos'] = $_POST;
    unset($_SESSION['user_form_datos']['usuario_clave_1'],
          $_SESSION['user_form_datos']['usuario_clave_2'],
          $_SESSION['user_form_datos']['administrador_clave']);
    flash('danger', 'No se pudo actualizar el usuario: ' . $e->getMessage());
    redirigir('../index.php?vista=user_update&user_id_up=' . (int) $id);
    exit;
} finally {
    $conexion = null;
}
