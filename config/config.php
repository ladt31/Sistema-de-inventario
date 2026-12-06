<?php
/**
 * config/config.php
 * Configuracion central del sistema:
 *   - Constantes de conexion a la base de datos
 *   - Funcion conexion() que devuelve una instancia PDO compartida
 *   - Inicio de sesion seguro
 *
 * Cualquier pagina debe empezar con:
 *   require_once __DIR__ . '/../config/config.php';
 */

// -----------------------------------------------------------
//  Parametros de la base de datos
//  Docker los pasa como variables de entorno (docker-compose.yml);
//  sin ellas quedan los valores de XAMPP de siempre.
// -----------------------------------------------------------
if (!defined('DB_HOST'))    define('DB_HOST',    getenv('DB_HOST') ?: 'localhost');
if (!defined('DB_NAME'))    define('DB_NAME',    getenv('DB_NAME') ?: 'farmacia');
if (!defined('DB_USER'))    define('DB_USER',    getenv('DB_USER') ?: 'root');
if (!defined('DB_PASS'))    define('DB_PASS',    getenv('DB_PASS') !== false ? (string) getenv('DB_PASS') : '');
if (!defined('DB_CHARSET')) define('DB_CHARSET', 'utf8mb4');

// -----------------------------------------------------------
//  Constantes de la aplicacion
// -----------------------------------------------------------
if (!defined('APP_NAME'))      define('APP_NAME',      'Farmacia');
if (!defined('UPLOAD_DIR'))    define('UPLOAD_DIR',    __DIR__ . '/../img/productos/');
if (!defined('UPLOAD_URL'))    define('UPLOAD_URL',    'img/productos/');
if (!defined('UPLOAD_MAX_KB')) define('UPLOAD_MAX_KB', 3072);   // 3 MB
if (!defined('STOCK_MINIMO'))  define('STOCK_MINIMO',  10);

// -----------------------------------------------------------
//  Zona horaria (v5): la "tasa del dia" y las fechas de venta
//  deben calcularse con la hora local, no con la del php.ini.
// -----------------------------------------------------------
if (!defined('APP_TIMEZONE'))  define('APP_TIMEZONE',  'America/Caracas');
date_default_timezone_set(APP_TIMEZONE);

// -----------------------------------------------------------
//  Datos de la empresa que se imprimen en el ticket de venta
//  (v5). Deja en '' los que no quieras mostrar.
// -----------------------------------------------------------
if (!defined('EMPRESA_NOMBRE'))    define('EMPRESA_NOMBRE',    APP_NAME);
if (!defined('EMPRESA_RIF'))       define('EMPRESA_RIF',       '');   // Ej: 'J-12345678-9'
if (!defined('EMPRESA_DIRECCION')) define('EMPRESA_DIRECCION', '');   // Ej: 'Av. Principal, Local 4'
if (!defined('EMPRESA_TELEFONO'))  define('EMPRESA_TELEFONO',  '');   // Ej: '0212-555-0000'

// -----------------------------------------------------------
//  Datos fiscales para el reporte de ventas en PDF
//  (php/reporte_ventas_pdf.php). No cambian como se cobra.
//  - IVA_CATEGORIAS_GRAVADAS: ids de las categorias que pagan IVA
//    (ej. [6, 7] para cosmeticos o higiene). Vacio = todo exento,
//    como los medicamentos (Ley del IVA, art. 18 num. 3).
//    El precio de venta se toma con el IVA ya incluido.
//  - EMPRESA_CONTRIBUYENTE_ESPECIAL: true si el SENIAT la designo
//    sujeto pasivo especial (cambia la nota del IGTF).
// -----------------------------------------------------------
if (!defined('IVA_ALICUOTA_GENERAL'))           define('IVA_ALICUOTA_GENERAL', 16);
// v10: alícuotas que puede elegir cada producto (además de exento,
// "según su categoría" y un porcentaje personalizado)
if (!defined('IVA_ALICUOTA_REDUCIDA'))          define('IVA_ALICUOTA_REDUCIDA', 8);
if (!defined('IVA_ALICUOTA_ADICIONAL'))         define('IVA_ALICUOTA_ADICIONAL', 31);   // general + adicional (lujo)
if (!defined('IVA_CATEGORIAS_GRAVADAS'))        define('IVA_CATEGORIAS_GRAVADAS', []);
if (!defined('EMPRESA_CONTRIBUYENTE_ESPECIAL')) define('EMPRESA_CONTRIBUYENTE_ESPECIAL', false);
if (!defined('TICKET_PIE'))        define('TICKET_PIE',        '¡Gracias por su compra!');

// -----------------------------------------------------------
//  Configuracion de sesion y seguridad
// -----------------------------------------------------------
if (!defined('SESSION_TIMEOUT_MINUTES')) define('SESSION_TIMEOUT_MINUTES', 120); // 2 horas
if (!defined('MAX_LOGIN_ATTEMPTS'))      define('MAX_LOGIN_ATTEMPTS', 5);      // Intentos maximos antes de bloqueo
if (!defined('LOGIN_BLOCK_MINUTES'))     define('LOGIN_BLOCK_MINUTES', 15);    // Minutos de bloqueo
if (!defined('CHECK_STOCK_INTERVAL'))    define('CHECK_STOCK_INTERVAL', 5);    // Minutos entre chequeos de stock bajo

// -----------------------------------------------------------
//  Sesion segura
// -----------------------------------------------------------
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

// -----------------------------------------------------------
//  Conexion PDO (singleton)
// -----------------------------------------------------------
function conexion(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;dbname=%s;charset=%s',
            DB_HOST, DB_NAME, DB_CHARSET
        );
        try {
            $pdo = new PDO($dsn, DB_USER, DB_PASS, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (PDOException $e) {
            http_response_code(500);
            die(
                '<h2>No se pudo conectar a la base de datos</h2>' .
                '<p>Verifica que MySQL este encendido y que la base <code>' .
                htmlspecialchars(DB_NAME) . '</code> exista.</p>' .
                '<p>Importa el archivo <code>farmacia.sql</code> ' .
                'desde phpMyAdmin (pestania "Importar") antes de usar el sistema.</p>' .
                '<pre>' . htmlspecialchars($e->getMessage()) . '</pre>'
            );
        }
    }
    return $pdo;
}
