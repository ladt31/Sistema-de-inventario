<?php
/**
 * config/auditoria.php  (v16)
 * BITÁCORA DE AUDITORÍA: deja constancia de cada proceso o edición
 * que hace un usuario en el sistema, para poder revisarlo después
 * y sacarlo en PDF (Gestión › Auditoría).
 *
 *   aud_registrar($modulo, $accion, $descripcion, $opciones)
 *   aud_consulta($filtros, $limite, $desplazamiento)
 *   aud_total($filtros)
 *   aud_modulos() / aud_acciones()
 *
 * Nunca lanza error: si la tabla todavía no existe (migración v16
 * pendiente) o falla la conexión, el proceso que la llamó sigue.
 */

if (!function_exists('conexion')) {
    require_once __DIR__ . '/config.php';
}

// -----------------------------------------------------------
//  Catálogo de módulos: clave => etiqueta para pantalla y PDF
// -----------------------------------------------------------
if (!function_exists('aud_modulos')) {
    function aud_modulos(): array
    {
        return [
            'sesion'        => 'Sesión',
            'medicamentos'  => 'Medicamentos',
            'inventario'    => 'Inventario (lotes)',
            'ventas'        => 'Ventas',
            'usuarios'      => 'Usuarios',
            'categorias'    => 'Categorías',
            'tasacion'      => 'Tasación',
            'pagos'         => 'Formas de pago',
            'configuracion' => 'Configuración',
            'alertas'       => 'Alertas de stock',
            'sistema'       => 'Sistema',
        ];
    }
}

// -----------------------------------------------------------
//  Catálogo de acciones: clave => etiqueta
// -----------------------------------------------------------
if (!function_exists('aud_acciones')) {
    function aud_acciones(): array
    {
        return [
            'iniciar_sesion'    => 'Inicio de sesión',
            'cerrar_sesion'     => 'Cierre de sesión',
            'crear'             => 'Crear',
            'editar'            => 'Editar',
            'eliminar'          => 'Eliminar',
            'desactivar'        => 'Desactivar',
            'reactivar'         => 'Reactivar',
            'baja'              => 'Dar de baja',
            'entrada'           => 'Entrada de mercancía',
            'traslado'          => 'Traslado',
            'ajuste'            => 'Ajuste',
            'correccion'        => 'Corrección',
            'venta'             => 'Venta',
            'baja_automatica'   => 'Baja automática (agotado)',
            'reactivacion_auto' => 'Reactivación automática',
            'cambio_tasa'       => 'Cambio de tasa',
            'cambio_config'     => 'Cambio de configuración',
            'acceso_denegado'   => 'Acceso denegado',
            'otro'              => 'Otro',
        ];
    }
}

if (!function_exists('aud_modulo_etiqueta')) {
    function aud_modulo_etiqueta(?string $clave): string
    {
        return aud_modulos()[$clave ?? ''] ?? ucfirst((string) $clave);
    }
}

if (!function_exists('aud_accion_etiqueta')) {
    function aud_accion_etiqueta(?string $clave): string
    {
        return aud_acciones()[$clave ?? ''] ?? ucfirst((string) $clave);
    }
}

if (!function_exists('aud_resultado_etiqueta')) {
    function aud_resultado_etiqueta(?string $clave): array
    {
        return [
            'exito' => ['Realizado', '#16A34A'],
            'aviso' => ['Aviso', '#EA580C'],
            'error' => ['Falló', '#DC2626'],
        ][$clave ?? 'exito'] ?? ['Realizado', '#16A34A'];
    }
}

// -----------------------------------------------------------
//  Rol del usuario en sesión, con el mismo criterio que el panel
// -----------------------------------------------------------
if (!function_exists('aud_rol_sesion')) {
    function aud_rol_sesion(?array $usuario): string
    {
        if (!$usuario) {
            return 'Sistema';
        }
        if (!empty($usuario['admin'])) {
            return 'Administrador';
        }
        if (!empty($usuario['agregador'])) {
            return 'Agregador';
        }
        return 'Vendedor';
    }
}

// -----------------------------------------------------------
//  Página desde la que se hizo la acción: "php/x.php (vista=pago)"
// -----------------------------------------------------------
if (!function_exists('aud_pagina_actual')) {
    function aud_pagina_actual(): string
    {
        $script = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
        $real   = realpath($_SERVER['SCRIPT_FILENAME'] ?? '') ?: '';
        $raiz   = realpath(dirname(__DIR__)) ?: '';
        $dentro = $real !== '' && $raiz !== '' && strpos($real, $raiz) === 0;
        $ruta   = $dentro && $script !== '' ? ltrim($script, '/') : '';
        $vista  = preg_replace('/[^a-zA-Z0-9_]/', '', (string) ($_GET['vista'] ?? ''));
        if ($vista !== '') {
            $ruta .= ($ruta === '' ? '' : ' ') . '(vista=' . $vista . ')';
        }
        return mb_substr($ruta, 0, 160);
    }
}

// -----------------------------------------------------------
//  Anotar una acción en la bitácora.
//  $opciones: usuario_id, usuario_nombre, usuario_rol,
//             referencia_id, resultado (exito|aviso|error), detalle
// -----------------------------------------------------------
if (!function_exists('aud_registrar')) {
    function aud_registrar(
        string $modulo,
        string $accion,
        string $descripcion,
        array $opciones = []
    ): void {
        try {
            $usuario = usuario_actual();
            $usuario_id = array_key_exists('usuario_id', $opciones)
                ? ($opciones['usuario_id'] !== null ? (int) $opciones['usuario_id'] : null)
                : ((int) ($usuario['id'] ?? 0) ?: null);
            $nombre = array_key_exists('usuario_nombre', $opciones)
                ? (string) $opciones['usuario_nombre']
                : trim((string) ($usuario['nombre'] ?? ''));
            $rol = array_key_exists('usuario_rol', $opciones)
                ? (string) $opciones['usuario_rol']
                : aud_rol_sesion($usuario);

            $resultado = (string) ($opciones['resultado'] ?? 'exito');
            $resultado = in_array($resultado, ['exito', 'aviso', 'error'], true) ? $resultado : 'exito';

            $detalle = $opciones['detalle'] ?? null;
            if (is_array($detalle)) {
                $detalle = json_encode($detalle, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }

            conexion()->prepare(
                'INSERT INTO auditoria
                    (usuario_id, usuario_nombre, usuario_rol, modulo, accion, descripcion,
                     referencia_id, resultado, detalle, pagina, metodo, ip)
                 VALUES
                    (:uid, :unom, :urol, :mod, :acc, :desc,
                     :ref, :res, :det, :pag, :met, :ip)'
            )->execute([
                ':uid'  => $usuario_id,
                ':unom' => mb_substr($nombre !== '' ? $nombre : 'Sistema', 0, 120),
                ':urol' => mb_substr($rol, 0, 30),
                ':mod'  => mb_substr($modulo, 0, 40),
                ':acc'  => mb_substr($accion, 0, 40),
                ':desc' => mb_substr($descripcion, 0, 255),
                ':ref'  => isset($opciones['referencia_id']) ? (int) $opciones['referencia_id'] : null,
                ':res'  => $resultado,
                ':det'  => $detalle !== null && $detalle !== '' ? (string) $detalle : null,
                ':pag'  => aud_pagina_actual(),
                ':met'  => mb_substr((string) ($_SERVER['REQUEST_METHOD'] ?? ''), 0, 10),
                ':ip'   => mb_substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45),
            ]);
        } catch (\Exception $e) {
            error_log('aud_registrar: ' . $e->getMessage());
        }
    }
}

// -----------------------------------------------------------
//  WHERE de los filtros (lo comparten tabla y PDF)
// -----------------------------------------------------------
if (!function_exists('aud_filtros_sql')) {
    function aud_filtros_sql(array $f): array
    {
        $donde  = [];
        $params = [];

        $modulo = (string) ($f['modulo'] ?? '');
        if ($modulo !== '' && isset(aud_modulos()[$modulo])) {
            $donde[] = 'modulo = :mod';
            $params[':mod'] = $modulo;
        }
        $accion = (string) ($f['accion'] ?? '');
        if ($accion !== '' && isset(aud_acciones()[$accion])) {
            $donde[] = 'accion = :acc';
            $params[':acc'] = $accion;
        }
        $resultado = (string) ($f['resultado'] ?? '');
        if (in_array($resultado, ['exito', 'aviso', 'error'], true)) {
            $donde[] = 'resultado = :res';
            $params[':res'] = $resultado;
        }
        $usuario_id = (int) ($f['usuario_id'] ?? 0);
        if ($usuario_id > 0) {
            $donde[] = 'usuario_id = :uid';
            $params[':uid'] = $usuario_id;
        }
        $texto = trim((string) ($f['texto'] ?? ''));
        if ($texto !== '') {
            $donde[] = '(descripcion LIKE :t1 OR usuario_nombre LIKE :t2 OR detalle LIKE :t3)';
            $params[':t1'] = '%' . $texto . '%';
            $params[':t2'] = '%' . $texto . '%';
            $params[':t3'] = '%' . $texto . '%';
        }
        $desde = (string) ($f['desde'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $desde)) {
            $donde[] = 'creado_en >= :desde';
            $params[':desde'] = $desde . ' 00:00:00';
        }
        $hasta = (string) ($f['hasta'] ?? '');
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta)) {
            $donde[] = 'creado_en <= :hasta';
            $params[':hasta'] = $hasta . ' 23:59:59';
        }

        return [$donde ? 'WHERE ' . implode(' AND ', $donde) : '', $params];
    }
}

if (!function_exists('aud_total')) {
    function aud_total(array $filtros = []): int
    {
        try {
            [$donde, $params] = aud_filtros_sql($filtros);
            $st = conexion()->prepare('SELECT COUNT(*) FROM auditoria ' . $donde);
            $st->execute($params);
            return (int) $st->fetchColumn();
        } catch (\Exception $e) {
            error_log('aud_total: ' . $e->getMessage());
            return 0;
        }
    }
}

if (!function_exists('aud_consulta')) {
    function aud_consulta(array $filtros = [], int $limite = 50, int $desplazamiento = 0): array
    {
        try {
            [$donde, $params] = aud_filtros_sql($filtros);
            $limite = max(1, min(1000, $limite));
            $desplazamiento = max(0, $desplazamiento);
            $st = conexion()->prepare(
                'SELECT * FROM auditoria ' . $donde
                . ' ORDER BY creado_en DESC, auditoria_id DESC
                   LIMIT ' . $limite . ' OFFSET ' . $desplazamiento
            );
            $st->execute($params);
            return $st->fetchAll();
        } catch (\Exception $e) {
            error_log('aud_consulta: ' . $e->getMessage());
            return [];
        }
    }
}

if (!function_exists('aud_usuarios_bitacora')) {
    function aud_usuarios_bitacora(): array
    {
        try {
            return conexion()->query(
                'SELECT usuario_id, MAX(usuario_nombre) AS nombre
                   FROM auditoria
                  WHERE usuario_id IS NOT NULL
                  GROUP BY usuario_id
                  ORDER BY nombre'
            )->fetchAll();
        } catch (\Exception $e) {
            return [];
        }
    }
}
