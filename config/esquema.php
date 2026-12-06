<?php
/**
 * config/esquema.php  (v5, v6)
 * Auto-migracion del esquema de base de datos.
 *
 * La primera vez que un usuario autenticado entra al sistema se ejecutan,
 * en orden, las migraciones pendientes de sql/ (idempotentes: solo agregan
 * tablas y columnas). El resultado se recuerda en
 * configuracion.esquema_version y en la sesion, asi que el costo posterior
 * es nulo.
 */

if (!defined('ESQUEMA_VERSION')) define('ESQUEMA_VERSION', 18);

// -----------------------------------------------------------
//  Separa un archivo .sql en sentencias individuales.
//  Requiere que cada sentencia termine en ";" al final de linea.
// -----------------------------------------------------------
if (!function_exists('sentencias_sql')) {
    function sentencias_sql(string $sql): array
    {
        $lineas = [];
        foreach (preg_split('/\r?\n/', $sql) as $linea) {
            if (strpos(ltrim($linea), '--') === 0) {
                continue;   // comentario de linea completa
            }
            $lineas[] = $linea;
        }
        $partes = preg_split('/;[ \t]*(?:\n|$)/', implode("\n", $lineas));
        return array_values(array_filter(array_map('trim', $partes), fn($s) => $s !== ''));
    }
}

// -----------------------------------------------------------
//  Version del esquema registrada en la BD (0 si no existe)
// -----------------------------------------------------------
if (!function_exists('esquema_version_actual')) {
    function esquema_version_actual(): int
    {
        try {
            $st = conexion()->prepare('SELECT valor FROM configuracion WHERE clave = :c');
            $st->execute([':c' => 'esquema_version']);
            return (int) $st->fetchColumn();
        } catch (\Exception $e) {
            return 0;   // la tabla configuracion aun no existe
        }
    }
}

// -----------------------------------------------------------
//  Aplica las migraciones pendientes. Devuelve true si el
//  esquema quedo al dia. Cada archivo deja su propia marca en
//  configuracion.esquema_version al terminar.
// -----------------------------------------------------------
if (!function_exists('asegurar_esquema')) {
    function asegurar_esquema(): bool
    {
        if (($_SESSION['esquema_version'] ?? 0) >= ESQUEMA_VERSION) {
            return true;
        }
        $actual = esquema_version_actual();
        if ($actual >= ESQUEMA_VERSION) {
            $_SESSION['esquema_version'] = ESQUEMA_VERSION;
            return true;
        }

        $migraciones = [
            5 => 'migracion_v5.sql',
            6 => 'migracion_v6.sql',   // pagos mixtos y vuelto
            // 7 no existe: la base de farmadescuentov10 ya trae esa marca
            8 => 'migracion_v8.sql',   // claves primarias, columnas y datos reparados
            9 => 'migracion_v9.sql',   // historial de correcciones de entradas
            10 => 'migracion_v10.sql', // IVA por producto y venta por paquete o unidad
            11 => 'migracion_v11.sql', // formas de pago configurables
            12 => 'migracion_v12.sql', // IVA propio de cada categoría
            13 => 'migracion_v13.sql', // códigos de recuperación por email
            14 => 'migracion_v14.sql', // medicamentos desactivables y códigos con hash
            15 => 'migracion_v15.sql', // stock de estante vs almacén y baja automática
            16 => 'migracion_v16.sql', // bitácora de auditoría de procesos y ediciones
            17 => 'migracion_v17.sql', // directorio de clientes (cédula/RIF + nombre)
            18 => 'migracion_v18.sql', // categorías deshabilitables, motivo de baja,
                                       // capacidad de estante y reserva temporal de stock
        ];

        $pdo = conexion();
        foreach ($migraciones as $version => $nombre) {
            if ($actual >= $version) {
                continue;
            }
            $archivo = __DIR__ . '/../sql/' . $nombre;
            if (!is_file($archivo)) {
                error_log('Farmacia: falta sql/' . $nombre);
                $_SESSION['esquema_error'] = 'Falta el archivo sql/' . $nombre;
                return false;
            }
            try {
                foreach (sentencias_sql((string) file_get_contents($archivo)) as $sentencia) {
                    $pdo->exec($sentencia);
                }
            } catch (\Exception $e) {
                error_log('Farmacia: fallo la migracion v' . $version . ': ' . $e->getMessage());
                $_SESSION['esquema_error'] = 'sql/' . $nombre . ': ' . $e->getMessage();
                return false;
            }
        }

        unset($_SESSION['esquema_error']);
        $_SESSION['esquema_version'] = ESQUEMA_VERSION;
        return true;
    }
}

// Compatibilidad: nombre anterior
if (!function_exists('asegurar_esquema_v5')) {
    function asegurar_esquema_v5(): bool
    {
        return asegurar_esquema();
    }
}
