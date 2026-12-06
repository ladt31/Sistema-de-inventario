<?php
/**
 * config/auth.php  (v4 — autenticacion mejorada con control de intentos)
 * Helpers de autenticacion contra la tabla `usuario`.
 * Incluye proteccion contra fuerza bruta y alertas de stock bajo.
 */

// Asegurar que config y helpers esten cargados
if (!function_exists('conexion')) {
    require_once __DIR__ . '/config.php';
}
if (!function_exists('flash')) {
    require_once __DIR__ . '/helpers.php';
}

// -----------------------------------------------------------
//  Verificar si la IP está bloqueada por demasiados intentos
// -----------------------------------------------------------
if (!function_exists('ip_esta_bloqueada')) {
    function ip_esta_bloqueada(): bool
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        if (!$ip) return false;

        $pdo = conexion();
        $stmt = $pdo->prepare(
            "SELECT COUNT(*) FROM login_attempts
             WHERE attempt_ip = :ip
               AND attempt_success = 0
               AND attempt_time > DATE_SUB(NOW(), INTERVAL :minutos MINUTE)"
        );
        $stmt->execute([':ip' => $ip, ':minutos' => LOGIN_BLOCK_MINUTES]);
        $intentos = (int) $stmt->fetchColumn();

        return $intentos >= MAX_LOGIN_ATTEMPTS;
    }
}

// -----------------------------------------------------------
//  Bloquear intento de login (crear registro en login_attempts)
// -----------------------------------------------------------
if (!function_exists('registrar_intento_login')) {
    function registrar_intento_login(string $usuario, int $success): void
    {
        try {
            $ip = $_SERVER['REMOTE_ADDR'] ?? '';
            $pdo = conexion();
            $pdo->prepare(
                'INSERT INTO login_attempts (attempt_ip, attempt_usuario, attempt_success)
                 VALUES (:ip, :u, :s)'
            )->execute([':ip' => $ip, ':u' => $usuario, ':s' => $success]);
        } catch (\Exception $e) {
            error_log('Error registrando intento de login: ' . $e->getMessage());
        }
    }
}

// -----------------------------------------------------------
//  Limpiar intentos viejos de la tabla (cada 24h)
// -----------------------------------------------------------
if (!function_exists('limpiar_intentos_viejos')) {
    function limpiar_intentos_viejos(): void
    {
        try {
            conexion()->exec("DELETE FROM login_attempts WHERE attempt_time < DATE_SUB(NOW(), INTERVAL 24 HOUR)");
        } catch (\Exception $e) {
            // Silencioso
        }
    }
}

// -----------------------------------------------------------
//  Autenticar usuario por login + password (v3 original)
// -----------------------------------------------------------
if (!function_exists('autenticar')) {
    function autenticar(string $usuario, string $clave): ?array
    {
        $stmt = conexion()->prepare(
            'SELECT u.usuario_id, u.usuario_nombre, u.usuario_apellido, u.usuario_usuario,
                    u.usuario_clave, u.usuario_email, u.usuario_activo,
                    r.rol_administrador, r.rol_agregador, r.rol_visitante
             FROM usuario u
             INNER JOIN roles r ON r.rol_id = u.rol_id
             WHERE u.usuario_usuario = :u
             LIMIT 1'
        );
        $stmt->execute([':u' => $usuario]);
        $fila = $stmt->fetch();

        if (!$fila || (int) $fila['usuario_activo'] !== 1) {
            return null;
        }
        if (!password_verify($clave, $fila['usuario_clave'])) {
            return null;
        }

        // Registrar visita
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        $v  = conexion()->prepare(
            'INSERT INTO visitas (usuario_id, visita_ip) VALUES (:uid, :ip)'
        );
        $v->execute([':uid' => $fila['usuario_id'], ':ip' => $ip]);

        return $fila;
    }
}

// -----------------------------------------------------------
//  Iniciar sesion tras autenticacion exitosa
// -----------------------------------------------------------
if (!function_exists('iniciar_sesion_usuario')) {
    function iniciar_sesion_usuario(array $usuario): void
    {
        session_regenerate_id(true);
        $_SESSION['usuario'] = [
            'id'        => (int) $usuario['usuario_id'],
            'nombre'    => $usuario['usuario_nombre'] . ' ' . $usuario['usuario_apellido'],
            'login'     => $usuario['usuario_usuario'],
            'email'     => $usuario['usuario_email'],
            'admin'     => (int) $usuario['rol_administrador'] === 1,
            'agregador' => (int) $usuario['rol_agregador'] === 1,
            'visitante' => (int) $usuario['rol_visitante'] === 1,
        ];
        $_SESSION['login_time'] = time();

        // Restaurar carrito pendiente de sesion anterior
        restaurar_carrito_pendiente((int) $usuario['usuario_id']);
    }
}

// -----------------------------------------------------------
//  Devuelve el array del usuario en sesion, o null
// -----------------------------------------------------------
if (!function_exists('usuario_actual')) {
    function usuario_actual(): ?array
    {
        return $_SESSION['usuario'] ?? null;
    }
}

// -----------------------------------------------------------
//  Ruta pública desde la raíz de la app. Las páginas de autenticación y
//  tickets se despachan desde index.php para conservar las URLs históricas.
// -----------------------------------------------------------
if (!function_exists('ruta_app')) {
    function ruta_app(string $archivo): string
    {
        $raiz   = realpath(dirname(__DIR__));
        $script = realpath($_SERVER['SCRIPT_FILENAME'] ?? '');
        if (!$raiz || !$script) {
            return '../' . $archivo;   // comportamiento anterior
        }

        $dir = dirname($script);
        $win = DIRECTORY_SEPARATOR === '\\';
        $a   = $win ? strtolower($dir)  : $dir;
        $b   = $win ? strtolower($raiz) : $raiz;

        if ($a === $b) {
            return $archivo;
        }
        if (strpos($a, $b . DIRECTORY_SEPARATOR) !== 0) {
            return '../' . $archivo;   // script fuera de la app
        }

        $resto  = trim(substr($dir, strlen($raiz)), '\\/');
        $niveles = count(preg_split('#[\\\\/]+#', $resto));
        return str_repeat('../', $niveles) . $archivo;
    }
}

// -----------------------------------------------------------
//  Verificar tiempo de sesion
// -----------------------------------------------------------
if (!function_exists('verificar_tiempo_sesion')) {
    function verificar_tiempo_sesion(): void
    {
        if (isset($_SESSION['login_time'])) {
            $tiempo_maximo = SESSION_TIMEOUT_MINUTES * 60;
            if (time() - $_SESSION['login_time'] > $tiempo_maximo) {
                cerrar_sesion();
                flash('warning', 'Tu sesión ha expirado por inactividad. Inicia sesión nuevamente.');
                redirigir(ruta_app('login.php'));
            }
            // Renovar el timestamp
            $_SESSION['login_time'] = time();
        }
    }
}

// -----------------------------------------------------------
//  Exige que haya sesion activa; si no, redirige al login
// -----------------------------------------------------------
if (!function_exists('exigir_login')) {
    function exigir_login(): void
    {
        if (!usuario_actual()) {
            flash('warning', 'Debes iniciar sesion para continuar.');
            redirigir(ruta_app('login.php'));
        }
        verificar_tiempo_sesion();
    }
}

// -----------------------------------------------------------
//  Exige permiso de escritura (admin o agregador)
// -----------------------------------------------------------
if (!function_exists('exigir_permiso_escritura')) {
    function exigir_permiso_escritura(): void
    {
        exigir_login();
        $u = usuario_actual();
        if (!$u['admin'] && !$u['agregador']) {
            flash('danger', 'No tienes permisos para realizar esta accion.');
            redirigir('index.php?vista=productos');
        }
    }
}

// -----------------------------------------------------------
//  Cerrar sesion completamente (guarda carrito pendiente)
// -----------------------------------------------------------
if (!function_exists('cerrar_sesion')) {
    function cerrar_sesion(): void
    {
        // Guardar carrito antes de destruir la sesion (si aplica)
        guardar_carrito_pendiente();

        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000,
                $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
    }
}

// -----------------------------------------------------------
//  Guardar carrito pendiente en BD (para persistir al cerrar sesion)
// -----------------------------------------------------------
if (!function_exists('guardar_carrito_pendiente')) {
    function guardar_carrito_pendiente(): void
    {
        $u = usuario_actual();
        if (!$u) {
            return;
        }
        // Carrito vacio: no debe quedar uno viejo guardado que vuelva al entrar
        if (empty($_SESSION['carrito'])) {
            eliminar_carrito_pendiente((int) $u['id']);
            return;
        }

        try {
            $pdo  = conexion();
            $json = json_encode($_SESSION['carrito'], JSON_UNESCAPED_UNICODE);

            // Upsert: si ya hay carrito pendiente, reemplazar
            $stmt = $pdo->prepare(
                'INSERT INTO carrito_pendiente (usuario_id, datos_carrito, creado_en, actualizado_en)
                 VALUES (:uid, :data, NOW(), NOW())
                 ON DUPLICATE KEY UPDATE datos_carrito = VALUES(datos_carrito), actualizado_en = NOW()'
            );
            $stmt->execute([':uid' => $u['id'], ':data' => $json]);
        } catch (\Exception $e) {
            error_log('Error guardando carrito pendiente: ' . $e->getMessage());
        }
    }
}

// -----------------------------------------------------------
//  Restaurar carrito pendiente desde BD (despues de login)
// -----------------------------------------------------------
if (!function_exists('restaurar_carrito_pendiente')) {
    function restaurar_carrito_pendiente(int $usuario_id): void
    {
        // Solo restaurar si el carrito actual esta vacio
        if (!empty($_SESSION['carrito'])) {
            return;
        }

        try {
            $pdo  = conexion();
            $stmt = $pdo->prepare(
                'SELECT datos_carrito FROM carrito_pendiente WHERE usuario_id = :uid'
            );
            $stmt->execute([':uid' => $usuario_id]);
            $row = $stmt->fetch();

            if ($row && !empty($row['datos_carrito'])) {
                $carrito = json_decode($row['datos_carrito'], true);
                if (is_array($carrito)) {
                    $_SESSION['carrito'] = $carrito;
                    flash('info', 'Hemos restaurado los productos que tenías en tu carrito.');
                }
            }
        } catch (\Exception $e) {
            error_log('Error restaurando carrito pendiente: ' . $e->getMessage());
        }
    }
}

// -----------------------------------------------------------
//  Eliminar carrito pendiente de BD (despues de comprar o vaciar)
// -----------------------------------------------------------
if (!function_exists('eliminar_carrito_pendiente')) {
    function eliminar_carrito_pendiente(int $usuario_id): void
    {
        try {
            $pdo = conexion();
            $pdo->prepare('DELETE FROM carrito_pendiente WHERE usuario_id = :uid')
                ->execute([':uid' => $usuario_id]);
        } catch (\Exception $e) {
            error_log('Error eliminando carrito pendiente: ' . $e->getMessage());
        }
    }
}

// -----------------------------------------------------------
//  ALERTAS DE STOCK (v15)
//
//  Se calculan sobre el stock EN EL ESTANTE (unidades en algún
//  departamento), no sobre el total: lo que sigue en el almacén
//  no está a la venta y no debe dar por surtido un estante vacío.
//
//    estante  = unidades en departamentos (lo vendible)
//    almacen  = unidades todavía en el almacén
//    total    = estante + almacen
//
//  Así, un medicamento con 0 en el estante y 99 en el almacén SÍ
//  avisa (hay que trasladarlo), y uno con 3 en el estante avisa
//  aunque tenga 500 guardadas en el almacén.
// -----------------------------------------------------------
if (!function_exists('alertas_stock_consulta')) {
    /**
     * Consulta base de las alertas. Devuelve las columnas de la ficha
     * más estante, almacen, total y stock_minimo.
     *
     *   $filtro: 'bajo'      → 0 < estante <= mínimo
     *            'agotado'   → estante = 0 y queda algo en el almacén
     *            'baja_auto' → estante = 0 y almacén = 0 (dado de baja solo)
     *            'todos'     → cualquiera de los tres
     */
    function alertas_stock_consulta(string $filtro = 'todos'): array
    {
        try {
            $filtro = in_array($filtro, ['bajo', 'agotado', 'baja_auto'], true) ? $filtro : 'todos';
            $having = [
                'bajo'      => 'estante > 0 AND estante <= stock_minimo',
                'agotado'   => 'estante <= 0 AND almacen > 0',
                'baja_auto' => 'estante <= 0 AND almacen <= 0',
                'todos'     => '(estante <= 0 AND almacen > 0) OR (estante > 0 AND estante <= stock_minimo)',
            ][$filtro];

            // Los dados de baja automática ya no están activos: se buscan
            // aparte y SOLO los que el sistema dio de baja por agotarse
            // (los desactivados a mano tienen producto_baja_auto = 0).
            $donde_activo = $filtro === 'baja_auto'
                ? 'p.producto_activo = 0 AND p.producto_baja_auto = 1'
                : 'p.producto_activo = 1';

            $sql = "SELECT p.producto_id, p.producto_nombre, p.producto_codigo, p.producto_stock,
                           p.producto_precio, p.producto_foto, c.categoria_nombre,
                           p.producto_stock_maximo,
                           COALESCE(SUM(CASE WHEN l.departamento_id IS NOT NULL THEN l.cantidad_actual END), 0) AS estante,
                           COALESCE(SUM(CASE WHEN l.departamento_id IS NULL THEN l.cantidad_actual END), 0)     AS almacen,
                           COALESCE(SUM(l.cantidad_actual), 0) AS total,
                           COALESCE(NULLIF(p.producto_stock_minimo, 0), " . STOCK_MINIMO . ") AS stock_minimo
                      FROM producto p
                      LEFT JOIN categoria c     ON c.categoria_id = p.categoria_id
                      LEFT JOIN producto_lote l ON l.producto_id = p.producto_id AND l.lote_activo = 1
                     WHERE $donde_activo
                     GROUP BY p.producto_id
                    HAVING $having
                     ORDER BY estante ASC, p.producto_nombre ASC
                     LIMIT 100";
            return conexion()->query($sql)->fetchAll();
        } catch (\Exception $e) {
            error_log('Error obteniendo alertas de stock: ' . $e->getMessage());
            return [];
        }
    }
}

// Stock bajo EN EL ESTANTE (0 < estante <= mínimo)
if (!function_exists('obtener_alertas_stock_bajo')) {
    function obtener_alertas_stock_bajo(): array
    {
        return alertas_stock_consulta('bajo');
    }
}

// AGOTADOS en el estante: nada que vender, aunque quede mercancía en el almacén
if (!function_exists('obtener_productos_agotados')) {
    function obtener_productos_agotados(): array
    {
        return alertas_stock_consulta('agotado');
    }
}

// Dados de baja automáticamente por quedarse sin unidades en estante y almacén
if (!function_exists('obtener_productos_baja_auto')) {
    function obtener_productos_baja_auto(): array
    {
        return alertas_stock_consulta('baja_auto');
    }
}

// -----------------------------------------------------------
//  Compatibilidad con el sistema antiguo (camelCase)
// -----------------------------------------------------------

// requiereLogin() → exigir_login()
if (!function_exists('requiereLogin')) {
    function requiereLogin(): void
    {
        if (!usuario_actual()) {
            header('Location: ' . ruta_app('login.php'));
            exit;
        }
        verificar_tiempo_sesion();
    }
}

// estaAutenticado() → usuario_actual() !== null
if (!function_exists('estaAutenticado')) {
    function estaAutenticado(): bool
    {
        return usuario_actual() !== null;
    }
}

// iniciarSesion($usuario, $clave) — autentica contra la BD del sistema antiguo
if (!function_exists('iniciarSesion')) {
    function iniciarSesion(string $usuario, string $clave): bool
    {
        // Intentar con la tabla del sistema antiguo (usuarios)
        try {
            $pdo  = conexion();
            $stmt = $pdo->prepare(
                'SELECT usuario_id, usuario_nombre, usuario_apellido,
                        usuario_usuario, usuario_clave, usuario_email,
                        usuario_activo, usuario_rol
                 FROM usuarios
                 WHERE (usuario_usuario = :u OR usuario_email = :u)
                   AND usuario_activo = 1
                 LIMIT 1'
            );
            $stmt->execute([':u' => $usuario]);
            $fila = $stmt->fetch();

            if ($fila && password_verify($clave, $fila['usuario_clave'])) {
                session_regenerate_id(true);
                $_SESSION['usuario_id']       = $fila['usuario_id'];
                $_SESSION['usuario_nombre']   = $fila['usuario_nombre'] . ' ' . $fila['usuario_apellido'];
                $_SESSION['usuario_user']     = $fila['usuario_usuario'];
                $_SESSION['usuario_email']    = $fila['usuario_email'];
                $_SESSION['usuario_rol']      = $fila['usuario_rol'];
                // Compatibilidad con v3
                $_SESSION['usuario'] = [
                    'id'        => (int) $fila['usuario_id'],
                    'nombre'    => $fila['usuario_nombre'] . ' ' . $fila['usuario_apellido'],
                    'login'     => $fila['usuario_usuario'],
                    'email'     => $fila['usuario_email'],
                    'admin'     => in_array($fila['usuario_rol'], ['admin', 'administrador']),
                    'agregador' => $fila['usuario_rol'] === 'agregador',
                    'visitante' => true,
                ];
                $_SESSION['login_time'] = time();
                // ── Registrar visita (tabla legacy) ──
                try {
                    $ip = $_SERVER['REMOTE_ADDR'] ?? '';
                    $pdo->prepare(
                        'INSERT INTO visitas (usuario_id, visita_ip) VALUES (:uid, :ip)'
                    )->execute([':uid' => (int)$fila['usuario_id'], ':ip' => $ip]);
                } catch (\Exception $ve) { /* ignorar si la tabla no existe aún */ }
                return true;
            }
        } catch (\PDOException $ex) {
            error_log('iniciarSesion (usuarios): ' . $ex->getMessage());
        }

        // Fallback: intentar con tabla `usuario` del sistema v3
        // (autenticar() ya registra la visita internamente)
        $fila2 = autenticar($usuario, $clave);
        if ($fila2) {
            iniciar_sesion_usuario($fila2);
            // Llenar claves del sistema antiguo también
            $_SESSION['usuario_id']     = $_SESSION['usuario']['id'];
            $_SESSION['usuario_nombre'] = $_SESSION['usuario']['nombre'];
            $_SESSION['usuario_user']   = $_SESSION['usuario']['login'];
            $_SESSION['usuario_email']  = $_SESSION['usuario']['email'];
            $_SESSION['usuario_rol']    = $_SESSION['usuario']['admin'] ? 'admin' : 'visitante';
            return true;
        }

        return false;
    }
}

// generarCsrf() — genera o devuelve el token CSRF de sesion
if (!function_exists('generarCsrf')) {
    function generarCsrf(): string
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf_token'];
    }
}

// verificarCsrf($token) — compara con el token guardado en sesion
if (!function_exists('verificarCsrf')) {
    function verificarCsrf(?string $token): bool
    {
        return !empty($_SESSION['csrf_token'])
            && is_string($token)
            && hash_equals($_SESSION['csrf_token'], $token);
    }
}

// puede_gestionar_usuarios() — solo admins
if (!function_exists('puede_gestionar_usuarios')) {
    function puede_gestionar_usuarios(): bool
    {
        $u = usuario_actual();
        if ($u) {
            return (bool) ($u['admin'] ?? false);
        }
        // Fallback: rol guardado por el sistema antiguo
        $rol = $_SESSION['usuario_rol'] ?? '';
        return in_array($rol, ['admin', 'administrador']);
    }
}

// es_admin() — alias
if (!function_exists('es_admin')) {
    function es_admin(): bool
    {
        return puede_gestionar_usuarios();
    }
}

// -----------------------------------------------------------
//  ADMINISTRADOR PRINCIPAL
//  Cuenta raíz del sistema. Solo ella puede asignar o quitar el
//  rol de administrador a los demás, y ningún otro administrador
//  puede modificar su cuenta ni retirarle el rol.
// -----------------------------------------------------------
if (!defined('ADMIN_PRINCIPAL_EMAIL')) {
    define('ADMIN_PRINCIPAL_EMAIL', 'admin@farmadescuento.com');
}

// ¿La cuenta con la que se está trabajando es la principal?
//   sin argumento  -> el usuario de la sesión actual
//   con argumento  -> otra fila de `usuario` (trae usuario_email)
if (!function_exists('es_admin_principal')) {
    function es_admin_principal(?array $usuario = null): bool
    {
        if ($usuario === null) {
            $usuario = usuario_actual();
            if (!$usuario) {
                return false;
            }
            $email = $usuario['email'] ?? $_SESSION['usuario_email'] ?? '';
        } else {
            $email = $usuario['usuario_email'] ?? $usuario['email'] ?? '';
        }

        $email = strtolower(trim((string) $email));
        return $email !== '' && $email === strtolower(ADMIN_PRINCIPAL_EMAIL);
    }
}

// ¿Esta fila de `usuario` es la cuenta del Administrador Principal?
if (!function_exists('cuenta_es_admin_principal')) {
    function cuenta_es_admin_principal(array $fila): bool
    {
        return es_admin_principal($fila);
    }
}

// Solo el Administrador Principal reparte el rol de administrador
if (!function_exists('puede_asignar_roles')) {
    function puede_asignar_roles(): bool
    {
        return es_admin_principal();
    }
}

// -----------------------------------------------------------
//  Autorizacion de un administrador (v6)
//  Para acciones que el cajero no puede hacer solo, como entregar
//  vuelto: un administrador escribe su usuario y su clave en la
//  misma pantalla, sin cerrar la sesion del cajero.
//  Devuelve los datos del administrador, o null si no autoriza.
// -----------------------------------------------------------
if (!function_exists('autorizar_admin')) {
    function autorizar_admin(string $usuario, string $clave): ?array
    {
        if ($usuario === '' || $clave === '') {
            return null;
        }
        $stmt = conexion()->prepare(
            'SELECT u.usuario_id, u.usuario_nombre, u.usuario_apellido, u.usuario_usuario, u.usuario_clave
               FROM usuario u
               INNER JOIN roles r ON r.rol_id = u.rol_id
              WHERE u.usuario_usuario = :u
                AND u.usuario_activo = 1
                AND r.rol_administrador = 1
              LIMIT 1'
        );
        $stmt->execute([':u' => $usuario]);
        $fila = $stmt->fetch();
        if (!$fila || !password_verify($clave, $fila['usuario_clave'])) {
            return null;
        }
        unset($fila['usuario_clave']);
        return $fila;
    }
}

// Los intentos de autorizacion se anotan en login_attempts con una
// etiqueta por cajero en lugar de la IP, para frenar que se adivine la
// clave del administrador sin bloquear el inicio de sesion de la caja.
if (!function_exists('autorizacion_bloqueada')) {
    function autorizacion_bloqueada(int $cajero_id): bool
    {
        try {
            $stmt = conexion()->prepare(
                "SELECT COUNT(*) FROM login_attempts
                  WHERE attempt_ip = :et
                    AND attempt_success = 0
                    AND attempt_time > DATE_SUB(NOW(), INTERVAL :minutos MINUTE)"
            );
            $stmt->execute([':et' => 'autoriza-u' . $cajero_id, ':minutos' => LOGIN_BLOCK_MINUTES]);
            return (int) $stmt->fetchColumn() >= MAX_LOGIN_ATTEMPTS;
        } catch (\Exception $e) {
            return false;
        }
    }
}
if (!function_exists('registrar_intento_autorizacion')) {
    function registrar_intento_autorizacion(int $cajero_id, string $admin, bool $ok): void
    {
        try {
            $pdo = conexion();
            if ($ok) {
                // Una autorizacion valida limpia los fallos anteriores del cajero
                $pdo->prepare('DELETE FROM login_attempts WHERE attempt_ip = :et AND attempt_success = 0')
                    ->execute([':et' => 'autoriza-u' . $cajero_id]);
                return;
            }
            $pdo->prepare(
                'INSERT INTO login_attempts (attempt_ip, attempt_usuario, attempt_success)
                 VALUES (:et, :u, 0)'
            )->execute([':et' => 'autoriza-u' . $cajero_id, ':u' => mb_substr($admin, 0, 60)]);
        } catch (\Exception $e) {
            error_log('Error registrando intento de autorizacion: ' . $e->getMessage());
        }
    }
}

// puede_agregar() — rol agregador
if (!function_exists('puede_agregar')) {
    function puede_agregar(): bool
    {
        $u = usuario_actual();
        if ($u) {
            return (bool) ($u['agregador'] ?? false);
        }
        // Fallback: rol guardado por el sistema antiguo
        $rol = $_SESSION['usuario_rol'] ?? '';
        return in_array($rol, ['agregador']);
    }
}

// -----------------------------------------------------------
//  Registro publico (register.php)
//  Crea la cuenta siempre con rol cliente/visitante, igual que
//  vistas/user_update.php en modo nuevo: una fila propia en
//  `roles` y el `usuario` activo, todo en una transaccion.
//  El rol que pida el formulario se ignora: el admin lo cambia despues.
//  Devuelve ['ok' => bool, 'mensaje' => string, 'usuario_id' => ?int].
// -----------------------------------------------------------
if (!function_exists('registrarUsuario')) {
    function registrarUsuario(array $datos): array
    {
        $fallo = fn(string $m): array => ['ok' => false, 'mensaje' => $m, 'usuario_id' => null];

        $nombre    = trim((string) ($datos['nombre']   ?? ''));
        $apellido  = trim((string) ($datos['apellido'] ?? ''));
        $usuario   = trim((string) ($datos['usuario']  ?? ''));
        $email     = trim((string) ($datos['email']    ?? ''));
        $clave     = (string) ($datos['contrasena'] ?? '');
        $confirmar = (string) ($datos['confirmar']  ?? '');

        if ($nombre === '') {
            return $fallo('Falta el nombre.');
        }
        if ($apellido === '') {
            return $fallo('Falta el apellido.');
        }
        if ($usuario === '') {
            return $fallo('Falta el nombre de usuario.');
        }
        if ($clave === '') {
            return $fallo('Falta la contraseña.');
        }
        if ($confirmar === '') {
            return $fallo('Falta la confirmación de la contraseña.');
        }
        if (!valida_regex('[a-zA-ZáéíóúÁÉÍÓÚñÑ ]{3,40}', $nombre)) {
            return $fallo('El Nombre debe tener entre 3 y 40 letras.');
        }
        if (!valida_regex('[a-zA-ZáéíóúÁÉÍÓÚñÑ ]{3,40}', $apellido)) {
            return $fallo('El Apellido debe tener entre 3 y 40 letras.');
        }
        if (!valida_regex('[a-zA-Z0-9_.]{4,20}', $usuario)) {
            return $fallo('El Usuario debe tener 4-20 caracteres (letras, números, punto o guión bajo).');
        }
        if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100)) {
            return $fallo('El Correo ingresado no es válido.');
        }
        if (strlen($clave) < 7 || strlen($clave) > 72) {
            return $fallo('La contraseña debe tener entre 7 y 72 caracteres.');
        }
        if ($clave !== $confirmar) {
            return $fallo('Las contraseñas que ingresaste no coinciden.');
        }

        $pdo = conexion();

        $s = $pdo->prepare('SELECT 1 FROM usuario WHERE usuario_usuario = :u LIMIT 1');
        $s->execute([':u' => $usuario]);
        if ($s->fetchColumn()) {
            return $fallo('El Usuario ya está registrado, elige otro.');
        }
        if ($email !== '') {
            $s = $pdo->prepare('SELECT 1 FROM usuario WHERE usuario_email = :e LIMIT 1');
            $s->execute([':e' => $email]);
            if ($s->fetchColumn()) {
                return $fallo('El Correo ya está registrado, elige otro.');
            }
        }

        $hash = password_hash($clave, PASSWORD_BCRYPT, ['cost' => 10]);

        $pdo->beginTransaction();
        try {
            $pdo->prepare(
                'INSERT INTO roles (rol_administrador, rol_visitante, rol_agregador) VALUES (0, 1, 0)'
            )->execute();
            $rol_id = (int) $pdo->lastInsertId();

            $pdo->prepare(
                'INSERT INTO usuario
                    (usuario_nombre, usuario_apellido, usuario_usuario, usuario_clave, usuario_email, rol_id, usuario_activo)
                 VALUES (:n, :ap, :u, :c, :e, :r, 1)'
            )->execute([
                ':n' => $nombre, ':ap' => $apellido, ':u' => $usuario,
                ':c' => $hash,   ':e'  => $email,    ':r' => $rol_id,
            ]);
            $usuario_id = (int) $pdo->lastInsertId();

            $pdo->commit();
        } catch (\PDOException $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            // 23000: otro registro tomo el mismo usuario al mismo tiempo
            if ($ex->getCode() === '23000') {
                return $fallo('El Usuario ya está registrado, elige otro.');
            }
            error_log('registrarUsuario: ' . $ex->getMessage());
            return $fallo('No se pudo crear la cuenta. Inténtalo de nuevo más tarde.');
        }

        // v16: el alta de la cuenta queda en la bitácora (sin la clave)
        aud_registrar('usuarios', 'crear',
            'Se creó la cuenta @' . $usuario . ' (' . $nombre . ' ' . $apellido . ') con rol visitante.',
            ['usuario_id' => $usuario_id, 'usuario_nombre' => $nombre . ' ' . $apellido, 'referencia_id' => $usuario_id]);

        return ['ok' => true, 'mensaje' => 'Cuenta creada con éxito.', 'usuario_id' => $usuario_id];
    }
}

// -----------------------------------------------------------
//  Limite de intentos en "olvide mi contraseña" (forgot_password.php)
//  Usa login_attempts como el login (MAX_LOGIN_ATTEMPTS fallos en
//  LOGIN_BLOCK_MINUTES por IP), pero con una etiqueta propia para que
//  los fallos de recuperacion no bloqueen el inicio de sesion.
// -----------------------------------------------------------
if (!function_exists('etiqueta_recuperacion')) {
    function etiqueta_recuperacion(): string
    {
        $ip  = $_SERVER['REMOTE_ADDR'] ?? '';
        $et  = 'recupera:' . $ip;
        // attempt_ip es VARCHAR(45): una IPv6 larga no cabe con el prefijo
        return strlen($et) <= 45 ? $et : 'recupera:' . substr(sha1($ip), 0, 36);
    }
}
if (!function_exists('recuperacion_bloqueada')) {
    function recuperacion_bloqueada(): bool
    {
        try {
            $stmt = conexion()->prepare(
                "SELECT COUNT(*) FROM login_attempts
                  WHERE attempt_ip = :et
                    AND attempt_success = 0
                    AND attempt_time > DATE_SUB(NOW(), INTERVAL :minutos MINUTE)"
            );
            $stmt->execute([':et' => etiqueta_recuperacion(), ':minutos' => LOGIN_BLOCK_MINUTES]);
            return (int) $stmt->fetchColumn() >= MAX_LOGIN_ATTEMPTS;
        } catch (\Exception $e) {
            return false;
        }
    }
}
if (!function_exists('registrar_fallo_recuperacion')) {
    // Solo se anotan los fallos; caducan solos, como en el login.
    // (Un acierto no los borra: si no, bastaria alternar con una
    // cuenta propia para reiniciar el contador.)
    function registrar_fallo_recuperacion(string $usuario): void
    {
        try {
            conexion()->prepare(
                'INSERT INTO login_attempts (attempt_ip, attempt_usuario, attempt_success)
                 VALUES (:et, :u, 0)'
            )->execute([':et' => etiqueta_recuperacion(), ':u' => mb_substr($usuario, 0, 60)]);
        } catch (\Exception $e) {
            error_log('Error registrando intento de recuperacion: ' . $e->getMessage());
        }
    }
}

// obtenerConexion() — devuelve el PDO singleton
if (!function_exists('obtenerConexion')) {
    function obtenerConexion(): PDO
    {
        return conexion();
    }
}
