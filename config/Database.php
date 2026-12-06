<?php
// modulo/config/Database.php


class Database
{
    private static ?PDO $instance = null;

    private static array $config = [];

    // Impedir instanciación directa y clonación
    private function __construct() {}
    private function __clone()    {}

    /**
     * Mismos datos de conexión que el sistema principal: las
     * constantes DB_* de config/config.php si ya están cargadas,
     * si no las variables de entorno (Docker) y, por último, XAMPP.
     */
    private static function cargarConfig(): void
    {
        $dato = function (string $clave, string $defecto): string {
            if (defined($clave)) return (string) constant($clave);
            $env = getenv($clave);
            return $env !== false ? (string) $env : $defecto;
        };
        self::$config = [
            'host'    => $dato('DB_HOST', 'localhost'),
            'name'    => $dato('DB_NAME', 'farmacia'),
            'user'    => $dato('DB_USER', 'root'),
            'pass'    => $dato('DB_PASS', ''),
            'charset' => 'utf8mb4',
        ];
    }

    /**
     * Retorna la instancia PDO (crea una si no existe).
     */
    public static function getInstance(): PDO
    {
        if (self::$instance === null) {
            self::cargarConfig();
            $dsn = sprintf(
                'mysql:host=%s;dbname=%s;charset=%s',
                self::$config['host'],
                self::$config['name'],
                self::$config['charset']
            );

            try {
                self::$instance = new PDO($dsn, self::$config['user'], self::$config['pass'], [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                ]);
            } catch (PDOException $e) {
                error_log('Database error: ' . $e->getMessage());
                http_response_code(500);
                echo json_encode(['ok' => false, 'msg' => 'Error de conexión a la base de datos.']);
                exit;
            }
        }

        return self::$instance;
    }
}
