<?php
// modulo/config/Security.php


class Security
{
    private const SESSION_KEY = 'mod_csrf';

    /**
     * Genera (o recupera) el token CSRF de la sesión.
     */
    public static function token(): string
    {
        if (empty($_SESSION[self::SESSION_KEY])) {
            $_SESSION[self::SESSION_KEY] = bin2hex(random_bytes(32));
        }
        return $_SESSION[self::SESSION_KEY];
    }

    /**
     * Valida el token CSRF recibido contra el almacenado.
     */
    public static function validate(string $token): bool
    {
        return isset($_SESSION[self::SESSION_KEY])
            && hash_equals($_SESSION[self::SESSION_KEY], $token);
    }

    /**
     * Escapa caracteres HTML para prevenir XSS.
     */
    public static function e(string $val): string
    {
        return htmlspecialchars($val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
