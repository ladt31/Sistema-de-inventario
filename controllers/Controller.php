<?php
// ============================================================
// modulo/controllers/Controller.php
// Clase base abstracta para todos los controladores
// ============================================================

abstract class Controller
{
    public function __construct()
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        header('Content-Type: application/json; charset=utf-8');
    }

    /**
     * Método principal que cada controlador debe implementar.
     * Despacha la acción según $_POST['accion'].
     */
    abstract public function handle(): void;

    // ── Seguridad ────────────────────────────────────────────

    /**
     * Valida el token CSRF. Termina con error 403 si falla.
     */
    protected function validateCsrf(): void
    {
        $token = $_POST['csrf_token'] ?? '';
        if (!Security::validate($token)) {
            $this->jsonError('Token de seguridad inválido.', 403);
        }
    }

    // ── Respuestas JSON ──────────────────────────────────────

    protected function json(array $data, int $status = 200): void
    {
        http_response_code($status);
        echo json_encode($data, JSON_UNESCAPED_UNICODE);
        exit;
    }

    protected function jsonOk(string $msg, array $extra = []): void
    {
        $this->json(array_merge(['ok' => true, 'msg' => $msg], $extra));
    }

    protected function jsonError(string $msg, int $status = 422): void
    {
        $this->json(['ok' => false, 'msg' => $msg], $status);
    }

    // ── Lectura de inputs ────────────────────────────────────

    protected function post(string $key, mixed $default = ''): mixed
    {
        return $_POST[$key] ?? $default;
    }

    protected function postInt(string $key): int
    {
        return (int) ($this->post($key, 0));
    }

    protected function postString(string $key): string
    {
        return trim((string) $this->post($key, ''));
    }

    protected function postFloat(string $key): float
    {
        return (float) ($this->post($key, 0));
    }

    protected function postBool(string $key): int
    {
        return (int) filter_var($this->post($key, '0'), FILTER_VALIDATE_BOOLEAN);
    }
}
