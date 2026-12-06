<?php
/**
 * php/entrada_reglas_guardar.php  (v12)
 * Guarda las REGLAS de la «Entrada de mercancía al almacén». Se editan en
 * el mismo formulario de entrada (Gestión > Asignaciones), recuadro
 * «Reglas de entrada»; antes estaban en Gestión > Configuración.
 *
 *   req_venc, req_ubic, req_nota   1 = campo obligatorio
 *   venc_min_dias                  vacío o 0..3650
 *   ubic_def                       hasta 100 caracteres
 *   lote_prefijo                   letras, números y - _ . (hasta 20)
 *
 * Se guardan en la tabla configuracion (claves entrada_*). Solo el
 * administrador. POST + CSRF.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';

exigir_login();
$volver = '../index.php?vista=asignaciones&nuevo=1' . (
    isset($_POST['producto']) && ctype_digit((string) $_POST['producto']) && (int) $_POST['producto'] > 0
        ? '&producto=' . (int) $_POST['producto'] : ''
) . '#reglas-entrada';

if (!puede_gestionar_usuarios()) {
    flash('danger', 'Solo un administrador puede cambiar las reglas de entrada.');
    redirigir('../index.php?vista=asignaciones');
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirigir($volver);
}
if (!csrf_validar($_POST['csrf'] ?? null)) {
    flash('danger', 'Token de seguridad inválido. Recarga la página e inténtalo de nuevo.');
    redirigir($volver);
}

$texto    = fn(string $campo): string => trim(preg_replace('/\s+/u', ' ', limpiar((string) ($_POST[$campo] ?? ''))));
$venc_min = trim((string) ($_POST['venc_min_dias'] ?? ''));
$reglas   = [
    'req_venc'      => ($_POST['req_venc'] ?? '') === '1',
    'req_ubic'      => ($_POST['req_ubic'] ?? '') === '1',
    'req_nota'      => ($_POST['req_nota'] ?? '') === '1',
    'venc_min_dias' => $venc_min === '' ? null : $venc_min,
    'ubic_def'      => $texto('ubic_def'),
    'lote_prefijo'  => $texto('lote_prefijo'),
];

$errores = [];
if ($venc_min !== '' && (!ctype_digit($venc_min) || (int) $venc_min > 3650)) {
    $errores[] = 'El vencimiento mínimo debe ser un número de días entre 0 y 3650, o quedar vacío.';
} elseif ($venc_min !== '') {
    $reglas['venc_min_dias'] = (int) $venc_min;
}
if (mb_strlen($reglas['ubic_def']) > 100) {
    $errores[] = 'La ubicación por defecto no puede pasar de 100 caracteres.';
}
if (!preg_match('/^[A-Za-z0-9\-_.]{0,20}$/', $reglas['lote_prefijo'])) {
    $errores[] = 'El prefijo del lote solo puede tener letras, números y - _ . (máximo 20).';
}
if ($errores) {
    flash('danger', implode(' ', $errores));
    $_SESSION['reglas_form'] = $reglas;   // se conserva lo escrito
    redirigir($volver);
}

foreach (['req_venc', 'req_ubic', 'req_nota'] as $clave) {
    guardar_config('entrada_' . $clave, $reglas[$clave] ? '1' : '0');
}
guardar_config('entrada_venc_min_dias', $reglas['venc_min_dias'] === null ? '' : (string) $reglas['venc_min_dias']);
guardar_config('entrada_ubic_def', $reglas['ubic_def']);
guardar_config('entrada_lote_prefijo', $reglas['lote_prefijo']);

aud_registrar('configuracion', 'cambio_config', 'Reglas de entrada de mercancía actualizadas (Gestión › Configuración).');
flash('success', 'Reglas de entrada guardadas. Ya se aplican al formulario de entrada y a la corrección de entradas.');
redirigir($volver);
