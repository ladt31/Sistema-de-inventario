<?php
// ============================================================
// php/configuracion_guardar.php
// Guarda los datos fiscales de la empresa del módulo
// Gestión > Configuración. Solo administradores.
// Se guardan en la tabla configuracion (claves empresa_*) y los
// leen el ticket y el reporte de ventas en PDF (empresa_datos()).
// ============================================================
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';

exigir_login();

$volver = '../index.php?vista=configuracion';

if (!puede_gestionar_usuarios()) {
    flash('danger', 'Solo un administrador puede modificar la configuración.');
    redirigir('../index.php?vista=inicio&acceso=denegado');
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirigir($volver);
}
if (!csrf_validar($_POST['csrf'] ?? null)) {
    flash('danger', 'Token de seguridad inválido. Recarga la página e inténtalo de nuevo.');
    redirigir($volver);
}

// Una línea, sin espacios repetidos
$texto = fn(string $campo): string => trim(preg_replace('/\s+/u', ' ', limpiar((string) ($_POST[$campo] ?? ''))));

$nombre    = $texto('nombre');
$rif_txt   = $texto('rif');
$domicilio = $texto('domicilio');
$telefono  = $texto('telefono');
$especial  = ($_POST['especial'] ?? '') === '1' ? '1' : '0';

$errores = [];
if ($nombre === '' || mb_strlen($nombre) > 150) {
    $errores[] = 'La razón social es obligatoria (máximo 150 caracteres).';
}
$rif = '';
if ($rif_txt !== '') {
    // Formato y dígito verificador del SENIAT (validar_rif en helpers.php).
    // v13: personas naturales (V, E) y jurídicas (J), gobierno (G), comunas (C)
    // y pasaporte (P). Si el dígito no cuadra se guarda igual, con un aviso.
    $v = validar_rif($rif_txt);
    if (!$v['ok']) {
        $errores[] = 'RIF: ' . $v['mensaje'];
    }
    $rif       = (string) $v['normalizado'];
    $rif_aviso = $v['ok'] && $v['aviso'] ? $v['mensaje'] : '';
}
if (!isset($rif_aviso)) {
    $rif_aviso = '';
}
if (mb_strlen($domicilio) > 255) {
    $errores[] = 'El domicilio fiscal no puede pasar de 255 caracteres.';
}
if ($telefono !== '' && !preg_match('/^[\d\s()+\-\/]{7,30}$/', $telefono)) {
    $errores[] = 'El teléfono solo puede tener números, espacios y los signos + - ( ) /.';
}

// v12: IVA de cada categoría (tipo y, si es personalizado, su %)
$cat_iva     = [];
$tipos_cat   = categoria_iva_tipos();
$post_tipo   = (array) ($_POST['cat_iva_tipo'] ?? []);
$post_pct    = (array) ($_POST['cat_iva_pct'] ?? []);
foreach (listar_categorias() as $cat) {
    $cid  = (int) $cat['categoria_id'];
    $tipo = (string) ($post_tipo[$cid] ?? 'exento');
    $pct  = trim((string) ($post_pct[$cid] ?? ''));
    if (!isset($tipos_cat[$tipo])) {
        $errores[] = 'El IVA elegido para «' . $cat['categoria_nombre'] . '» no es válido.';
        $tipo = 'exento';
    }
    $porcentaje = null;
    if ($tipo === 'personalizado') {
        if (!preg_match('/^\d{1,3}(\.\d{1,2})?$/', $pct) || (float) $pct > 100) {
            $errores[] = 'Escribe el % de IVA de «' . $cat['categoria_nombre'] . '» (entre 0 y 100, hasta 2 decimales).';
        } else {
            $porcentaje = (float) $pct;
        }
    }
    $cat_iva[$cid] = ['tipo' => $tipo, 'porcentaje' => $porcentaje];
}

// (v12) Las reglas de la entrada de mercancía se guardan aparte, desde
// Gestión > Asignaciones (php/entrada_reglas_guardar.php)

// Formas de pago activas: códigos conocidos, al menos una
$activos = array_values(array_intersect(array_keys(metodos_pago()),
    array_map('strval', (array) ($_POST['pagos_activos'] ?? []))));
if (!$activos) {
    $errores[] = 'Marca al menos una forma de pago.';
}

if ($errores) {
    flash('danger', implode(' ', $errores));
    // Se conserva lo escrito para no tener que repetirlo
    $_SESSION['config_form'] = compact('nombre', 'rif_txt', 'domicilio', 'telefono', 'especial', 'cat_iva', 'activos');
    redirigir($volver);
}

guardar_config('empresa_nombre', $nombre);
guardar_config('empresa_rif', (string) $rif);
guardar_config('empresa_domicilio', $domicilio);
guardar_config('empresa_telefono', $telefono);
guardar_config('empresa_especial', $especial);
$st_iva = conexion()->prepare('UPDATE categoria SET iva_tipo = :t, iva_porcentaje = :p WHERE categoria_id = :id');
foreach ($cat_iva as $cid => $ci) {
    $st_iva->execute([':t' => $ci['tipo'], ':p' => $ci['porcentaje'], ':id' => $cid]);
}
// Formas de pago activas (tabla metodo_pago, v11)
$st_activo = conexion()->prepare('UPDATE metodo_pago SET activo = :a WHERE metodo_codigo = :c');
foreach (array_keys(metodos_pago()) as $codigo) {
    $st_activo->execute([':a' => in_array($codigo, $activos, true) ? 1 : 0, ':c' => $codigo]);
}

aud_registrar('configuracion', 'cambio_config',
    'Datos fiscales de la empresa y formas de pago activas actualizados (Gestión › Configuración).');
flash('success', 'Configuración guardada. El ticket y el reporte de ventas ya usan estos datos.');
if ($rif_aviso !== '') {
    flash('warning', 'Se guardó el RIF ' . $rif . ', pero revísalo: ' . $rif_aviso);
}
redirigir($volver);
