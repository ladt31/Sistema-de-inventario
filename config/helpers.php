<?php
/**
 * config/helpers.php
 * Funciones de utilidad: validacion, escape, formato, manejo de imagenes y mensajes flash.
 */
require_once __DIR__ . '/auth.php';

// -----------------------------------------------------------
//  Escape de salida (XSS)
// -----------------------------------------------------------
if (!function_exists('e')) {
    function e(?string $valor): string
    {
        return htmlspecialchars($valor ?? '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

// -----------------------------------------------------------
//  Limpieza basica de entrada
// -----------------------------------------------------------
if (!function_exists('limpiar')) {
    function limpiar(string $cadena): string
    {
        return trim(stripslashes($cadena));
    }
}
if (!function_exists('limpiar_cadena')) {
    function limpiar_cadena(string $cadena): string
    {
        return limpiar($cadena);
    }
}

// -----------------------------------------------------------
//  Validacion por expresion regular completa
// -----------------------------------------------------------
if (!function_exists('valida_regex')) {
    function valida_regex(string $patron, string $valor): bool
    {
        return (bool) preg_match('/^' . $patron . '$/u', $valor);
    }
}

// Compatibilidad: verificar_datos (devuelve TRUE si NO coincide, es decir, si hay error)
if (!function_exists('verificar_datos')) {
    function verificar_datos(string $filtro, string $cadena): bool
    {
        return !preg_match('/^' . $filtro . '$/u', $cadena);
    }
}

// Compatibilidad: mostrar_error
if (!function_exists('mostrar_error')) {
    function mostrar_error(string $mensaje): void
    {
        echo '<div class="alert alert-danger notification is-danger is-light">
                <strong>Ocurrió un error</strong><br>
                ' . e($mensaje) . '
              </div>';
    }
}

// -----------------------------------------------------------
//  Formato de moneda
// -----------------------------------------------------------
if (!function_exists('moneda')) {
    function moneda($cantidad): string
    {
        return '$' . number_format((float) $cantidad, 2, '.', ',');
    }
}

// -----------------------------------------------------------
//  Renombrado seguro de archivos subidos
// -----------------------------------------------------------
if (!function_exists('nombre_seguro_archivo')) {
    function nombre_seguro_archivo(string $base): string
    {
        $base = strtolower($base);
        $base = preg_replace('/[^a-z0-9]+/u', '_', $base);
        $base = trim($base, '_');
        if ($base === '') {
            $base = 'archivo';
        }
        return $base . '_' . bin2hex(random_bytes(4));
    }
}

// -----------------------------------------------------------
//  Subida y validacion de imagenes (devuelve nombre o '')
// -----------------------------------------------------------
if (!function_exists('procesar_imagen')) {
    function procesar_imagen(array $file, string $nombre_logico, ?string &$error = null): string
    {
        if (!isset($file['name']) || $file['name'] === '' || $file['size'] <= 0) {
            return '';
        }
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $error = 'Error al subir la imagen (codigo ' . (int) $file['error'] . ').';
            return '';
        }

        $tipos = ['image/jpeg' => '.jpg', 'image/png' => '.png'];
        $mime  = mime_content_type($file['tmp_name']);
        if (!isset($tipos[$mime])) {
            $error = 'Formato de imagen no permitido (solo JPG o PNG).';
            return '';
        }
        if ($file['size'] / 1024 > UPLOAD_MAX_KB) {
            $error = 'La imagen supera el tamano maximo permitido (' . UPLOAD_MAX_KB . ' KB).';
            return '';
        }

        if (!is_dir(UPLOAD_DIR) && !mkdir(UPLOAD_DIR, 0777, true)) {
            $error = 'No se pudo crear el directorio de imagenes.';
            return '';
        }

        $final = nombre_seguro_archivo($nombre_logico) . $tipos[$mime];
        if (!move_uploaded_file($file['tmp_name'], UPLOAD_DIR . $final)) {
            $error = 'No se pudo guardar la imagen subida.';
            return '';
        }
        return $final;
    }
}

// -----------------------------------------------------------
//  Eliminar imagen del disco (si existe)
// -----------------------------------------------------------
if (!function_exists('eliminar_imagen')) {
    function eliminar_imagen(?string $nombre): void
    {
        if (!$nombre) {
            return;
        }
        $ruta = UPLOAD_DIR . $nombre;
        if (is_file($ruta)) {
            @unlink($ruta);
        }
    }
}

// -----------------------------------------------------------
//  Sistema de mensajes flash
// -----------------------------------------------------------
if (!function_exists('flash')) {
    function flash(string $tipo, string $mensaje): void
    {
        $_SESSION['flash'][] = ['tipo' => $tipo, 'mensaje' => $mensaje];
    }
}

if (!function_exists('render_flash')) {
    function render_flash(): string
    {
        if (empty($_SESSION['flash'])) {
            return '';
        }
        // ── Marcar como renderizado para evitar duplicados ──
        if (isset($_SESSION['flash_rendered'])) {
            unset($_SESSION['flash']);
            return '';
        }
        $_SESSION['flash_rendered'] = true;
        $html = '';
        foreach ($_SESSION['flash'] as $f) {
            $tipo = e($f['tipo']);
            // Mapeo por si el tipo viene como 'error' en vez de 'danger'
            if ($tipo === 'error') $tipo = 'danger';
            
            $icono = '';
            if ($tipo === 'success') $icono = '<i class="fas fa-check-circle me-2"></i>';
            elseif ($tipo === 'danger') $icono = '<i class="fas fa-exclamation-circle me-2"></i>';
            elseif ($tipo === 'warning') $icono = '<i class="fas fa-exclamation-triangle me-2"></i>';
            elseif ($tipo === 'info') $icono = '<i class="fas fa-info-circle me-2"></i>';

            $html .= '<div class="alert alert-' . $tipo . ' alert-dismissible fade show shadow-sm d-flex align-items-center fd-flash-message" role="alert" style="border-radius: var(--borde-radio);">'
                  .  '<div>' . $icono . e($f['mensaje']) . '</div>'
                  .  '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>'
                  .  '</div>';
        }
        
        $html .= '<script>
        document.addEventListener("DOMContentLoaded", function() {
            setTimeout(function() {
                var alerts = document.querySelectorAll(".fd-flash-message");
                alerts.forEach(function(alert) {
                    if (typeof bootstrap !== "undefined" && bootstrap.Alert) {
                        var bsAlert = bootstrap.Alert.getInstance(alert) || new bootstrap.Alert(alert);
                        bsAlert.close();
                    } else {
                        alert.style.transition = "opacity 0.5s ease";
                        alert.style.opacity = "0";
                        setTimeout(function() { alert.remove(); }, 500);
                    }
                });
            }, 4000);
        });
        </script>';
        
        unset($_SESSION['flash'], $_SESSION['flash_rendered']);
        return $html;
    }
}

// -----------------------------------------------------------
//  Token CSRF
// -----------------------------------------------------------
if (!function_exists('csrf_token')) {
    function csrf_token(): string
    {
        if (empty($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf'];
    }
}

if (!function_exists('csrf_validar')) {
    function csrf_validar(?string $token): bool
    {
        return !empty($_SESSION['csrf'])
            && is_string($token)
            && hash_equals($_SESSION['csrf'], $token);
    }
}

if (!function_exists('csrf_input')) {
    function csrf_input(): string
    {
        return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
    }
}

// -----------------------------------------------------------
//  Redireccion segura
// -----------------------------------------------------------
if (!function_exists('redirigir')) {
    function redirigir(string $url): void
    {
        if (!headers_sent()) {
            header('Location: ' . $url);
            exit;
        }
        // Fallback JS redirect when called after output has started
        echo '<script>window.location.href = ' . json_encode($url) . ';</script>';
        echo '<noscript><meta http-equiv="refresh" content="0;url=' . e($url) . '"></noscript>';
        exit;
    }
}

// -----------------------------------------------------------
//  Obtener tasa de cambio global (desde configuracion)
//  Cache simple en memoria para evitar consultas repetitivas
// -----------------------------------------------------------
if (!function_exists('obtener_tasa_cambio_global')) {
    function obtener_tasa_cambio_global(): float
    {
        static $cache = null;
        if ($cache === null) {
            try {
                $stmt = conexion()->prepare('SELECT valor FROM configuracion WHERE clave = :c');
                $stmt->execute([':c' => 'tasa_cambio']);
                $v = $stmt->fetchColumn();
                $cache = $v !== false ? (float) $v : 36.50;
            } catch (\Exception $e) {
                $cache = 36.50;
            }
        }
        return $cache;
    }
}

// -----------------------------------------------------------
//  Guardar tasa de cambio global (en configuracion)
// -----------------------------------------------------------
if (!function_exists('guardar_tasa_cambio_global')) {
    function guardar_tasa_cambio_global(float $tasa): void
    {
        $pdo = conexion();
        $pdo->prepare(
            'INSERT INTO configuracion (clave, valor) VALUES (:c, :v)
             ON DUPLICATE KEY UPDATE valor = :v2'
        )->execute([
            ':c'  => 'tasa_cambio',
            ':v'  => (string) $tasa,
            ':v2' => (string) $tasa,
        ]);
    }
}

// -----------------------------------------------------------
//  Configuración genérica clave/valor (tabla configuracion)
// -----------------------------------------------------------
if (!function_exists('guardar_config')) {
    function guardar_config(string $clave, string $valor): void
    {
        conexion()->prepare(
            'INSERT INTO configuracion (clave, valor) VALUES (:c, :v)
             ON DUPLICATE KEY UPDATE valor = :v2'
        )->execute([':c' => $clave, ':v' => $valor, ':v2' => $valor]);
    }
}
if (!function_exists('obtener_config')) {
    function obtener_config(string $clave, ?string $def = null): ?string
    {
        try {
            $stmt = conexion()->prepare('SELECT valor FROM configuracion WHERE clave = :c');
            $stmt->execute([':c' => $clave]);
            $v = $stmt->fetchColumn();
            return $v !== false ? (string) $v : $def;
        } catch (\Exception $e) {
            return $def;
        }
    }
}

// -----------------------------------------------------------
//  Datos fiscales de la empresa (modulo Gestion > Configuracion)
//  Lo guardado en la tabla configuracion (claves empresa_*) manda;
//  si no hay nada guardado se usan las constantes de config.php.
//  Los usan el ticket y el reporte de ventas en PDF.
// -----------------------------------------------------------
if (!function_exists('empresa_datos')) {
    function empresa_datos(): array
    {
        static $datos = null;
        if ($datos !== null) {
            return $datos;
        }
        $guardado = [];
        try {
            $st = conexion()->query("SELECT clave, valor FROM configuracion WHERE clave LIKE 'empresa\\_%'");
            foreach ($st->fetchAll() as $f) {
                $guardado[$f['clave']] = (string) $f['valor'];
            }
        } catch (\Exception $e) {
            // Sin tabla o sin conexion: quedan las constantes
        }
        // v12: el IVA de cada categoría vive en la tabla categoria; aquí
        // quedan las que pagan algo, por compatibilidad
        $cats = array_keys(array_filter(categorias_iva(), fn($c) => $c['pct'] > 0));
        if (!$cats && isset($guardado['empresa_iva_categorias'])) {
            $cats = explode(',', $guardado['empresa_iva_categorias']);
        }

        return $datos = [
            'nombre'    => ($guardado['empresa_nombre'] ?? '') !== '' ? $guardado['empresa_nombre'] : EMPRESA_NOMBRE,
            'rif'       => $guardado['empresa_rif']       ?? EMPRESA_RIF,
            'domicilio' => $guardado['empresa_domicilio'] ?? EMPRESA_DIRECCION,
            'telefono'  => $guardado['empresa_telefono']  ?? EMPRESA_TELEFONO,
            'especial'  => isset($guardado['empresa_especial'])
                ? $guardado['empresa_especial'] === '1'
                : (defined('EMPRESA_CONTRIBUYENTE_ESPECIAL') && EMPRESA_CONTRIBUYENTE_ESPECIAL),
            'iva_categorias' => array_values(array_filter(array_map('intval', $cats))),
        ];
    }
}

// v13: tipos de RIF. Las personas naturales (V, E) usan su cédula, que
// puede tener de 5 a 8 números: el RIF la completa con ceros a la
// izquierda hasta 8 (cédula 5.123.456 → V-05123456-7).
if (!function_exists('rif_tipos')) {
    function rif_tipos(): array
    {
        return [
            'V' => 'Persona natural venezolana',
            'E' => 'Persona natural extranjera',
            'J' => 'Persona jurídica (empresa o sociedad)',
            'G' => 'Gobierno u organismo público',
            'C' => 'Consejo comunal u organización comunal',
            'P' => 'Pasaporte',
        ];
    }
}

// RIF venezolano en formato uniforme: "j123456789" -> "J-12345678-9",
// "V-5123456-7" -> "V-05123456-7". Acepta guiones, puntos o espacios.
// El último número es el dígito verificador. Devuelve null si no tiene
// forma de RIF (letra V/E/J/G/C/P, de 5 a 8 números y el dígito).
if (!function_exists('normalizar_rif')) {
    function normalizar_rif(string $rif): ?string
    {
        $s = strtoupper(trim($rif));
        if (preg_match('/^([VEJPGC])[\s.\-]*(\d[\d.\s]*?)[\s\-]+(\d)$/', $s, $m)) {
            // Con separador antes del dígito verificador: V-5123456-7, J 31.508.486 4
            [$letra, $numero, $dv] = [$m[1], preg_replace('/\D/', '', $m[2]), $m[3]];
        } else {
            // Todo junto: J315084864, V51234567 (el último es el dígito)
            $r = preg_replace('/[\s.\-]/', '', $s);
            if (!preg_match('/^([VEJPGC])(\d{6,9})$/', $r, $m)) {
                return null;
            }
            [$letra, $numero, $dv] = [$m[1], substr($m[2], 0, -1), substr($m[2], -1)];
        }
        if (strlen($numero) < 5 || strlen($numero) > 8) {
            return null;
        }
        return $letra . '-' . str_pad($numero, 8, '0', STR_PAD_LEFT) . '-' . $dv;
    }
}

// Digito verificador del RIF (calculo del SENIAT, modulo 11):
// letra V=1, E=2, J=3, P=4, G=5 por 4, y los 8 numeros por 3,2,7,6,5,4,3,2.
// Comprobado con RIF reales: V-11350296-3, G-20000110-0, J-00002967-9.
// Devuelve null si la letra no tiene valor conocido (C, de comunas).
if (!function_exists('rif_digito_verificador')) {
    function rif_digito_verificador(string $letra, string $ocho_digitos): ?int
    {
        $valores = ['V' => 1, 'E' => 2, 'J' => 3, 'P' => 4, 'G' => 5];
        $letra   = strtoupper($letra);
        if (!isset($valores[$letra]) || !preg_match('/^\d{8}$/', $ocho_digitos)) {
            return null;
        }
        $pesos = [3, 2, 7, 6, 5, 4, 3, 2];
        $suma  = $valores[$letra] * 4;
        foreach (str_split($ocho_digitos) as $i => $d) {
            $suma += (int) $d * $pesos[$i];
        }
        $digito = 11 - ($suma % 11);
        return $digito >= 10 ? 0 : $digito;
    }
}

// Valida un RIF completo: formato y dígito verificador.
// Devuelve ['ok' => bool, 'aviso' => bool, 'normalizado' => 'J-12345678-9'|null,
//           'tipo' => 'Persona jurídica…', 'mensaje' => texto]
//   ok = false     → el formato no es de RIF: no se guarda.
//   aviso = true   → formato correcto pero el dígito verificador no coincide
//                    con el cálculo del SENIAT: se AVISA y se permite guardar
//                    (v13: así se puede registrar un RIF aunque no cuadre).
if (!function_exists('validar_rif')) {
    function validar_rif(string $rif): array
    {
        // Persona natural que escribe solo su cédula (V-12345678, E 1.234.567):
        // su RIF es la cédula con 8 cifras más el dígito calculado, así que se completa
        $compacto = preg_replace('/[\s.]/', '', strtoupper(trim($rif)));
        if (preg_match('/^([VE])-?(\d{5,8})$/', $compacto, $c)) {
            $ocho = str_pad($c[2], 8, '0', STR_PAD_LEFT);
            $n    = $c[1] . '-' . $ocho . '-' . rif_digito_verificador($c[1], $ocho);
            return ['ok' => true, 'aviso' => false, 'normalizado' => $n, 'tipo' => rif_tipos()[$c[1]],
                    'mensaje' => rif_tipos()[$c[1]] . ': se completó el dígito verificador a partir de la cédula → ' . $n . '.'];
        }
        $n = normalizar_rif($rif);
        if ($n === null) {
            return ['ok' => false, 'aviso' => false, 'normalizado' => null, 'tipo' => '',
                    'mensaje' => 'Formato inválido. Escribe la letra (V o E persona natural, J persona jurídica, '
                               . 'G gobierno, C comunal, P pasaporte), el número (de 5 a 8 cifras) y el dígito '
                               . 'verificador. Ejemplos: J-12345678-9, V-5123456-8.'];
        }
        [$letra, $ocho, $dv] = explode('-', $n);
        $tipo     = rif_tipos()[$letra] ?? '';
        $esperado = rif_digito_verificador($letra, $ocho);
        if ($esperado !== null && $esperado !== (int) $dv) {
            return ['ok' => true, 'aviso' => true, 'normalizado' => $n, 'tipo' => $tipo,
                    'mensaje' => $tipo . '. Según el cálculo del SENIAT el dígito verificador de ' . $letra . '-' . $ocho
                               . ' sería ' . $esperado . ', no ' . $dv . '. Revisa que esté bien escrito; '
                               . 'si es correcto, se puede guardar igual.'];
        }
        return ['ok' => true, 'aviso' => false, 'normalizado' => $n, 'tipo' => $tipo,
                'mensaje' => $tipo . ($esperado === null ? ': formato válido (el dígito de los RIF «C» no se puede comprobar).'
                                                         : ': RIF válido.')];
    }
}

// -----------------------------------------------------------
//  Consultar la tasa oficial del BCV desde una API pública
//  (ve.dolarapi.com). Devuelve float o null si falla la red.
// -----------------------------------------------------------
if (!function_exists('consultar_tasa_bcv')) {
    function consultar_tasa_bcv(): ?float
    {
        $url  = 'https://ve.dolarapi.com/v1/dolares/oficial';
        $json = null;

        // 1) Intento con cURL (con timeout corto para no bloquear la página)
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_TIMEOUT        => 6,
                CURLOPT_SSL_VERIFYPEER => false,  // XAMPP suele no traer CA bundle
                CURLOPT_USERAGENT      => 'Farmacia/1.0',
            ]);
            $resp = curl_exec($ch);
            if ($resp !== false) {
                $json = $resp;
            }
            curl_close($ch);
        }

        // 2) Fallback con file_get_contents
        if ($json === null && ini_get('allow_url_fopen')) {
            $ctx  = stream_context_create(['http' => ['timeout' => 6]]);
            $resp = @file_get_contents($url, false, $ctx);
            if ($resp !== false) {
                $json = $resp;
            }
        }

        if (!$json) {
            return null;
        }
        $data = json_decode($json, true);
        if (!is_array($data)) {
            return null;
        }
        // El BCV oficial llega en "promedio"; respaldo en venta/compra
        $tasa = $data['promedio'] ?? $data['venta'] ?? $data['compra'] ?? null;
        if ($tasa === null || !is_numeric($tasa) || (float) $tasa <= 0) {
            return null;
        }
        return round((float) $tasa, 2);
    }
}

// -----------------------------------------------------------
//  Actualizar la tasa global desde el BCV. Devuelve la nueva
//  tasa, o null si la red falló (conserva la tasa anterior).
// -----------------------------------------------------------
if (!function_exists('actualizar_tasa_cambio_bcv')) {
    function actualizar_tasa_cambio_bcv(): ?float
    {
        $tasa = consultar_tasa_bcv();
        if ($tasa === null) {
            return null;
        }
        guardar_tasa_cambio_global($tasa);
        guardar_config('tasa_cambio_fecha',  date('Y-m-d H:i:s'));
        guardar_config('tasa_cambio_origen', 'BCV (automatica)');
        // v5: dejar constancia en el historial de Tasacion
        registrar_tasa_historial($tasa, 'BCV (automatica)', null, $_SESSION['usuario']['id'] ?? null);
        return $tasa;
    }
}

// -----------------------------------------------------------
//  TASACION (v5)
//  La tasa vigente sigue guardada en configuracion.tasa_cambio
//  (todo el sistema la lee con obtener_tasa_cambio_global()).
//  Estas funciones agregan: modo manual/automatico e historial.
//  SOLO el modulo de Tasacion (administradores) debe llamarlas.
// -----------------------------------------------------------

// Modo de la tasa: 'auto' (BCV cada 12 h) o 'manual' (la fija el admin)
if (!function_exists('tasa_modo')) {
    function tasa_modo(): string
    {
        return obtener_config('tasa_cambio_modo', 'auto') === 'manual' ? 'manual' : 'auto';
    }
}

// Agregar una fila al historial de tasas (no cambia la tasa vigente)
if (!function_exists('registrar_tasa_historial')) {
    function registrar_tasa_historial(float $tasa, string $origen, ?string $nota = null, ?int $usuario_id = null): void
    {
        try {
            conexion()->prepare(
                'INSERT INTO tasa_cambio_historial (tasa_fecha, tasa_valor, tasa_origen, tasa_nota, usuario_id)
                 VALUES (:f, :v, :o, :n, :u)'
            )->execute([
                ':f' => date('Y-m-d'),
                ':v' => $tasa,
                ':o' => mb_substr($origen, 0, 40),
                ':n' => ($nota !== null && $nota !== '') ? mb_substr($nota, 0, 255) : null,
                ':u' => $usuario_id,
            ]);
        } catch (\Exception $e) {
            error_log('Error registrando historial de tasa: ' . $e->getMessage());
        }
    }
}

// Fijar la tasa del dia: actualiza la tasa vigente y el historial
if (!function_exists('fijar_tasa_cambio')) {
    function fijar_tasa_cambio(float $tasa, string $origen, ?string $nota = null, ?int $usuario_id = null): void
    {
        guardar_tasa_cambio_global($tasa);
        guardar_config('tasa_cambio_fecha',  date('Y-m-d H:i:s'));
        guardar_config('tasa_cambio_origen', $origen);
        registrar_tasa_historial($tasa, $origen, $nota, $usuario_id);
    }
}

// ¿La tasa vigente fue registrada hoy?
if (!function_exists('tasa_es_de_hoy')) {
    function tasa_es_de_hoy(): bool
    {
        $fecha = obtener_config('tasa_cambio_fecha');
        return $fecha && date('Y-m-d', strtotime($fecha)) === date('Y-m-d');
    }
}

// -----------------------------------------------------------
//  Tasa automática: si la última actualización tiene más de
//  $horas, intenta refrescarla desde el BCV; si no, usa la
//  guardada. Nunca lanza error: ante fallo de red, devuelve
//  la última tasa conocida.
// -----------------------------------------------------------
if (!function_exists('tasa_cambio_auto')) {
    function tasa_cambio_auto(int $horas = 12): float
    {
        // v5: en modo manual manda la tasa que fijo el administrador
        if (tasa_modo() === 'manual') {
            return obtener_tasa_cambio_global();
        }
        $fecha = obtener_config('tasa_cambio_fecha');
        $vieja = true;
        if ($fecha) {
            $ts = strtotime($fecha);
            if ($ts && (time() - $ts) < $horas * 3600) {
                $vieja = false;
            }
        }
        if ($vieja) {
            $nueva = actualizar_tasa_cambio_bcv();
            if ($nueva !== null) {
                return $nueva;
            }
        }
        return obtener_tasa_cambio_global();
    }
}

// -----------------------------------------------------------
//  Formatear Bolívares (Bs.)
// -----------------------------------------------------------
if (!function_exists('moneda_bs')) {
    function moneda_bs($cantidad): string
    {
        return 'Bs. ' . number_format((float) $cantidad, 2, ',', '.');
    }
}

// -----------------------------------------------------------
//  Listar categorias (cache simple en memoria)
// -----------------------------------------------------------
if (!function_exists('listar_categorias')) {
    /**
     * Categorías para los selectores. Por defecto solo las ACTIVAS
     * (v18): las deshabilitadas se conservan con su historial pero no se
     * ofrecen al clasificar. Pasar false trae también las deshabilitadas
     * (las usa Gestión › Configuración para el IVA).
     */
    function listar_categorias(bool $solo_activas = true): array
    {
        static $cache = [];
        $clave = $solo_activas ? 'activas' : 'todas';
        if (!isset($cache[$clave])) {
            $sql = 'SELECT categoria_id, categoria_nombre FROM categoria';
            if ($solo_activas) {
                $sql .= ' WHERE categoria_activo = 1';
            }
            $cache[$clave] = conexion()
                ->query($sql . ' ORDER BY categoria_nombre')
                ->fetchAll();
        }
        return $cache[$clave];
    }
}

// -----------------------------------------------------------
//  FORMAS DE PAGO (v11): tabla metodo_pago, configurable en
//  Gestion > Configuracion > Formas de pago (agregar, editar,
//  activar, desactivar). Si la tabla aun no existe, se usan las 6
//  originales. Cada forma de pago tiene: moneda (USD o BS), si es
//  efectivo (genera vuelto), si sirve para entregar el vuelto, y si
//  pide referencia (numerica o alfanumerica, con largo minimo y maximo).
// -----------------------------------------------------------
if (!function_exists('metodos_pago_tabla')) {
    function metodos_pago_tabla(bool $recargar = false): array
    {
        static $cache = null;
        if ($cache !== null && !$recargar) {
            return $cache;
        }
        $f = fn($c, $n, $mon, $ef, $vu, $ref, $tipo, $min, $max, $ico, $ord) => [
            'metodo_codigo' => $c, 'metodo_nombre' => $n, 'moneda' => $mon, 'es_efectivo' => $ef,
            'permite_vuelto' => $vu, 'lleva_referencia' => $ref, 'ref_tipo' => $tipo, 'ref_min' => $min,
            'ref_max' => $max, 'icono' => $ico, 'activo' => 1, 'orden' => $ord, 'sistema' => 1,
        ];
        $originales = [
            $f('EFECTIVO_USD', 'Efectivo ($)', 'USD', 1, 1, 0, 'numerica', 4, 20, 'fas fa-money-bill-wave', 10),
            $f('EFECTIVO_BS', 'Efectivo (Bs.)', 'BS', 1, 1, 0, 'numerica', 4, 20, 'fas fa-coins', 20),
            $f('PAGO_MOVIL', 'Pago Móvil', 'BS', 0, 1, 1, 'numerica', 4, 20, 'fas fa-mobile-screen-button', 30),
            $f('TRANSFERENCIA', 'Transferencia', 'BS', 0, 0, 1, 'numerica', 4, 20, 'fas fa-building-columns', 40),
            $f('PUNTO_VENTA', 'Punto de venta (tarjeta)', 'BS', 0, 0, 1, 'numerica', 4, 12, 'fas fa-credit-card', 50),
            $f('ZELLE', 'Zelle', 'USD', 0, 0, 1, 'alfanumerica', 6, 30, 'fas fa-bolt', 60),
        ];
        $filas = [];
        try {
            $filas = conexion()->query('SELECT * FROM metodo_pago ORDER BY orden, metodo_nombre')->fetchAll();
        } catch (\Exception $e) {
            $filas = [];   // la migracion v11 aun no se aplico
        }
        $cache = [];
        foreach ($filas ?: $originales as $fila) {
            $cache[$fila['metodo_codigo']] = $fila;
        }
        return $cache;
    }
}

// Todas las formas de pago (activas o no): codigo => nombre.
// SIN_ESPECIFICAR solo existe para las ventas anteriores a v5 y MIXTO
// es el resumen de una venta cobrada con varios metodos.
if (!function_exists('metodos_pago')) {
    function metodos_pago(bool $incluir_sin_especificar = false): array
    {
        $lista = array_map(fn($m) => $m['metodo_nombre'], metodos_pago_tabla());
        if ($incluir_sin_especificar) {
            $lista['MIXTO']           = 'Pago mixto';
            $lista['SIN_ESPECIFICAR'] = 'Sin especificar';
        }
        return $lista;
    }
}
if (!function_exists('metodo_pago_etiqueta')) {
    function metodo_pago_etiqueta(?string $codigo): string
    {
        return metodos_pago(true)[$codigo ?? ''] ?? 'Sin especificar';
    }
}
// Solo las ACTIVAS (las que aparecen en la pantalla de cobro); nunca vacio
if (!function_exists('metodos_pago_activos')) {
    function metodos_pago_activos(): array
    {
        $activos = [];
        foreach (metodos_pago_tabla() as $codigo => $m) {
            if ((int) $m['activo'] === 1) {
                $activos[$codigo] = $m['metodo_nombre'];
            }
        }
        return $activos ?: metodos_pago();
    }
}
// Cada metodo se cobra en SU moneda: el monto se escribe en dolares o en bolivares
if (!function_exists('metodo_pago_moneda')) {
    function metodo_pago_moneda(string $codigo): string
    {
        return (metodos_pago_tabla()[$codigo]['moneda'] ?? 'BS') === 'USD' ? 'USD' : 'BS';
    }
}
// Solo el efectivo genera vuelto
if (!function_exists('metodo_pago_es_efectivo')) {
    function metodo_pago_es_efectivo(string $codigo): bool
    {
        return (int) (metodos_pago_tabla()[$codigo]['es_efectivo'] ?? 0) === 1;
    }
}
if (!function_exists('metodo_pago_lleva_referencia')) {
    function metodo_pago_lleva_referencia(string $codigo): bool
    {
        return (int) (metodos_pago_tabla()[$codigo]['lleva_referencia'] ?? 0) === 1;
    }
}
// Formas en que la caja puede ENTREGAR el vuelto (activas y marcadas para vuelto)
if (!function_exists('metodos_vuelto')) {
    function metodos_vuelto(): array
    {
        $lista = [];
        foreach (metodos_pago_tabla() as $codigo => $m) {
            if ((int) $m['permite_vuelto'] === 1 && (int) $m['activo'] === 1) {
                $lista[$codigo] = $m['metodo_nombre'];
            }
        }
        if (!$lista) {   // al menos el efectivo
            foreach (metodos_pago_tabla() as $codigo => $m) {
                if ((int) $m['es_efectivo'] === 1) $lista[$codigo] = $m['metodo_nombre'];
            }
        }
        return $lista;
    }
}

// Regla de la referencia de una forma de pago (obligatoria si la lleva):
//   ['patron' => regex PHP, 'js' => regex para el navegador, 'texto' => ayuda]
if (!function_exists('referencia_regla')) {
    function referencia_regla(string $metodo): ?array
    {
        $m = metodos_pago_tabla()[$metodo] ?? null;
        if (!$m || (int) $m['lleva_referencia'] !== 1) {
            return null;
        }
        $min = max(1, (int) $m['ref_min']);
        $max = max($min, (int) $m['ref_max']);
        if ($m['ref_tipo'] === 'alfanumerica') {
            $js    = '^[A-Za-z0-9]{' . $min . ',' . $max . '}$';
            $texto = 'letras y números, de ' . $min . ' a ' . $max . ' caracteres, sin espacios';
        } else {
            $js    = '^\d{' . $min . ',' . $max . '}$';
            $texto = 'solo números, de ' . $min . ' a ' . $max . ' dígitos';
        }
        return ['patron' => '/' . $js . '/', 'js' => $js, 'texto' => $texto];
    }
}

// Error de una referencia de pago (formato), o null si esta bien.
if (!function_exists('referencia_error')) {
    function referencia_error(string $metodo, string $referencia): ?string
    {
        $regla = referencia_regla($metodo);
        if ($regla === null) {
            return null;
        }
        $etiqueta = metodo_pago_etiqueta($metodo);
        if ($referencia === '') {
            return 'Escribe la referencia de ' . $etiqueta . '.';
        }
        if (!preg_match($regla['patron'], $referencia)) {
            return 'La referencia de ' . $etiqueta . ' no es válida: ' . $regla['texto'] . '.';
        }
        return null;
    }
}

// ¿Esa referencia ya se uso en otra venta con el mismo metodo?
// Devuelve el codigo de esa venta, o null.
if (!function_exists('referencia_usada')) {
    function referencia_usada(string $metodo, string $referencia): ?string
    {
        if ($referencia === '') {
            return null;
        }
        $st = conexion()->prepare(
            'SELECT COALESCE(v.codigo_venta, CONCAT(\'FAC-\', LPAD(v.venta_id, 5, \'0\')))
               FROM venta_pago p JOIN venta v ON v.venta_id = p.venta_id
              WHERE p.metodo = :m AND p.referencia = :r AND v.estado <> \'ANULADA\'
              LIMIT 1'
        );
        $st->execute([':m' => $metodo, ':r' => $referencia]);
        $codigo = $st->fetchColumn();
        return $codigo === false ? null : (string) $codigo;
    }
}

// -----------------------------------------------------------
//  Reglas de la ENTRADA DE MERCANCIA (Gestion > Configuracion).
//    req_venc / req_ubic / req_nota : campo obligatorio (0/1)
//    venc_min_dias : dias minimos hasta el vencimiento ('' = sin minimo;
//                    0 = no se aceptan productos ya vencidos)
//    ubic_def      : ubicacion que se propone por defecto
//    lote_prefijo  : prefijo para proponer el codigo de lote (+ AAAAMMDD)
// -----------------------------------------------------------
if (!function_exists('entrada_reglas')) {
    function entrada_reglas(): array
    {
        $c = fn(string $k, string $def = '') => (string) (obtener_config('entrada_' . $k) ?? $def);
        $min = $c('venc_min_dias');
        return [
            'req_venc'      => $c('req_venc') === '1',
            'req_ubic'      => $c('req_ubic') === '1',
            'req_nota'      => $c('req_nota') === '1',
            'venc_min_dias' => ($min !== '' && ctype_digit($min)) ? (int) $min : null,
            'ubic_def'      => $c('ubic_def'),
            'lote_prefijo'  => $c('lote_prefijo'),
        ];
    }
}

// Errores de una entrada de mercancia segun las reglas: lista de textos.
if (!function_exists('entrada_errores')) {
    function entrada_errores(string $venc, string $ubicacion, string $nota): array
    {
        $r = entrada_reglas();
        $errores = [];
        if ($r['req_venc'] && $venc === '') {
            $errores[] = 'La fecha de vencimiento es obligatoria.';
        }
        if ($venc !== '' && $r['venc_min_dias'] !== null) {
            $limite = date('Y-m-d', strtotime('+' . $r['venc_min_dias'] . ' days'));
            if ($venc < $limite) {
                $errores[] = $r['venc_min_dias'] === 0
                    ? 'La fecha de vencimiento no puede ser anterior a hoy.'
                    : 'El producto debe vencer al menos ' . $r['venc_min_dias'] . ' días después de hoy (desde el '
                      . date('d/m/Y', strtotime($limite)) . ').';
            }
        }
        if ($r['req_ubic'] && $ubicacion === '') {
            $errores[] = 'La ubicación es obligatoria.';
        }
        if ($r['req_nota'] && $nota === '') {
            $errores[] = 'La nota (por ejemplo, la factura de compra) es obligatoria.';
        }
        return $errores;
    }
}
// -----------------------------------------------------------
//  IVA POR PRODUCTO y VENTA POR PAQUETE O UNIDAD (v10)
//  El precio de la ficha es SIN IVA; al vender se suma el IVA del
//  producto. Un producto "por paquete" trae N unidades: se puede vender
//  el paquete (precio de la ficha) o la unidad suelta (precio_unidad),
//  y su stock se cuenta en UNIDADES.
// -----------------------------------------------------------
if (!function_exists('iva_tipos')) {
    // codigo => [etiqueta, % fijo o null]
    function iva_tipos(): array
    {
        return [
            'categoria'     => ['Según su categoría (Configuración)', null],
            'exento'        => ['Exento (0 %)', 0.0],
            'reducido'      => ['Reducido (' . IVA_ALICUOTA_REDUCIDA . ' %)', (float) IVA_ALICUOTA_REDUCIDA],
            'general'       => ['General (' . IVA_ALICUOTA_GENERAL . ' %)', (float) IVA_ALICUOTA_GENERAL],
            'adicional'     => ['General + adicional (' . IVA_ALICUOTA_ADICIONAL . ' %)', (float) IVA_ALICUOTA_ADICIONAL],
            'personalizado' => ['Personalizado (%)', null],
        ];
    }
}
// % de IVA de un producto (fila de la tabla producto)
if (!function_exists('producto_iva_pct')) {
    function producto_iva_pct(array $p): float
    {
        $tipo  = (string) ($p['iva_tipo'] ?? 'categoria');
        $tipos = iva_tipos();
        if ($tipo === 'personalizado') {
            return max(0.0, min(100.0, (float) ($p['iva_porcentaje'] ?? 0)));
        }
        if (isset($tipos[$tipo]) && $tipos[$tipo][1] !== null) {
            return $tipos[$tipo][1];
        }
        // Según su categoría: el IVA configurado para su grupo (v12)
        return categoria_iva_pct((int) ($p['categoria_id'] ?? 0));
    }
}
// v12: tipos de IVA que puede tener una categoría (todos menos "según su categoría")
if (!function_exists('categoria_iva_tipos')) {
    function categoria_iva_tipos(): array
    {
        $t = iva_tipos();
        unset($t['categoria']);
        return $t;
    }
}
// % de IVA de un tipo + porcentaje (categoría o producto con tipo fijo)
if (!function_exists('iva_pct_de')) {
    function iva_pct_de(string $tipo, $porcentaje): float
    {
        if ($tipo === 'personalizado') {
            return max(0.0, min(100.0, (float) $porcentaje));
        }
        $t = iva_tipos();
        return isset($t[$tipo]) && $t[$tipo][1] !== null ? (float) $t[$tipo][1] : 0.0;
    }
}
// IVA de cada categoría: categoria_id => ['tipo' =>, 'porcentaje' =>, 'pct' =>]
if (!function_exists('categorias_iva')) {
    function categorias_iva(bool $recargar = false): array
    {
        static $mapa = null;
        if ($mapa !== null && !$recargar) {
            return $mapa;
        }
        $mapa = [];
        try {
            $st = conexion()->query('SELECT categoria_id, iva_tipo, iva_porcentaje FROM categoria');
            foreach ($st->fetchAll() as $c) {
                $tipo = (string) $c['iva_tipo'];
                $mapa[(int) $c['categoria_id']] = [
                    'tipo'       => $tipo,
                    'porcentaje' => $c['iva_porcentaje'] !== null ? (float) $c['iva_porcentaje'] : null,
                    'pct'        => iva_pct_de($tipo, $c['iva_porcentaje']),
                ];
            }
        } catch (\Exception $e) {
            // Base sin la migración v12: todas exentas
        }
        return $mapa;
    }
}
if (!function_exists('categoria_iva_pct')) {
    function categoria_iva_pct(int $categoria_id): float
    {
        return categorias_iva()[$categoria_id]['pct'] ?? 0.0;
    }
}
// "16 %", "8 %", "12,5 %", "Exento"
if (!function_exists('iva_texto')) {
    function iva_texto(float $pct): string
    {
        return $pct <= 0 ? 'Exento' : rtrim(rtrim(number_format($pct, 2, ',', '.'), '0'), ',') . ' %';
    }
}
if (!function_exists('precio_con_iva')) {
    function precio_con_iva(float $base, float $pct): float
    {
        return round($base * (1 + $pct / 100), 2);
    }
}
if (!function_exists('producto_es_paquete')) {
    function producto_es_paquete(array $p): bool
    {
        return ($p['venta_tipo'] ?? 'individual') === 'paquete' && (int) ($p['unidades_por_paquete'] ?? 0) >= 2;
    }
}
// Formas de vender un producto: modo => [etiqueta, base, iva_pct, final, unidades]
//   individual: ['normal' => ...]
//   paquete:    ['paquete' => ..., 'unidad' => ... (si tiene precio por unidad)]
if (!function_exists('producto_modos_venta')) {
    function producto_modos_venta(array $p): array
    {
        $pct  = producto_iva_pct($p);
        $base = (float) $p['producto_precio'];
        if (!producto_es_paquete($p)) {
            return ['normal' => ['etiqueta' => '', 'base' => $base, 'iva_pct' => $pct,
                                 'final' => precio_con_iva($base, $pct), 'unidades' => 1]];
        }
        $n = (int) $p['unidades_por_paquete'];
        $modos = ['paquete' => ['etiqueta' => 'Paquete x' . $n, 'base' => $base, 'iva_pct' => $pct,
                                'final' => precio_con_iva($base, $pct), 'unidades' => $n]];
        if ((float) ($p['precio_unidad'] ?? 0) > 0) {
            $bu = (float) $p['precio_unidad'];
            $modos['unidad'] = ['etiqueta' => 'Unidad suelta', 'base' => $bu, 'iva_pct' => $pct,
                                'final' => precio_con_iva($bu, $pct), 'unidades' => 1];
        }
        return $modos;
    }
}
// Clave de una línea del carrito: "5" (normal o paquete) o "5u" (unidad suelta)
if (!function_exists('carrito_clave')) {
    function carrito_clave(int $producto_id, string $modo): string
    {
        return $producto_id . ($modo === 'unidad' ? 'u' : '');
    }
}
if (!function_exists('carrito_leer_clave')) {
    // Devuelve [producto_id, modo_unidad?] o null si la clave no es válida
    function carrito_leer_clave($clave): ?array
    {
        if (!preg_match('/^(\d{1,10})(u?)$/', (string) $clave, $m) || (int) $m[1] <= 0) {
            return null;
        }
        return [(int) $m[1], $m[2] === 'u'];
    }
}
// Unidades de inventario que ocupa en el carrito un producto (todas sus líneas),
// sin contar la línea $excepto
if (!function_exists('carrito_unidades_producto')) {
    function carrito_unidades_producto(int $producto_id, string $excepto = ''): int
    {
        $total = 0;
        foreach ($_SESSION['carrito'] ?? [] as $clave => $item) {
            if ((string) $clave === $excepto || (int) ($item['id'] ?? 0) !== $producto_id) {
                continue;
            }
            $total += (int) $item['cantidad'] * max(1, (int) ($item['unidades'] ?? 1));
        }
        return $total;
    }
}

// Diferencia (en Bs.) que se toma como redondeo al sumar pagos en dos
// monedas: medio centavo de dolar. El carrito usa el mismo valor.
if (!function_exists('pago_tolerancia_bs')) {
    function pago_tolerancia_bs(float $tasa): float
    {
        return round(0.005 * $tasa + 0.01, 2);
    }
}
// Monto con el simbolo de su moneda ('USD' o 'BS')
if (!function_exists('monto_moneda')) {
    function monto_moneda($monto, string $moneda): string
    {
        return $moneda === 'USD' ? moneda($monto) : moneda_bs($monto);
    }
}
// Convierte un monto escrito por el cajero ("1.250,50", "1250.50") a float.
// Devuelve 0 si no es un numero positivo.
if (!function_exists('leer_monto')) {
    function leer_monto($valor): float
    {
        if (!is_string($valor) && !is_numeric($valor)) {
            return 0.0;
        }
        $v = trim((string) $valor);
        if ($v === '' || strpos($v, '-') !== false || !preg_match('/^[\d.,\s]+$/', $v)) {
            return 0.0;
        }
        $v     = preg_replace('/\s+/', '', $v);
        $coma  = strrpos($v, ',');
        $punto = strrpos($v, '.');
        if ($coma !== false && $punto !== false) {
            // El separador que aparece de ultimo es el decimal
            $v = $coma > $punto
                ? str_replace(',', '.', str_replace('.', '', $v))
                : str_replace(',', '', $v);
        } elseif ($coma !== false) {
            $v = str_replace(',', '.', $v);
        }
        return is_numeric($v) ? round((float) $v, 2) : 0.0;
    }
}
// Cédula o RIF del cliente en formato uniforme (v13):
//   "v 12.345.678"  -> "V-12345678"     cédula (persona natural, sin dígito)
//   "V-5123456-7"   -> "V-05123456-7"   RIF de persona natural
//   "j315084864"    -> "J-31508486-4"   RIF de persona jurídica
// Sin letra se asume V. Es RIF si trae guion antes del último número, si
// tiene 9 números, o si la letra es J, G o C (empresas, gobierno y
// comunas siempre usan RIF con dígito verificador). Devuelve null si no
// tiene forma de cédula ni de RIF.
if (!function_exists('normalizar_documento')) {
    function normalizar_documento(string $documento): ?string
    {
        $s = strtoupper(preg_replace('/\s+/', '', $documento));
        if (!preg_match('/^([VEJPGC]?)[-.]?([\d.\-]+)$/', $s, $m)) {
            return null;
        }
        $letra   = $m[1] !== '' ? $m[1] : 'V';
        $resto   = $m[2];
        $digitos = preg_replace('/\D/', '', $resto);
        $con_dv  = preg_match('/-\d$/', $resto) === 1 || strlen($digitos) === 9;
        if ($con_dv) {
            return normalizar_rif($letra . '-' . $resto);
        }
        if (in_array($letra, ['J', 'G', 'C'], true)) {
            return null;   // les falta el dígito verificador
        }
        if (strlen($digitos) < 5 || strlen($digitos) > 8) {
            return null;
        }
        return $letra . '-' . $digitos;
    }
}
// Pagos de un grupo de ventas: [venta_id => [filas de venta_pago]]
if (!function_exists('pagos_de_ventas')) {
    function pagos_de_ventas(array $venta_ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $venta_ids))));
        if (!$ids) {
            return [];
        }
        $st = conexion()->prepare(
            'SELECT venta_id, metodo, moneda, monto, monto_usd, referencia
               FROM venta_pago
              WHERE venta_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')
              ORDER BY pago_id'
        );
        $st->execute($ids);
        $pagos = [];
        foreach ($st->fetchAll() as $fila) {
            $pagos[(int) $fila['venta_id']][] = $fila;
        }
        return $pagos;
    }
}

// -----------------------------------------------------------
//  Compatibilidad: alias sesion() si no existe
// -----------------------------------------------------------
if (!function_exists('sesion')) {
    function sesion(string $clave, $defecto = null)
    {
        return $_SESSION[$clave] ?? $defecto;
    }
}

// -----------------------------------------------------------
//  v5: inventario por lotes + auto-migracion del esquema.
//  La migracion solo se intenta con un usuario autenticado.
// -----------------------------------------------------------
require_once __DIR__ . '/inventario.php';
require_once __DIR__ . '/auditoria.php';
require_once __DIR__ . '/esquema.php';
if (!empty($_SESSION['usuario'])) {
    asegurar_esquema();
}
