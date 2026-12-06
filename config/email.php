<?php
/**
 * config/email.php — Farmacia
 * Configuración de envío de correo vía Gmail SMTP (PHPMailer).
 *
 * INSTRUCCIONES:
 *   1. En tu cuenta de Google, activa la verificación en 2 pasos:
 *      https://myaccount.google.com/security
 *   2. Genera una "Contraseña de aplicación":
 *      https://myaccount.google.com/apppasswords
 *      (Nombre: "Farmacia" u otro descriptivo)
 *   3. Copia la contraseña de 16 caracteres que Google genera
 *      y pégala abajo en SMTP_PASS.
 *
 * NUNCA uses tu contraseña real de Gmail. Usa la "contraseña de aplicación".
 */

// -----------------------------------------------------------
//  Credenciales SMTP de Gmail
// -----------------------------------------------------------
if (!defined('SMTP_HOST'))      define('SMTP_HOST',      'smtp.gmail.com');
if (!defined('SMTP_PORT'))      define('SMTP_PORT',      587);
if (!defined('SMTP_USER'))      define('SMTP_USER',      'farmadescuento190@gmail.com');
if (!defined('SMTP_PASS'))      define('SMTP_PASS',      'viaaphclpfotplvp');
if (!defined('SMTP_FROM_NAME')) define('SMTP_FROM_NAME', 'Farmacia');

// -----------------------------------------------------------
//  Configuración del código de recuperación
// -----------------------------------------------------------
if (!defined('RESET_CODE_LENGTH'))   define('RESET_CODE_LENGTH',   6);     // dígitos del código
if (!defined('RESET_CODE_EXPIRES'))  define('RESET_CODE_EXPIRES',  15);    // minutos de vigencia
if (!defined('RESET_CODE_MAX_ATTEMPTS')) define('RESET_CODE_MAX_ATTEMPTS', 3); // intentos de código antes de pedir otro

// -----------------------------------------------------------
//  Función para enviar correo con PHPMailer
// -----------------------------------------------------------
if (!function_exists('enviar_correo')) {
    /**
     * Envía un correo usando Gmail SMTP.
     * @return true|string  true si se envió, o string con el error.
     */
    function enviar_correo(string $para, string $asunto, string $cuerpo_html, ?string $cuerpo_texto = null)
    {
        // Cargar PHPMailer
        $autoload = __DIR__ . '/../vendor/autoload.php';
        if (!is_file($autoload)) {
            return 'PHPMailer no está instalado. Ejecuta: php tools/composer.phar --working-dir=config/dependencies require phpmailer/phpmailer';
        }
        require_once $autoload;

        $mail = new PHPMailer\PHPMailer\PHPMailer(true);

        try {
            // Servidor SMTP
            $mail->isSMTP();
            $mail->Host       = SMTP_HOST;
            $mail->SMTPAuth   = true;
            $mail->Username   = SMTP_USER;
            $mail->Password   = SMTP_PASS;
            $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port       = SMTP_PORT;
            $mail->CharSet    = 'UTF-8';

            // Remitente y destinatario
            $mail->setFrom(SMTP_USER, SMTP_FROM_NAME);
            $mail->addAddress($para);

            // Contenido
            $mail->isHTML(true);
            $mail->Subject = $asunto;
            $mail->Body    = $cuerpo_html;
            if ($cuerpo_texto) {
                $mail->AltBody = $cuerpo_texto;
            }

            $mail->send();
            return true;
        } catch (PHPMailer\PHPMailer\Exception $e) {
            error_log('Error enviando correo: ' . $mail->ErrorInfo);
            return 'No se pudo enviar el correo: ' . $mail->ErrorInfo;
        }
    }
}

// -----------------------------------------------------------
//  Generar y enviar código de recuperación
// -----------------------------------------------------------
if (!function_exists('generar_codigo_recuperacion')) {
    /**
     * Genera un código numérico, lo guarda en la BD y lo envía por correo.
     * @return array ['ok' => bool, 'mensaje' => string]
     */
    function generar_codigo_recuperacion(int $usuario_id, string $email): array
    {
        if (SMTP_USER === '' || SMTP_PASS === '') {
            return ['ok' => false, 'mensaje' => 'El correo SMTP no está configurado. Contacta al administrador.'];
        }

        $pdo = conexion();

        // Limpiar códigos anteriores del mismo usuario (no usados)
        $pdo->prepare('DELETE FROM password_reset_codes WHERE usuario_id = :uid AND used = 0')
            ->execute([':uid' => $usuario_id]);

        // Limpiar códigos expirados de todos los usuarios
        $pdo->exec("DELETE FROM password_reset_codes WHERE expires_at < NOW()");

        // Generar código numérico
        $codigo = '';
        for ($i = 0; $i < RESET_CODE_LENGTH; $i++) {
            $codigo .= random_int(0, 9);
        }

        // Guardar en BD
        $expires = date('Y-m-d H:i:s', time() + RESET_CODE_EXPIRES * 60);
        $pdo->prepare(
            'INSERT INTO password_reset_codes (usuario_id, reset_code, reset_email, expires_at)
             VALUES (:uid, :code, :email, :exp)'
        )->execute([
            ':uid'   => $usuario_id,
            ':code'  => $codigo,
            ':email' => $email,
            ':exp'   => $expires,
        ]);

        // Preparar correo
        $nombre_app = defined('APP_NAME') ? APP_NAME : 'Farmacia';
        $minutos    = RESET_CODE_EXPIRES;

        $html = '
        <div style="font-family:Arial,Helvetica,sans-serif;max-width:480px;margin:0 auto;padding:30px 20px;">
            <div style="text-align:center;margin-bottom:25px;">
                <h1 style="color:#1E3A8A;margin:0;font-size:24px;">' . htmlspecialchars($nombre_app) . '</h1>
                <p style="color:#64748B;margin:5px 0 0;font-size:14px;">Recuperación de contraseña</p>
            </div>
            <div style="background:#F8FAFC;border:2px solid #E2E8F0;border-radius:12px;padding:25px;text-align:center;">
                <p style="color:#334155;font-size:15px;margin:0 0 20px;">
                    Recibimos una solicitud para restablecer tu contraseña.<br>
                    Usa el siguiente código para continuar:
                </p>
                <div style="background:#1E3A8A;color:#F5C400;font-size:32px;font-weight:bold;letter-spacing:8px;
                            padding:16px 24px;border-radius:10px;display:inline-block;font-family:monospace;">
                    ' . $codigo . '
                </div>
                <p style="color:#64748B;font-size:13px;margin:20px 0 0;">
                    Este código expira en <strong>' . $minutos . ' minutos</strong>.<br>
                    Si no solicitaste este cambio, ignora este correo.
                </p>
            </div>
            <p style="color:#94A3B8;font-size:11px;text-align:center;margin-top:20px;">
                Este correo fue enviado automáticamente por ' . htmlspecialchars($nombre_app) . '.<br>
                No respondas a este mensaje.
            </p>
        </div>';

        $texto = "Tu código de recuperación de contraseña es: $codigo\n"
               . "Expira en $minutos minutos.\n"
               . "Si no solicitaste este cambio, ignora este mensaje.";

        // Ocultar parte del correo para mostrar al usuario
        $partes = explode('@', $email);
        $local  = $partes[0];
        $domain = $partes[1] ?? '';
        $oculto = substr($local, 0, 2) . str_repeat('*', max(1, strlen($local) - 2)) . '@' . $domain;

        // Enviar
        $resultado = enviar_correo($email, 'Código de recuperación — ' . $nombre_app, $html, $texto);

        if ($resultado === true) {
            return ['ok' => true, 'mensaje' => 'Hemos enviado un código de verificación a ' . $oculto];
        }

        // Si falla el envío, borrar el código
        $pdo->prepare('DELETE FROM password_reset_codes WHERE usuario_id = :uid AND reset_code = :code')
            ->execute([':uid' => $usuario_id, ':code' => $codigo]);

        return ['ok' => false, 'mensaje' => $resultado];
    }
}

// -----------------------------------------------------------
//  Verificar código de recuperación
// -----------------------------------------------------------
if (!function_exists('verificar_codigo_recuperacion')) {
    /**
     * @return array ['ok' => bool, 'usuario_id' => ?int, 'mensaje' => string]
     */
    function verificar_codigo_recuperacion(string $codigo, string $email): array
    {
        $pdo  = conexion();
        $stmt = $pdo->prepare(
            'SELECT reset_id, usuario_id, expires_at, used
             FROM password_reset_codes
             WHERE reset_code = :code AND reset_email = :email
             ORDER BY created_at DESC
             LIMIT 1'
        );
        $stmt->execute([':code' => $codigo, ':email' => $email]);
        $fila = $stmt->fetch();

        if (!$fila) {
            return ['ok' => false, 'usuario_id' => null, 'mensaje' => 'Código incorrecto. Verifica e intenta de nuevo.'];
        }
        if ((int) $fila['used'] === 1) {
            return ['ok' => false, 'usuario_id' => null, 'mensaje' => 'Este código ya fue utilizado. Solicita uno nuevo.'];
        }
        if (strtotime($fila['expires_at']) < time()) {
            return ['ok' => false, 'usuario_id' => null, 'mensaje' => 'El código ha expirado. Solicita uno nuevo.'];
        }

        // Marcar como usado
        $pdo->prepare('UPDATE password_reset_codes SET used = 1 WHERE reset_id = :id')
            ->execute([':id' => $fila['reset_id']]);

        return ['ok' => true, 'usuario_id' => (int) $fila['usuario_id'], 'mensaje' => 'Código verificado correctamente.'];
    }
}
