<?php
// ============================================================
// vistas/user_list.php — Bootstrap 5
// ============================================================

$registros = 5;
$pagina    = max(1, (int)($_GET['pagina'] ?? 1));
$busqueda  = trim($_GET['q'] ?? '');

$url         = 'index.php?vista=user_list&pagina=';
$filtros_url = '';
if ($busqueda)             $filtros_url .= '&q='      . urlencode($busqueda);
if (!empty($_GET['rol']))  $filtros_url .= '&rol='    . urlencode($_GET['rol']);
if (isset($_GET['estado']) && $_GET['estado'] !== '')
    $filtros_url .= '&estado=' . urlencode($_GET['estado']);

$toggle_params = 'pagina=' . $pagina . $filtros_url;
// El token CSRF evita que un enlace externo active o desactive usuarios
$url_accion    = 'php/user_toggle.php?' . $toggle_params . '&csrf=' . urlencode(csrf_token()) . '&';

// ---- Alertas flash ----
if (!empty($_GET['toggle_ok'])) {
    echo '<div class="alert alert-info alert-dismissible fade show" role="alert">
        <strong>¡Éxito!</strong> Usuario ' . htmlspecialchars($_GET['toggle_ok']) . ' correctamente.
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>';
}
if (!empty($_GET['save_ok'])) {
    echo '<div class="alert alert-success alert-dismissible fade show" role="alert">
        <strong>¡Usuario actualizado!</strong> ' . htmlspecialchars($_GET['save_ok']) . '
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>';
}
if (!empty($_GET['toggle_error']) || !empty($_GET['save_error'])) {
    $ek = $_GET['toggle_error'] ?? $_GET['save_error'] ?? '';
    $em = match($ek) {
        'permisos'  => 'No tienes permisos para realizar esta acción.',
        'sin_id'    => 'No se especificó un usuario válido.',
        'csrf'      => 'El enlace expiró. Recarga la página e inténtalo de nuevo.',
        'principal' => 'La cuenta del Administrador Principal no se puede deshabilitar.',
        'admin'     => 'Solo el Administrador Principal puede deshabilitar a otro administrador.',
        default     => 'Ocurrió un error en la operación.',
    };
    echo '<div class="alert alert-danger alert-dismissible fade show" role="alert">
        <strong>¡Error!</strong> ' . $em . '
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>';
}

if(!puede_gestionar_usuarios()) {
    echo '<div class="alert alert-danger"><strong>¡Acceso denegado!</strong> No tienes permisos.</div>';
    exit();
}

$roles_disponibles = [
    ['rol_key' => 'admin',     'rol_label' => 'Administrador'],
    ['rol_key' => 'agregador', 'rol_label' => 'Agregador'],
    ['rol_key' => 'visitante', 'rol_label' => 'Vendedor'],
];

// Jerarquía: solo el Administrador Principal reparte el rol de administrador
$soy_principal = es_admin_principal();
?>

<!-- ====== ENCABEZADO ====== -->
<div class="d-flex align-items-center justify-content-between mb-4 pt-2 flex-wrap gap-3">
    <div>
        <h1 class="fd-section-title mb-0">Gestión de Usuarios</h1>
        <p class="fd-section-subtitle mb-0">Administra las cuentas del sistema</p>
    </div>
    <a href="index.php?vista=user_update" class="btn fd-btn-primary d-flex align-items-center gap-2">
        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16">
            <path d="M8 4a.5.5 0 0 1 .5.5v3h3a.5.5 0 0 1 0 1h-3v3a.5.5 0 0 1-1 0v-3h-3a.5.5 0 0 1 0-1h3v-3A.5.5 0 0 1 8 4"/>
        </svg>
        Nuevo usuario
    </a>
</div>

<!-- ====== FILTROS ====== -->
<div class="fd-filter-bar mb-4">
    <form method="GET" action="index.php">
        <input type="hidden" name="vista"  value="user_list">
        <input type="hidden" name="pagina" value="1">
        <div class="row g-3 align-items-end">
            <div class="col-12 col-md-5">
                <label class="form-label fw-semibold small">Buscar</label>
                <input class="form-control" type="text" name="q"
                       placeholder="Nombre, apellido, usuario o correo…"
                       value="<?= e($busqueda) ?>">
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label fw-semibold small">Rol</label>
                <select class="form-select" name="rol">
                    <option value="">Todos los roles</option>
                    <?php foreach ($roles_disponibles as $r): ?>
                        <option value="<?= e($r['rol_key']) ?>"
                            <?= (isset($_GET['rol']) && $_GET['rol'] === $r['rol_key']) ? 'selected' : '' ?>>
                            <?= e($r['rol_label']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label fw-semibold small">Estado</label>
                <select class="form-select" name="estado">
                    <option value="">Todos</option>
                    <option value="1" <?= (isset($_GET['estado']) && $_GET['estado'] === '1') ? 'selected' : '' ?>>Activo</option>
                    <option value="0" <?= (isset($_GET['estado']) && $_GET['estado'] === '0') ? 'selected' : '' ?>>Inactivo</option>
                </select>
            </div>
            <div class="col-12 col-md-2">
                <div class="d-flex gap-2">
                    <button type="submit" class="btn fd-btn-primary w-100">Buscar</button>
                    <a href="index.php?vista=user_list&pagina=1" class="btn fd-btn-outline">✕</a>
                </div>
            </div>
        </div>
    </form>
</div>

<?php
// ====== CONSULTA BD ======
$inicio = ($pagina > 0) ? (($pagina * $registros) - $registros) : 0;
$where_conditions = ["u.usuario_id != :usuario_actual"];
// El id vive en $_SESSION['usuario']['id'] (v3) o en $_SESSION['usuario_id'] (antiguo)
$params = [':usuario_actual' => (int) ($_SESSION['usuario']['id'] ?? $_SESSION['usuario_id'] ?? 0)];

if(!empty($busqueda)) {
    $st = "%$busqueda%";
    $where_conditions[] = "(LOWER(u.usuario_nombre) LIKE LOWER(:b1)
                          OR LOWER(u.usuario_apellido) LIKE LOWER(:b2)
                          OR LOWER(u.usuario_usuario) LIKE LOWER(:b3)
                          OR LOWER(u.usuario_email) LIKE LOWER(:b4))";
    $params[':b1'] = $st; $params[':b2'] = $st;
    $params[':b3'] = $st; $params[':b4'] = $st;
}
if(isset($_GET['rol']) && !empty($_GET['rol'])) {
    $rf = $_GET['rol'];
    if     ($rf === 'admin')     $where_conditions[] = "r.rol_administrador = 1";
    elseif ($rf === 'agregador') $where_conditions[] = "r.rol_agregador = 1";
    elseif ($rf === 'visitante') $where_conditions[] = "r.rol_visitante = 1";
}
if(isset($_GET['estado']) && $_GET['estado'] !== '') {
    $where_conditions[] = "u.usuario_activo = :estado";
    $params[':estado'] = (int)$_GET['estado'];
}

$where = !empty($where_conditions) ? 'WHERE ' . implode(' AND ', $where_conditions) : '';
$conexion = conexion();

$stmt = $conexion->prepare(
    "SELECT u.*, r.rol_administrador, r.rol_visitante, r.rol_agregador
     FROM usuario u LEFT JOIN roles r ON u.rol_id = r.rol_id
     $where ORDER BY u.usuario_nombre ASC LIMIT $inicio, $registros"
);
foreach ($params as $k => $v) $stmt->bindValue($k, $v);
$stmt->execute();
$datos = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmt2 = $conexion->prepare("SELECT COUNT(u.usuario_id) FROM usuario u LEFT JOIN roles r ON u.rol_id = r.rol_id $where");
foreach ($params as $k => $v) $stmt2->bindValue($k, $v);
$stmt2->execute();
$total = (int)$stmt2->fetchColumn();

$Npaginas = max(1, (int)ceil($total / $registros));
$conexion = null;

// Sin resultados con filtros
if(empty($datos) && ($busqueda || !empty($_GET['rol']) || isset($_GET['estado']) && $_GET['estado'] !== '')) {
    echo '<div class="alert alert-warning">No se encontraron usuarios que coincidan con los criterios.</div>';
}
?>

<!-- ====== TABLA ====== -->
<div class="fd-table-card">
    <div class="table-responsive">
        <table class="table fd-table mb-0">
            <thead>
                <tr>
                    <th class="text-center" style="width:60px">#</th>
                    <th>Usuario</th>
                    <th>Información</th>
                    <th class="text-center">Estado</th>
                    <th class="text-center">Acciones</th>
                </tr>
            </thead>
            <tbody>
            <?php if($total >= 1 && $pagina <= $Npaginas):
                $contador = $inicio + 1;
                foreach($datos as $row): ?>
                <tr>
                    <td class="text-center align-middle">
                        <span class="fd-badge-num"><?= $contador ?></span>
                    </td>
                    <td class="align-middle">
                        <div class="fw-bold"><?= htmlspecialchars($row['usuario_usuario']) ?></div>
                        <div class="text-muted small"><?= htmlspecialchars($row['usuario_email'] ?: '—') ?></div>
                    </td>
                    <td class="align-middle">
                        <div class="fw-semibold"><?= htmlspecialchars($row['usuario_nombre'].' '.$row['usuario_apellido']) ?></div>
                        <div class="d-flex gap-1 mt-1 flex-wrap">
                            <?php if(cuenta_es_admin_principal($row)): ?>
                                <span class="fd-rol fd-rol--admin" title="Cuenta raíz: reparte los roles de administrador">
                                    👑 Administrador Principal
                                </span>
                            <?php elseif($row['rol_administrador'] == 1): ?>
                                <span class="fd-rol fd-rol--admin">Admin</span>
                            <?php endif; ?>
                            <?php if($row['rol_visitante'] == 1): ?>
                                <span class="fd-rol fd-rol--visitante">Vendedor</span>
                            <?php endif; ?>
                            <?php if($row['rol_agregador'] == 1): ?>
                                <span class="fd-rol fd-rol--agregador">Agregador</span>
                            <?php endif; ?>
                        </div>
                    </td>
                    <td class="text-center align-middle">
                        <?php if($row['usuario_activo'] == 1): ?>
                            <span class="fd-estado fd-estado--activo">Activo</span>
                        <?php else: ?>
                            <span class="fd-estado fd-estado--inactivo">Inactivo</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-center align-middle">
                        <?php
                        // Un administrador que no es el Principal no puede tocar la
                        // cuenta principal ni deshabilitar a otros administradores.
                        $es_principal_fila = cuenta_es_admin_principal($row);
                        $bloqueado = !$soy_principal
                            && ($es_principal_fila || (int) $row['rol_administrador'] === 1);
                        ?>
                        <div class="d-flex gap-2 justify-content-center flex-wrap">
                            <?php if ($bloqueado): ?>
                                <span class="text-muted small" style="font-size:.75rem"
                                      title="<?= $es_principal_fila
                                          ? 'Solo el Administrador Principal puede modificar su propia cuenta'
                                          : 'Solo el Administrador Principal puede modificar a otro administrador' ?>">
                                    🔒 Solo el Principal
                                </span>
                            <?php else: ?>
                            <a href="index.php?vista=user_update&user_id_up=<?= $row['usuario_id'] ?>"
                               class="btn btn-sm fd-btn-edit">Editar</a>
                            <?php if($row['usuario_activo'] == 1): ?>
                                <a href="<?= $url_accion ?>user_id_des=<?= $row['usuario_id'] ?>"
                                   class="btn btn-sm fd-btn-disable"
                                   onclick="return confirm('¿Deshabilitar este usuario?')">Deshabilitar</a>
                            <?php else: ?>
                                <a href="<?= $url_accion ?>user_id_hab=<?= $row['usuario_id'] ?>"
                                   class="btn btn-sm fd-btn-enable"
                                   onclick="return confirm('¿Habilitar este usuario?')">Habilitar</a>
                            <?php endif; ?>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
                <?php $contador++; endforeach;
            elseif($total >= 1): ?>
                <tr><td colspan="5" class="text-center py-4">
                    <a href="<?= $url ?>1" class="btn fd-btn-primary">Recargar listado</a>
                </td></tr>
            <?php else: ?>
                <tr><td colspan="5" class="text-center py-5">
                    <div class="py-3">
                        <div style="font-size:3rem">👤</div>
                        <p class="fw-semibold mt-2 mb-1">No hay usuarios registrados</p>
                        <p class="text-muted small">Comienza creando el primer usuario</p>
                    </div>
                </td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <?php if($total > 0 && $pagina <= $Npaginas):
        $ini_reg = $inicio + 1;
        $fin_reg = min($inicio + $registros, $total);
    ?>
    <div class="fd-table-footer">
        <span class="small text-muted">Mostrando <strong><?= $ini_reg ?></strong>–<strong><?= $fin_reg ?></strong> de <strong><?= $total ?></strong> usuarios</span>
    </div>
    <?php endif; ?>
</div>

<!-- ====== PAGINACIÓN ====== -->
<?php if($total >= 1 && $Npaginas > 1):
    $base = 'index.php?vista=user_list' . $filtros_url . '&pagina=';
?>
<nav class="mt-4" aria-label="Paginación">
    <ul class="pagination fd-pagination justify-content-center flex-wrap">
        <!-- Anterior -->
        <li class="page-item <?= $pagina <= 1 ? 'disabled' : '' ?>">
            <a class="page-link" href="<?= $base ?><?= $pagina - 1 ?>">← Anterior</a>
        </li>
        <?php
        $mitad  = 3;
        $pStart = max(1, $pagina - $mitad);
        $pEnd   = min($Npaginas, $pagina + $mitad);
        if($pStart > 1): ?><li class="page-item disabled"><span class="page-link">…</span></li><?php endif;
        for($i = $pStart; $i <= $pEnd; $i++): ?>
            <li class="page-item <?= $i === $pagina ? 'active' : '' ?>">
                <a class="page-link" href="<?= $base ?><?= $i ?>"><?= $i ?></a>
            </li>
        <?php endfor;
        if($pEnd < $Npaginas): ?><li class="page-item disabled"><span class="page-link">…</span></li><?php endif; ?>
        <!-- Siguiente -->
        <li class="page-item <?= $pagina >= $Npaginas ? 'disabled' : '' ?>">
            <a class="page-link" href="<?= $base ?><?= $pagina + 1 ?>">Siguiente →</a>
        </li>
    </ul>
</nav>
<?php endif; ?>
