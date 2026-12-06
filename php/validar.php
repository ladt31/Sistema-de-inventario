<?php
/**
 * php/validar.php
 * Servicio de VALIDACION EN VIVO (AJAX) para los formularios.
 * Lo usa js/validacion_ajax.js mientras se escribe; el servidor vuelve
 * a validar todo al guardar, así que este servicio solo adelanta avisos.
 *
 *   GET php/validar.php?tipo=...&valor=...  (+ parámetros del tipo)
 *   → JSON {"valido": true|false, "mensaje": "...", "normalizado": "..."}
 *
 * Tipos y quién puede usarlos:
 *   usuario     nombre de usuario libre        público (registro) · excluir=id
 *   correo      correo libre                   público (registro) · excluir=id
 *   rif         RIF + dígito verificador        administrador
 *   documento   cédula o RIF del cliente        con sesión
 *   referencia  referencia de un pago           con sesión · metodo=CODIGO
 *   categoria   nombre de categoría libre       administrador o agregador · excluir=id
 *   lote        código de lote libre en el lugar administrador o agregador
 *               · producto=id · lugar=id de departamento (0 = almacén) · excluir=id
 *               · entrada=1 (+ venc): un código del almacén es válido y se suma a ese lote
 *   departamento código de departamento libre   administrador o agregador · excluir=id
 *   metodo_pago nombre de forma de pago libre   administrador · excluir=código
 *   vencimiento fecha de una entrada según las reglas de entrada   administrador o agregador
 *   traslado    cantidad a trasladar · lote=id · destino=id (0 = almacén)   administrador o agregador
 *   tasa        tasa manual del dólar (avisa si cambia 20 % o más)   administrador
 *   productor   nombre de productor libre       administrador o agregador · excluir=id
 *   producto_nombre  avisa si ya hay un medicamento igual · excluir=id · concentracion
 *   ubicacion   avisa si se parece a una ubicación ya usada   administrador o agregador
 *   codigo_modulo  código libre en el módulo de departamentos (tabla productos) · excluir=id
 *
 * Además de {valido, mensaje}, la respuesta puede traer "aviso": true
 * (dato válido con advertencia: se pinta en ámbar y no bloquea).
 *
 * Respuestas: 200 resultado · 401 sin sesión · 403 sin permiso · 422 tipo desconocido.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function responder(int $codigo, array $datos): void
{
    http_response_code($codigo);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE);
    exit;
}
$resultado = fn(bool $ok, string $mensaje, ?string $normalizado = null) =>
    responder(200, array_filter(['valido' => $ok, 'mensaje' => $mensaje, 'normalizado' => $normalizado],
        fn($v) => $v !== null));

// v12: dato válido pero con advertencia (ámbar, no bloquea)
$aviso = fn(string $mensaje, ?string $normalizado = null) => responder(200, array_filter(
    ['valido' => true, 'aviso' => true, 'mensaje' => $mensaje, 'normalizado' => $normalizado], fn($v) => $v !== null));

$tipo    = (string) ($_GET['tipo'] ?? '');
$valor   = trim((string) ($_GET['valor'] ?? ''));
$excluir = isset($_GET['excluir']) && ctype_digit((string) $_GET['excluir']) ? (int) $_GET['excluir'] : 0;
$u       = usuario_actual();
$es_personal = $u && (puede_gestionar_usuarios() || puede_agregar());

$publicos = ['usuario', 'correo'];
$validos  = ['usuario', 'correo', 'rif', 'documento', 'referencia', 'categoria', 'lote', 'departamento', 'metodo_pago', 'vencimiento',
             'traslado', 'tasa', 'productor', 'producto_nombre', 'ubicacion', 'codigo_modulo'];
if (!in_array($tipo, $validos, true)) {
    responder(422, ['valido' => null, 'mensaje' => 'Tipo de validación desconocido.']);
}
if (!in_array($tipo, $publicos, true) && !$u) {
    responder(401, ['valido' => null, 'mensaje' => 'Sesión vencida.']);
}
if (mb_strlen($valor) > 255) {
    $resultado(false, 'El texto es demasiado largo.');
}
$pdo = conexion();

switch ($tipo) {

    case 'usuario':
        if (!preg_match('/^[a-zA-Z0-9_.]{4,20}$/', $valor)) {
            $resultado(false, 'De 4 a 20 caracteres: letras, números, «_» y «.».');
        }
        $st = $pdo->prepare('SELECT 1 FROM usuario WHERE usuario_usuario = :v AND usuario_id <> :x');
        $st->execute([':v' => $valor, ':x' => $excluir]);
        $st->fetchColumn() ? $resultado(false, 'Ese usuario ya existe. Elige otro.')
                           : $resultado(true, 'Usuario disponible.');

    case 'correo':
        if (!filter_var($valor, FILTER_VALIDATE_EMAIL)) {
            $resultado(false, 'Escribe un correo válido, por ejemplo nombre@correo.com.');
        }
        $st = $pdo->prepare('SELECT 1 FROM usuario WHERE usuario_email = :v AND usuario_id <> :x');
        $st->execute([':v' => $valor, ':x' => $excluir]);
        $st->fetchColumn() ? $resultado(false, 'Ese correo ya está registrado.')
                           : $resultado(true, 'Correo disponible.');

    case 'rif':
        if (!puede_gestionar_usuarios()) {
            responder(403, ['valido' => null, 'mensaje' => 'Solo el administrador.']);
        }
        // v13: dígito verificador que no cuadra = aviso (se puede guardar)
        $r = validar_rif($valor);
        if ($r['ok'] && $r['aviso']) {
            $aviso($r['mensaje'], $r['normalizado']);
        }
        $resultado($r['ok'], $r['mensaje'], $r['normalizado']);

    case 'documento':
        $n = normalizar_documento($valor);
        if ($n === null) {
            $resultado(false, preg_match('/^\s*[JGCjgc]/', $valor)
                ? 'A los RIF J, G y C les falta el dígito verificador. Ejemplo: J-12345678-9.'
                : 'Cédula o RIF inválido. Ejemplos: V-12345678, V-5123456-8 o J-12345678-9.');
        }
        // Con dígito verificador es un RIF: se comprueba el dígito (si no cuadra, solo se avisa)
        if (preg_match('/^[VEJPGC]-\d{8}-\d$/', $n)) {
            $r = validar_rif($n);
            if ($r['aviso']) {
                $aviso($r['mensaje'], $n);
            }
            $resultado(true, $r['mensaje'], $n);
        }
        $resultado(true, $n[0] === 'P' ? 'Pasaporte.' : 'Cédula de ' . mb_strtolower(rif_tipos()[$n[0]] ?? 'persona natural') . '.', $n);

    case 'referencia':
        $metodo = (string) ($_GET['metodo'] ?? '');
        if (referencia_regla($metodo) === null) {
            $resultado(true, '');
        }
        $error = referencia_error($metodo, $valor);
        if ($error !== null) {
            $resultado(false, $error);
        }
        $venta = referencia_usada($metodo, $valor);
        $venta !== null
            ? $resultado(false, 'Esa referencia ya se registró en la venta ' . $venta . '.')
            : $resultado(true, 'Referencia válida.');

    case 'categoria':
        if (!$es_personal) {
            responder(403, ['valido' => null, 'mensaje' => 'Sin permiso.']);
        }
        if ($valor === '' || mb_strlen($valor) > 100) {
            $resultado(false, 'El nombre es obligatorio (máximo 100 caracteres).');
        }
        $st = $pdo->prepare('SELECT 1 FROM categoria WHERE categoria_nombre = :v AND categoria_id <> :x');
        $st->execute([':v' => $valor, ':x' => $excluir]);
        $st->fetchColumn() ? $resultado(false, 'Ya existe una categoría con ese nombre.')
                           : $resultado(true, 'Nombre disponible.');

    case 'metodo_pago':
        if (!puede_gestionar_usuarios()) {
            responder(403, ['valido' => null, 'mensaje' => 'Solo el administrador.']);
        }
        if (mb_strlen($valor) < 3 || mb_strlen($valor) > 60) {
            $resultado(false, 'De 3 a 60 caracteres.');
        }
        $st = $pdo->prepare('SELECT 1 FROM metodo_pago WHERE metodo_nombre = :v AND metodo_codigo <> :x');
        $st->execute([':v' => $valor, ':x' => (string) ($_GET['excluir'] ?? '')]);
        $st->fetchColumn() ? $resultado(false, 'Ya existe una forma de pago con ese nombre.')
                           : $resultado(true, 'Nombre disponible.');

    case 'departamento':
        if (!$es_personal) {
            responder(403, ['valido' => null, 'mensaje' => 'Sin permiso.']);
        }
        $valor = strtoupper($valor);
        if ($valor === '' || mb_strlen($valor) > 20) {
            $resultado(false, 'El código es obligatorio (máximo 20 caracteres).');
        }
        $st = $pdo->prepare('SELECT departamento_nombre FROM departamentos
                              WHERE departamento_codigo = :v AND departamento_id <> :x');
        $st->execute([':v' => $valor, ':x' => $excluir]);
        $otro = $st->fetchColumn();
        $otro !== false ? $resultado(false, 'Ese código ya lo usa el departamento «' . $otro . '».')
                        : $resultado(true, 'Código disponible.');

    case 'lote':
        if (!$es_personal) {
            responder(403, ['valido' => null, 'mensaje' => 'Sin permiso.']);
        }
        if ($valor === '' || mb_strlen($valor) > 50) {
            $resultado(false, 'El código de lote es obligatorio (máximo 50 caracteres).');
        }
        $producto = isset($_GET['producto']) && ctype_digit((string) $_GET['producto']) ? (int) $_GET['producto'] : 0;
        $lugar    = isset($_GET['lugar']) && ctype_digit((string) $_GET['lugar']) ? (int) $_GET['lugar'] : 0;
        if ($producto <= 0) {
            $resultado(true, '');   // aún no se eligió el medicamento
        }
        $st = $pdo->prepare(
            'SELECT cantidad_actual, fecha_vencimiento, lote_activo FROM producto_lote
              WHERE producto_id = :p AND lote_codigo = :c AND lote_id <> :x
                AND COALESCE(departamento_id, 0) = :d
              LIMIT 1'
        );
        $st->execute([':p' => $producto, ':c' => $valor, ':x' => $excluir, ':d' => $lugar]);
        $ex = $st->fetch();
        if (!$ex) {
            $resultado(true, 'Lote nuevo: se creará en el almacén.');
        }
        // v12: en una ENTRADA, un código que ya está en el almacén suma a ese lote
        if (($_GET['entrada'] ?? '') === '1' && $lugar === 0) {
            if ((int) $ex['lote_activo'] !== 1) {
                $resultado(false, 'Ese lote está dado de baja. Reactívalo o usa otro código.');
            }
            $venc = (string) ($_GET['venc'] ?? '');
            if ($venc !== '' && !empty($ex['fecha_vencimiento']) && $venc !== $ex['fecha_vencimiento']) {
                $resultado(false, 'Ese lote ya existe y vence el ' . date('d/m/Y', strtotime($ex['fecha_vencimiento']))
                    . '. Si la mercancía vence en otra fecha, es otro lote: cambia el código.');
            }
            $resultado(true, 'Ya está en el almacén (' . (int) $ex['cantidad_actual'] . ' unidades): la cantidad se sumará a ese lote.');
        }
        $resultado(false, 'Este medicamento ya tiene un lote con ese código ' . ($lugar ? 'en ese departamento' : 'en el almacén') . '.');

    case 'vencimiento':
        // v12: fecha de vencimiento de una entrada según las reglas de entrada
        if (!$es_personal) {
            responder(403, ['valido' => null, 'mensaje' => 'Sin permiso.']);
        }
        $reglas = entrada_reglas();
        if ($valor === '') {
            $reglas['req_venc'] ? $resultado(false, 'La fecha de vencimiento es obligatoria (regla de entrada).')
                                : $resultado(true, '');
        }
        $d = DateTime::createFromFormat('Y-m-d', $valor);
        if (!$d || $d->format('Y-m-d') !== $valor) {
            $resultado(false, 'La fecha no es válida.');
        }
        $dias = (int) floor((strtotime($valor) - strtotime(date('Y-m-d'))) / 86400);
        if ($reglas['venc_min_dias'] !== null && $dias < (int) $reglas['venc_min_dias']) {
            $resultado(false, $dias < 0
                ? 'Ese producto ya está vencido.'
                : 'Vence en ' . $dias . ' días; la regla pide al menos ' . (int) $reglas['venc_min_dias'] . ' días.');
        }
        if ($dias < 0) {
            $aviso('Esa fecha ya pasó: el producto está vencido.');
        }
        $resultado(true, 'Vence en ' . $dias . ' día' . ($dias === 1 ? '' : 's') . ' (' . $d->format('d/m/Y') . ').');
    case 'traslado':
        // Cantidad a trasladar de un lote · lote=id · destino=id de departamento (0 = almacén)
        if (!$es_personal) {
            responder(403, ['valido' => null, 'mensaje' => 'Sin permiso.']);
        }
        $lote_id = isset($_GET['lote']) && ctype_digit((string) $_GET['lote']) ? (int) $_GET['lote'] : 0;
        $destino = (string) ($_GET['destino'] ?? '');
        if (!ctype_digit($valor) || (int) $valor < 1) {
            $resultado(false, 'La cantidad debe ser un número entero de 1 en adelante.');
        }
        $st = $pdo->prepare('SELECT cantidad_actual, departamento_id, lote_activo FROM producto_lote WHERE lote_id = :l');
        $st->execute([':l' => $lote_id]);
        $lt = $st->fetch();
        if (!$lt || (int) $lt['lote_activo'] !== 1) {
            $resultado(false, 'El lote ya no está disponible.');
        }
        if ((int) $valor > (int) $lt['cantidad_actual']) {
            $resultado(false, 'El lote solo tiene ' . (int) $lt['cantidad_actual'] . ' unidades.');
        }
        if ($destino !== '' && ctype_digit($destino)) {
            if ((int) $destino === (int) ($lt['departamento_id'] ?? 0)) {
                $resultado(false, 'El lote ya está en ese lugar.');
            }
            if ((int) $destino > 0) {
                $st = $pdo->prepare('SELECT departamento_activo FROM departamentos WHERE departamento_id = :d');
                $st->execute([':d' => (int) $destino]);
                if ((string) $st->fetchColumn() !== '1') {
                    $resultado(false, 'Ese departamento no existe o está inactivo.');
                }
            }
        }
        $quedan = (int) $lt['cantidad_actual'] - (int) $valor;
        $resultado(true, $quedan === 0 ? 'Se traslada el lote completo.' : 'Quedarán ' . $quedan . ' unidades en el lugar actual.');

    case 'tasa':
        // Tasa manual del dólar: formato y comparación con la vigente
        if (!puede_gestionar_usuarios()) {
            responder(403, ['valido' => null, 'mensaje' => 'Solo el administrador.']);
        }
        $v = str_replace(',', '.', $valor);
        if (!preg_match('/^\d{1,10}(\.\d{1,4})?$/', $v) || (float) $v <= 0) {
            $resultado(false, 'Escribe un número mayor que 0, con hasta 4 decimales.');
        }
        $actual = obtener_tasa_cambio_global();
        if ($actual > 0) {
            $cambio = ((float) $v - $actual) * 100 / $actual;
            if (abs($cambio) >= 20) {
                $aviso('Cambia un ' . number_format(abs($cambio), 1, ',', '.') . ' % ' . ($cambio > 0 ? 'hacia arriba' : 'hacia abajo')
                    . ' respecto a la actual (Bs. ' . number_format($actual, 2, ',', '.') . '). Revisa que esté bien escrita.');
            }
            $resultado(true, 'Actual: Bs. ' . number_format($actual, 2, ',', '.') . ' · cambio de '
                . number_format($cambio, 1, ',', '.') . ' %.');
        }
        $resultado(true, '');

    case 'productor':
        // Nombre de productor / laboratorio libre (módulo) · excluir=id
        if (!$es_personal) {
            responder(403, ['valido' => null, 'mensaje' => 'Sin permiso.']);
        }
        if (mb_strlen($valor) < 2 || mb_strlen($valor) > 120) {
            $resultado(false, 'De 2 a 120 caracteres.');
        }
        $st = $pdo->prepare('SELECT 1 FROM productores WHERE LOWER(TRIM(productor_nombre)) = LOWER(:v) AND productor_id <> :x');
        $st->execute([':v' => $valor, ':x' => $excluir]);
        $st->fetchColumn() ? $resultado(false, 'Ya existe un productor con ese nombre.')
                           : $resultado(true, 'Nombre disponible.');

    case 'producto_nombre':
        // Nombre de medicamento: avisa (sin bloquear) si ya hay otro igual · excluir=id · concentracion
        if (!$es_personal) {
            responder(403, ['valido' => null, 'mensaje' => 'Sin permiso.']);
        }
        if (mb_strlen($valor) < 3 || mb_strlen($valor) > 120) {
            $resultado(false, 'El nombre debe tener de 3 a 120 caracteres.');
        }
        $conc = trim((string) ($_GET['concentracion'] ?? ''));
        $st = $pdo->prepare('SELECT producto_codigo, concentracion FROM producto
                              WHERE LOWER(TRIM(producto_nombre)) = LOWER(:v) AND producto_id <> :x LIMIT 5');
        $st->execute([':v' => $valor, ':x' => $excluir]);
        $iguales = $st->fetchAll();
        foreach ($iguales as $ig) {
            if (mb_strtolower(trim((string) $ig['concentracion'])) === mb_strtolower($conc)) {
                $aviso('Ya existe un medicamento con ese nombre' . ($conc !== '' ? ' y concentración' : '')
                    . ' (código ' . $ig['producto_codigo'] . '). ¿Es el mismo? Para sumar stock usa «Entrada al almacén».');
            }
        }
        $iguales ? $aviso('Hay otro medicamento con ese nombre y otra concentración (código ' . $iguales[0]['producto_codigo'] . ').')
                 : $resultado(true, '');

    case 'ubicacion':
        // Ubicación: avisa si se parece a una ya usada pero escrita distinto
        if (!$es_personal) {
            responder(403, ['valido' => null, 'mensaje' => 'Sin permiso.']);
        }
        if (mb_strlen($valor) > 100) {
            $resultado(false, 'Máximo 100 caracteres.');
        }
        $usadas = $pdo->query("SELECT DISTINCT TRIM(ubicacion) FROM producto_lote WHERE ubicacion IS NOT NULL AND TRIM(ubicacion) <> ''
                               UNION SELECT DISTINCT TRIM(ubicacion) FROM producto WHERE ubicacion IS NOT NULL AND TRIM(ubicacion) <> ''")
                      ->fetchAll(PDO::FETCH_COLUMN);
        if (in_array($valor, $usadas, true)) {
            $resultado(true, 'Ubicación ya usada.');
        }
        $clave = function (string $t): string {
            $a = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $t);
            return preg_replace('/[^a-z0-9]/', '', strtolower($a !== false ? $a : $t));
        };
        $kv = $clave($valor);
        $mejor = null;
        $dist  = 99;
        foreach ($usadas as $us) {
            $d = levenshtein($kv, $clave($us));
            if ($d < $dist) {
                $dist  = $d;
                $mejor = $us;
            }
        }
        if ($mejor !== null && ($dist === 0 || ($dist <= 2 && strlen($kv) >= 4))) {
            $aviso('Se parece a «' . $mejor . '», que ya se usa. Si es la misma, elígela de la lista para no tener dos nombres.');
        }
        $resultado(true, 'Ubicación nueva.');

    case 'codigo_modulo':
        // Código de producto del módulo de departamentos (tabla productos) · excluir=id
        if (!$es_personal) {
            responder(403, ['valido' => null, 'mensaje' => 'Sin permiso.']);
        }
        if (!preg_match('/^[A-Za-z0-9\-_.]{2,30}$/', $valor)) {
            $resultado(false, 'De 2 a 30 caracteres: letras, números y - _ .');
        }
        $st = $pdo->prepare('SELECT 1 FROM productos WHERE producto_codigo = :v AND producto_id <> :x');
        $st->execute([':v' => strtoupper($valor), ':x' => $excluir]);
        $st->fetchColumn() ? $resultado(false, 'Ese código ya existe.') : $resultado(true, 'Código disponible.');
}
