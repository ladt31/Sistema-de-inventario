<?php
// ============================================================
// php/user_toggle.php — Farmacia
// Handler dedicado para habilitar / deshabilitar usuarios.
// Integra el código original provisto, con:
//   - Protección de sesión y permisos
//   - Auto-migración de la columna usuario_activo
//   - Redirección de vuelta al listado tras el éxito
// ============================================================

require_once __DIR__ . '/../php/main.php';

// -- Seguridad: solo administradores --
requiereLogin();

if (!puede_gestionar_usuarios()) {
    // Redirigir al panel sin ejecutar nada
    header('Location: ../index.php?vista=user_list&pagina=1&toggle_error=permisos');
    exit();
}

// ============================================================
// Auto-migración: verificar que la columna usuario_activo
// exista en la tabla usuario (idéntico al código original).
// ============================================================
$check_column = conexion();
$stmt_check   = $check_column->query("SHOW COLUMNS FROM usuario LIKE 'usuario_activo'");
if ($stmt_check->rowCount() == 0) {
    $check_column->query("ALTER TABLE usuario ADD usuario_activo TINYINT(1) DEFAULT 1");
}
$check_column = null;

// ============================================================
// Procesar parámetros (igual que el código original)
// ============================================================
$user_id = limpiar_cadena($_GET['user_id_des'] ?? $_GET['user_id_hab'] ?? '');
$accion  = isset($_GET['user_id_des']) ? 'deshabilitar' : 'habilitar';

// URL de retorno al listado (conserva página y filtros si se pasan)
$pagina      = max(1, (int)($_GET['pagina'] ?? 1));
$filtros_url = '';
if (!empty($_GET['q']))      $filtros_url .= '&q='      . urlencode($_GET['q']);
if (!empty($_GET['rol']))    $filtros_url .= '&rol='    . urlencode($_GET['rol']);
if (isset($_GET['estado']) && $_GET['estado'] !== '') {
    $filtros_url .= '&estado=' . urlencode($_GET['estado']);
}
$url_retorno = '../index.php?vista=user_list&pagina=' . $pagina . $filtros_url;

// El enlace del listado lleva el token CSRF de la sesión
if (!csrf_validar($_GET['csrf'] ?? null)) {
    header('Location: ' . $url_retorno . '&toggle_error=csrf');
    exit();
}

if (empty($user_id)) {
    // No se especificó usuario — redirigir con mensaje
    header('Location: ' . $url_retorno . '&toggle_error=sin_id');
    exit();
}

// ============================================================
// Verificar y actualizar usuario (código original integrado)
// ============================================================
try {
    $conn = conexion();

    // Verificar si el usuario existe y con qué rol / correo
    $stmt = $conn->prepare(
        'SELECT u.usuario_id, u.usuario_email, r.rol_administrador
           FROM usuario u
           LEFT JOIN roles r ON r.rol_id = u.rol_id
          WHERE u.usuario_id = ?'
    );
    $stmt->execute([$user_id]);

    if ($stmt->rowCount() == 1) {
        $objetivo = $stmt->fetch(PDO::FETCH_ASSOC);

        // Jerarquía de administradores: la cuenta del Administrador
        // Principal no se puede deshabilitar, y ningún administrador
        // puede deshabilitar a otro administrador.
        if ($accion === 'deshabilitar') {
            if (cuenta_es_admin_principal($objetivo)) {
                header('Location: ' . $url_retorno . '&toggle_error=principal');
                exit();
            }
            if ((int) ($objetivo['rol_administrador'] ?? 0) === 1 && !es_admin_principal()) {
                header('Location: ' . $url_retorno . '&toggle_error=admin');
                exit();
            }
        }

        $nuevo_estado = ($accion == 'habilitar') ? 1 : 0;
        $update = $conn->prepare("UPDATE usuario SET usuario_activo = ? WHERE usuario_id = ?");

        if ($update->execute([$nuevo_estado, $user_id])) {
            // Éxito: redirigir de vuelta con mensaje en la URL
            $msg = ($accion == 'habilitar') ? 'habilitado' : 'deshabilitado';

            // v16: habilitar / deshabilitar una cuenta queda en la bitácora
            aud_registrar('usuarios', $accion === 'habilitar' ? 'reactivar' : 'desactivar',
                ($accion === 'habilitar' ? 'Habilitó' : 'Deshabilitó') . ' la cuenta del usuario #' . (int) $user_id,
                [
                    'referencia_id' => (int) $user_id,
                    'detalle'       => ['estado' => $nuevo_estado],
                ]);

            header('Location: ' . $url_retorno . '&toggle_ok=' . urlencode($msg));
            exit();
        } else {
            mostrar_error_html('No se pudo actualizar el estado del usuario.');
        }
    } else {
        mostrar_error_html('El usuario especificado no existe.');
    }

} catch (PDOException $e) {
    mostrar_error_html('Error de base de datos: ' . $e->getMessage());
}

// ============================================================
// Función local para errores no redirigibles
// (cuando no se puede hacer header ya que se generó output)
// ============================================================
function mostrar_error_html(string $mensaje): void
{
    ?>
    <!DOCTYPE html>
    <html lang="es">
    <head>
        <meta charset="UTF-8">
        <title>Error · Farmacia</title>
        <link rel="stylesheet" href="../css/vendor/bootstrap.min.css">
        <link rel="stylesheet" href="../css/style.css">
    </head>
    <body class="d-flex align-items-center justify-content-center min-vh-100 bg-light">
    <div class="text-center p-4" style="max-width:460px">
        <div style="font-size:3rem">⚠️</div>
        <div class="alert alert-danger mt-3">
            <strong>¡ERROR!</strong><br><?= htmlspecialchars($mensaje) ?>
        </div>
        <a href="../index.php?vista=user_list&pagina=1" class="btn fd-btn-outline">
            ← Volver al listado
        </a>
    </div>
    </body>
    </html>
    <?php
    exit();
}
