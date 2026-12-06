<?php
// vistas/inicio.php — Dashboard home con vistas por rol
// La zona horaria la fija config/config.php (APP_TIMEZONE = America/Caracas);
// antes se forzaba aquí otra zona y el saludo y las fechas del panel
// quedaban corridos respecto al resto del sistema.

// ── Fecha en español ───────────────────────────────────
$_dias_es  = ['Domingo','Lunes','Martes','Miércoles','Jueves','Viernes','Sábado'];
$_meses_es = ['enero','febrero','marzo','abril','mayo','junio','julio','agosto','septiembre','octubre','noviembre','diciembre'];
$fecha_es  = $_dias_es[date('w')] . ', ' . date('d') . ' de ' . $_meses_es[date('n')-1] . ' ' . date('Y');

$es_admin     = puede_gestionar_usuarios();
$es_agregador = puede_agregar();
// Si no es admin ni agregador → es cliente/visitante
$es_cliente   = !$es_admin && !$es_agregador;

// ── Datos solo para admin ──────────────────────────────
if ($es_admin) {
    $pdo = obtenerConexion();

    // ── KPIs de usuarios ────────────────────────────────
    $total_usuarios = 0; $activos = 0; $inactivos = 0;
    $admins = 0; $pct_activos = 0; $ultimos = [];
    try {
        $total_usuarios = (int)$pdo->query("SELECT COUNT(*) FROM usuario")->fetchColumn();
        $activos        = (int)$pdo->query("SELECT COUNT(*) FROM usuario WHERE usuario_activo = 1")->fetchColumn();
        $inactivos      = $total_usuarios - $activos;
        $admins         = (int)$pdo->query(
            "SELECT COUNT(*) FROM usuario u JOIN roles r ON u.rol_id = r.rol_id WHERE r.rol_administrador = 1"
        )->fetchColumn();
        $pct_activos    = $total_usuarios > 0 ? round($activos / $total_usuarios * 100) : 0;
        $ultimos        = $pdo->query(
            "SELECT u.usuario_nombre, u.usuario_apellido, u.usuario_usuario,
                    u.usuario_activo, u.creado_en,
                    r.rol_administrador, r.rol_agregador
             FROM usuario u JOIN roles r ON u.rol_id = r.rol_id
             ORDER BY u.usuario_id DESC LIMIT 5"
        )->fetchAll();
    } catch (\Exception $e) {
        error_log('Dashboard admin KPIs error: ' . $e->getMessage());
    }

    // ── KPIs de VENTAS (v18): lo que de verdad le interesa al dueño ──
    $ventas_hoy_n    = 0; $ventas_hoy_usd = 0.0; $ventas_hoy_bs = 0.0;
    $ventas_mes_usd  = 0.0; $ticket_hoy = 0.0;
    $top_vendidos    = [];
    $ventas_vendedor = [];
    try {
        $fila = $pdo->query(
            "SELECT COUNT(*) AS n, COALESCE(SUM(total_usd),0) AS usd, COALESCE(SUM(total_bs),0) AS bs
               FROM venta WHERE fecha >= CURDATE()"
        )->fetch();
        $ventas_hoy_n   = (int) $fila['n'];
        $ventas_hoy_usd = (float) $fila['usd'];
        $ventas_hoy_bs  = (float) $fila['bs'];
        $ticket_hoy     = $ventas_hoy_n > 0 ? $ventas_hoy_usd / $ventas_hoy_n : 0.0;

        $ventas_mes_usd = (float) $pdo->query(
            "SELECT COALESCE(SUM(total_usd),0) FROM venta
              WHERE fecha >= DATE_FORMAT(CURDATE(), '%Y-%m-01')"
        )->fetchColumn();

        // Más vendidos de los últimos 7 días (por unidades)
        $top_vendidos = $pdo->query(
            "SELECT p.producto_nombre, SUM(d.cantidad * COALESCE(d.unidades,1)) AS unidades,
                    SUM(d.subtotal) AS monto
               FROM venta_detalle d
               JOIN venta v    ON v.venta_id = d.venta_id
               JOIN producto p ON p.producto_id = d.producto_id
              WHERE v.fecha >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
              GROUP BY p.producto_id, p.producto_nombre
              ORDER BY unidades DESC
              LIMIT 5"
        )->fetchAll();

        // Ventas de hoy por vendedor
        $ventas_vendedor = $pdo->query(
            "SELECT u.usuario_nombre, u.usuario_apellido, COUNT(*) AS n, SUM(v.total_usd) AS usd
               FROM venta v
               JOIN usuario u ON u.usuario_id = v.usuario_id
              WHERE v.fecha >= CURDATE()
              GROUP BY u.usuario_id, u.usuario_nombre, u.usuario_apellido
              ORDER BY usd DESC
              LIMIT 5"
        )->fetchAll();
    } catch (\Exception $e) {
        error_log('Dashboard ventas KPIs error: ' . $e->getMessage());
    }

    // ── Auto-crear tabla visitas si no existe ───────────────
    try {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS visitas (
                visita_id    INT AUTO_INCREMENT PRIMARY KEY,
                usuario_id   INT         NOT NULL,
                visita_fecha DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
                visita_ip    VARCHAR(45) NOT NULL DEFAULT '',
                CONSTRAINT fk_visita_usuario FOREIGN KEY (usuario_id)
                    REFERENCES usuario(usuario_id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    } catch (\Exception $e) { /* ignorar */ }

    // ── Contadores de visitas ───────────────────────────
    $visitas_clientes   = 0;
    $visitas_agregadores = 0;
    $top_visitas  = [];
    $v_total_reg  = 0;
    $v_total_pags = 1;
    $v_pagina     = 1;
    $v_buscar     = trim($_GET['v_buscar'] ?? '');
    $v_offset     = 0;
    $v_por_pagina = 7;

    try {
        $visitas_clientes = (int)$pdo->query(
            "SELECT COUNT(v.visita_id)
             FROM visitas v
             JOIN usuario u ON v.usuario_id = u.usuario_id
             JOIN roles r   ON u.rol_id = r.rol_id
             WHERE r.rol_administrador = 0 AND r.rol_agregador = 0"
        )->fetchColumn();
        $visitas_agregadores = (int)$pdo->query(
            "SELECT COUNT(v.visita_id)
             FROM visitas v
             JOIN usuario u ON v.usuario_id = u.usuario_id
             JOIN roles r   ON u.rol_id = r.rol_id
             WHERE r.rol_agregador = 1"
        )->fetchColumn();

        // ── Paginación y búsqueda de visitas ────────────────
        $v_pagina = max(1, (int)($_GET['v_pag'] ?? 1));
        $v_offset = ($v_pagina - 1) * $v_por_pagina;

        $where_v  = "WHERE r.rol_administrador = 0";
        $params_v = [];
        if ($v_buscar !== '') {
            $where_v .= " AND (u.usuario_nombre LIKE :b1 OR u.usuario_apellido LIKE :b2 OR u.usuario_usuario LIKE :b3)";
            $params_v = [':b1' => "%$v_buscar%", ':b2' => "%$v_buscar%", ':b3' => "%$v_buscar%"];
        }

        $stmt_cnt = $pdo->prepare(
            "SELECT COUNT(DISTINCT u.usuario_id) FROM usuario u JOIN roles r ON u.rol_id = r.rol_id $where_v"
        );
        $stmt_cnt->execute($params_v);
        $v_total_reg  = (int)$stmt_cnt->fetchColumn();
        $v_total_pags = max(1, (int)ceil($v_total_reg / $v_por_pagina));
        if ($v_pagina > $v_total_pags) $v_pagina = $v_total_pags;
        $v_offset = ($v_pagina - 1) * $v_por_pagina;

        $stmt_v = $pdo->prepare(
            "SELECT u.usuario_nombre, u.usuario_apellido, u.usuario_usuario,
                    r.rol_agregador,
                    COUNT(v.visita_id)             AS total_visitas,
                    MAX(v.visita_fecha)            AS ultima_visita,
                    v2.visita_ip
             FROM usuario u
             JOIN roles r ON u.rol_id = r.rol_id
             LEFT JOIN visitas v  ON v.usuario_id = u.usuario_id
             LEFT JOIN visitas v2 ON v2.visita_id = (
                 SELECT visita_id FROM visitas
                 WHERE usuario_id = u.usuario_id
                 ORDER BY visita_fecha DESC LIMIT 1
             )
             $where_v
             GROUP BY u.usuario_id, u.usuario_nombre, u.usuario_apellido,
                      u.usuario_usuario, r.rol_agregador, v2.visita_ip
             ORDER BY total_visitas DESC
             LIMIT $v_por_pagina OFFSET $v_offset"
        );
        $stmt_v->execute($params_v);
        $top_visitas = $stmt_v->fetchAll();
    } catch (\Exception $e) {
        // La tabla visitas no pudo consultarse; las secciones mostrarán estado vacío
        error_log('Dashboard visitas error: ' . $e->getMessage());
    }
}
?>

<?php if (!empty($_GET['acceso']) && $_GET['acceso'] === 'denegado'): ?>
<div class="alert alert-danger alert-dismissible fade show mb-4" role="alert">
    🔒 <strong>Acceso denegado.</strong> No tienes permisos para acceder a esa sección.
    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
</div>
<?php endif; ?>

<?php 
// ── Alertas de stock bajo para admin y agregador ────────────
$mostrar_alertas_stock = $es_admin || $es_agregador;
$alertas_stock = [];
$productos_agotados = [];
$total_alertas = 0;
if ($mostrar_alertas_stock) {
    $alertas_stock      = obtener_alertas_stock_bajo();
    $productos_agotados = obtener_productos_agotados();
    $total_alertas = count($alertas_stock) + count($productos_agotados);
}

if ($mostrar_alertas_stock && $total_alertas > 0): 
    $bg_color = !empty($productos_agotados) ? '#DC2626' : '#F06A42'; // Orange from image
?>
<div class="fd-stock-alerts mb-4" style="background:<?= $bg_color ?>;border-radius:12px;overflow:hidden;color:white;">
    <div style="padding:1rem 1.25rem;border-bottom:1px solid rgba(255,255,255,0.2);display:flex;align-items:center;gap:10px;">
        <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor" viewBox="0 0 16 16"><path d="M7.938 2.016A.13.13 0 0 1 8.002 2a.13.13 0 0 1 .063.016.146.146 0 0 1 .054.057l6.857 11.667c.036.06.035.124.002.183a.163.163 0 0 1-.054.06.116.116 0 0 1-.066.017H1.146a.115.115 0 0 1-.066-.017.163.163 0 0 1-.054-.06.176.176 0 0 1 .002-.183L7.884 2.073a.147.147 0 0 1 .054-.057zm1.044-.45a1.13 1.13 0 0 0-1.96 0L.165 13.233c-.457.778.091 1.767.98 1.767h13.713c.889 0 1.438-.99.98-1.767L8.982 1.566z"/><path d="M7.002 12a1 1 0 1 1 2 0 1 1 0 0 1-2 0zM7.1 5.995a.905.905 0 1 1 1.8 0l-.35 3.507a.552.552 0 0 1-1.1 0L7.1 5.995z"/></svg>
        <span style="font-family:var(--fuente-titulo);font-size:1.05rem;font-weight:700;">
            <?php if (!empty($productos_agotados)): ?>
                <?= count($productos_agotados) ?> producto<?= count($productos_agotados) !== 1 ? 's' : '' ?> agotado<?= count($productos_agotados) !== 1 ? 's' : '' ?>
                <?php if (!empty($alertas_stock)): ?>
                    y <?= count($alertas_stock) ?> con stock bajo
                <?php endif; ?>
            <?php else: ?>
                <?= count($alertas_stock) ?> producto<?= count($alertas_stock) !== 1 ? 's' : '' ?> con stock bajo
            <?php endif; ?>
        </span>
        <a href="index.php?vista=stock_bajo" style="margin-left:auto;color:#fff;text-decoration:underline;font-size:.75rem;font-weight:700;white-space:nowrap;">
            Ver todo en Alertas de Stock →
        </a>
    </div>
    <div style="padding:0.75rem 1.25rem;background:rgba(255,255,255,0.1);font-size:0.8rem;font-weight:600;display:flex;flex-direction:column;gap:12px;">
        <?php
        // Cada alerta lleva el enlace a la ficha del producto y un botón
        // para reponer: si hay unidades en el almacén va directo al
        // TRASLADO (asignaciones filtradas por ese medicamento); si no,
        // a la ENTRADA de mercancía nueva. v18.
        $fila_alerta = function (array $prod, bool $agotado) {
            $pid  = (int) $prod['producto_id'];
            $hay_almacen = (int) $prod['almacen'] > 0;
            if ($hay_almacen) {
                $url_accion = 'index.php?vista=asignaciones&dep=almacen&producto=' . $pid;
                $txt_accion = 'Trasladar';
            } else {
                $url_accion = 'index.php?vista=asignaciones&nuevo=1&producto=' . $pid;
                $txt_accion = 'Reponer';
            }
            $url_ficha   = 'index.php?vista=producto_form&id=' . $pid;
            ?>
            <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;padding:4px 0;">
                <a href="<?= e($url_ficha) ?>" style="color:white;text-decoration:none;font-weight:700;">
                    <?= e($prod['producto_nombre']) ?>
                </a>
                <?php if ($agotado): ?>
                    <span style="background:rgba(0,0,0,.25);padding:1px 7px;border-radius:99px;font-size:.7rem;"
                          title="Sin unidades en el estante. En almacén: <?= (int) $prod['almacen'] ?>">
                        0 en estante<?= (int) $prod['almacen'] > 0 ? ' · ' . (int) $prod['almacen'] . ' en almacén' : '' ?>
                    </span>
                <?php else: ?>
                    <span style="background:rgba(0,0,0,.25);padding:1px 7px;border-radius:99px;font-size:.7rem;"
                          title="Unidades en el estante / mínimo. En almacén: <?= (int) $prod['almacen'] ?>">
                        <?= (int) $prod['estante'] ?>/<?= (int) $prod['stock_minimo'] ?>
                        <?= (int) $prod['almacen'] > 0 ? ' · ' . (int) $prod['almacen'] . ' alm.' : '' ?>
                    </span>
                <?php endif; ?>
                <a href="<?= e($url_accion) ?>"
                   style="background:#fff;color:<?= $agotado ? '#B91C1C' : '#9A3412' ?>;text-decoration:none;
                          padding:3px 10px;border-radius:99px;font-size:.72rem;font-weight:800;
                          display:inline-flex;align-items:center;gap:4px;white-space:nowrap;">
                    <svg xmlns="http://www.w3.org/2000/svg" width="11" height="11" fill="currentColor" viewBox="0 0 16 16"><path d="M8 1a.5.5 0 0 1 .5.5V7h5.5a.5.5 0 0 1 0 1H8.5v5.5a.5.5 0 0 1-1 0V8H2a.5.5 0 0 1 0-1h5.5V1.5A.5.5 0 0 1 8 1"/></svg>
                    <?= $txt_accion ?>
                </a>
            </div>
            <?php
        };
        ?>
        <?php if (!empty($productos_agotados)): ?>
            <div>
                <div style="color:#FFF0F0;margin-bottom:4px;">⚠️ SIN UNIDADES EN EL ESTANTE (no se pueden vender):</div>
                <?php foreach ($productos_agotados as $pa) { $fila_alerta($pa, true); } ?>
            </div>
        <?php endif; ?>
        <?php if (!empty($alertas_stock)): ?>
            <div>
                <div style="color:#FFF0F0;margin-bottom:4px;">⚠️ STOCK BAJO EN EL ESTANTE (por debajo del mínimo):</div>
                <?php foreach ($alertas_stock as $as) { $fila_alerta($as, false); } ?>
            </div>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>


<?php /* ╔══════════════════════════════════════════════════════╗
         ║              VISTA ADMINISTRADOR                    ║
         ╚══════════════════════════════════════════════════════╝ */
if ($es_admin): ?>

<!-- NOTIFICACIONES DE SOLICITUDES DE STOCK PENDIENTES (para admin) -->
<?php
$solicitudes_pendientes = [];
$total_solicitudes = 0;
try {
    $pdo_sol = obtenerConexion();
    $stmt_sol = $pdo_sol->query(
        "SELECT ss.solicitud_id, ss.cantidad_solicitada, ss.comentario, ss.creado_en,
                p.producto_nombre, u.usuario_nombre, u.usuario_apellido
         FROM solicitudes_stock ss
         JOIN producto p ON p.producto_id = ss.producto_id
         JOIN usuario u ON u.usuario_id = ss.usuario_id
         WHERE ss.estado = 'pendiente'
         ORDER BY ss.creado_en DESC
         LIMIT 20"
    );
    $solicitudes_pendientes = $stmt_sol->fetchAll();
    $total_solicitudes = count($solicitudes_pendientes);
} catch (Exception $e) {
    $solicitudes_pendientes = [];
}
?>
<?php if ($total_solicitudes > 0): ?>
<div class="fd-stock-alerts mb-4" style="background:var(--fondo-tarjeta);border-radius:var(--borde-radio-lg);border:2px solid #8B5CF6;box-shadow:0 3px 0 #8B5CF6,0 6px 16px rgba(139,92,246,.08);overflow:hidden">
    <div style="background:linear-gradient(135deg,#8B5CF6 0%,#6D28D9 100%);padding:.65rem 1rem;display:flex;align-items:center;gap:.6rem">
        <span style="font-size:1.2rem">📝</span>
        <span style="font-family:var(--fuente-titulo);font-size:.85rem;font-weight:800;color:#fff">
            <?= $total_solicitudes ?> solicitud<?= $total_solicitudes !== 1 ? 'es' : '' ?> de stock pendiente<?= $total_solicitudes !== 1 ? 's' : '' ?>
        </span>
        <button onclick="this.closest('.fd-stock-alerts').remove()" style="margin-left:auto;background:rgba(255,255,255,.2);border:none;color:#fff;width:26px;height:26px;border-radius:50%;cursor:pointer;font-size:.8rem;line-height:1">×</button>
    </div>
    <div style="padding:.6rem 1rem;max-height:250px;overflow-y:auto">
        <?php foreach ($solicitudes_pendientes as $sol): ?>
            <div style="display:flex;align-items:flex-start;gap:.5rem;padding:.35rem 0;border-bottom:1px solid rgba(0,0,0,.04)">
                <div style="font-size:.72rem;color:#6D28D9;font-weight:700;background:#F5F3FF;padding:2px 8px;border-radius:4px;white-space:nowrap;margin-top:2px">
                    <?= e($sol['producto_nombre']) ?>
                </div>
                <div style="font-size:.72rem;flex:1">
                    <strong><?= e($sol['usuario_nombre'].' '.$sol['usuario_apellido']) ?></strong>
                    solicitó <strong><?= (int)$sol['cantidad_solicitada'] ?> uds.</strong>
                    <?= $sol['comentario'] ? '<br>"'.e($sol['comentario']).'"' : '' ?>
                </div>
                <div style="font-size:.65rem;color:var(--texto-placeholder);white-space:nowrap">
                    <?= date('d/m H:i', strtotime($sol['creado_en'])) ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- HERO ADMIN -->
<div style="background: linear-gradient(90deg, #1A365D 0%, #0F172A 100%); border-radius: 16px; padding: 1.5rem; color: white; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 1rem; margin-bottom: 2rem; box-shadow: 0 10px 25px -5px rgba(15, 23, 42, 0.5);">
    <div style="display: flex; align-items: center; gap: 1.5rem;">
        <div style="background: #F5A623; color: #1A365D; width: 64px; height: 64px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 2rem; font-weight: 800; font-family: var(--fuente-titulo); box-shadow: 0 4px 12px rgba(245, 166, 35, 0.4);">
            <?= strtoupper(substr(explode(' ', $nombre_usuario)[0], 0, 1)) ?>
        </div>
        <div>
            <div style="text-transform: uppercase; font-size: 0.75rem; letter-spacing: 1px; color: #94A3B8; margin-bottom: 0.25rem; font-weight: 600;">
                Panel de administración - Farmacia
            </div>
            <h1 style="font-family: var(--fuente-titulo); font-weight: 800; font-size: clamp(1.4rem, 4vw, 2.2rem); margin: 0; margin-bottom: 0.5rem;">
                ¡Bienvenido, <?= e(explode(' ', $nombre_usuario)[0]) ?>! 👋
            </h1>
            <div style="display: flex; align-items: center; gap: 1rem; font-size: 0.85rem;">
                <span style="color: #F5A623; font-weight: 600; display: flex; align-items: center; gap: 0.25rem;">
                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="currentColor" viewBox="0 0 16 16"><path d="M8 8a3 3 0 1 0 0-6 3 3 0 0 0 0 6m2-3a2 2 0 1 1-4 0 2 2 0 0 1 4 0m4 8c0 1-1 1-1 1H3s-1 0-1-1 1-4 6-4 6 3 6 4"/></svg>
                    Administrador
                </span>
                <span style="color: #94A3B8; display: flex; align-items: center; gap: 0.25rem;">
                    <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" fill="currentColor" viewBox="0 0 16 16"><path d="M8 3.5a.5.5 0 0 0-1 0V9a.5.5 0 0 0 .252.434l3.5 2a.5.5 0 0 0 .496-.868L8 8.71z"/><path d="M8 16A8 8 0 1 0 8 0a8 8 0 0 0 0 16m7-8A7 7 0 1 1 1 8a7 7 0 0 1 14 0"/></svg>
                    <?= $fecha_es ?>
                </span>
            </div>
        </div>
    </div>
    <a href="index.php?vista=user_list&pagina=1" class="d-none d-md-flex" style="background: #F5C400; color: #1E293B; text-decoration: none; padding: 0.8rem 1.25rem; border-radius: 8px; font-weight: 700; align-items: center; gap: 0.5rem; transition: transform 0.2s, box-shadow 0.2s; white-space: nowrap;">
        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" viewBox="0 0 16 16"><path d="M15 14s1 0 1-1-1-4-5-4-5 3-5 4 1 1 1 1zm-7.978-1L7 12.996c.001-.264.167-1.03.76-1.72C8.312 10.629 9.282 10 11 10c1.717 0 2.687.63 3.24 1.276.593.69.758 1.457.76 1.72l-.008.002-.014.002zM11 7a2 2 0 1 0 0-4 2 2 0 0 0 0 4m3-2a3 3 0 1 1-6 0 3 3 0 0 1 6 0M6.936 9.28a6 6 0 0 0-1.23-.247A7 7 0 0 0 5 9c-4 0-5 3-5 4q0 1 1 1h4.216A2.24 2.24 0 0 1 5 13c0-1.01.377-2.042 1.09-2.904.243-.294.526-.569.846-.816M4.92 10A5.5 5.5 0 0 0 4 13H1c0-.26.164-1.03.76-1.724.545-.636 1.492-1.256 3.16-1.275ZM1.5 5.5a3 3 0 1 1 6 0 3 3 0 0 1-6 0m3-2a2 2 0 1 0 0 4 2 2 0 0 0 0-4"/></svg>
        Gestionar Usuarios
    </a>
</div>

<!-- KPI CARDS (v18): ventas e ingresos, no gestión de usuarios -->
<div class="row g-3 g-lg-4 mb-4">
    <div class="col-6 col-lg-3">
        <div style="background: linear-gradient(135deg, #0284C7 0%, #0369A1 100%); color: white; border-radius: 16px; padding: 1.25rem; position: relative; overflow: hidden; height: 100%; box-shadow: 0 4px 15px rgba(2, 132, 199, 0.25);">
            <div style="background: rgba(255,255,255,0.15); width: 38px; height: 38px; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin-bottom: .75rem;">
                <i class="fas fa-cash-register"></i>
            </div>
            <div style="font-family: var(--fuente-titulo); font-size: 1.9rem; font-weight: 800; line-height: 1;">$<?= number_format($ventas_hoy_usd, 2) ?></div>
            <div style="font-size: .72rem; font-weight: 700; text-transform: uppercase; letter-spacing: .5px; opacity: .9; margin-top: .25rem;">Ventas de hoy</div>
            <div style="position: absolute; right: -20px; top: -20px; width: 90px; height: 90px; background: rgba(255,255,255,0.1); border-radius: 50%;"></div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div style="background: linear-gradient(135deg, #16A34A 0%, #15803D 100%); color: white; border-radius: 16px; padding: 1.25rem; position: relative; overflow: hidden; height: 100%; box-shadow: 0 4px 15px rgba(22, 163, 74, 0.25);">
            <div style="background: rgba(255,255,255,0.15); width: 38px; height: 38px; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin-bottom: .75rem;">
                <i class="fas fa-coins"></i>
            </div>
            <div style="font-family: var(--fuente-titulo); font-size: 1.9rem; font-weight: 800; line-height: 1;">Bs. <?= number_format($ventas_hoy_bs, 2, ',', '.') ?></div>
            <div style="font-size: .72rem; font-weight: 700; text-transform: uppercase; letter-spacing: .5px; opacity: .9; margin-top: .25rem;">Ingresos de hoy</div>
            <div style="position: absolute; right: -20px; top: -20px; width: 90px; height: 90px; background: rgba(255,255,255,0.1); border-radius: 50%;"></div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div style="background: linear-gradient(135deg, #7C3AED 0%, #6D28D9 100%); color: white; border-radius: 16px; padding: 1.25rem; position: relative; overflow: hidden; height: 100%; box-shadow: 0 4px 15px rgba(124, 58, 237, 0.25);">
            <div style="background: rgba(255,255,255,0.15); width: 38px; height: 38px; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin-bottom: .75rem;">
                <i class="fas fa-receipt"></i>
            </div>
            <div style="font-family: var(--fuente-titulo); font-size: 1.9rem; font-weight: 800; line-height: 1;"><?= (int) $ventas_hoy_n ?></div>
            <div style="font-size: .72rem; font-weight: 700; text-transform: uppercase; letter-spacing: .5px; opacity: .9; margin-top: .25rem;">Transacciones de hoy</div>
            <div style="font-size: .72rem; opacity: .8; margin-top: .35rem;">Ticket promedio: $<?= number_format($ticket_hoy, 2) ?></div>
            <div style="position: absolute; right: -20px; top: -20px; width: 90px; height: 90px; background: rgba(255,255,255,0.1); border-radius: 50%;"></div>
        </div>
    </div>
    <div class="col-6 col-lg-3">
        <div style="background: linear-gradient(135deg, #EA580C 0%, #C2410C 100%); color: white; border-radius: 16px; padding: 1.25rem; position: relative; overflow: hidden; height: 100%; box-shadow: 0 4px 15px rgba(234, 88, 12, 0.25);">
            <div style="background: rgba(255,255,255,0.15); width: 38px; height: 38px; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin-bottom: .75rem;">
                <i class="fas fa-chart-line"></i>
            </div>
            <div style="font-family: var(--fuente-titulo); font-size: 1.9rem; font-weight: 800; line-height: 1;">$<?= number_format($ventas_mes_usd, 2) ?></div>
            <div style="font-size: .72rem; font-weight: 700; text-transform: uppercase; letter-spacing: .5px; opacity: .9; margin-top: .25rem;">Ventas del mes</div>
            <div style="position: absolute; right: -20px; top: -20px; width: 90px; height: 90px; background: rgba(255,255,255,0.1); border-radius: 50%;"></div>
        </div>
    </div>
</div>

<!-- MÁS VENDIDOS + VENTAS POR VENDEDOR (v18) -->
<div class="row g-4 mb-4">
    <div class="col-lg-7">
        <div style="background: white; border-radius: 16px; overflow: hidden; height: 100%; box-shadow: 0 4px 20px rgba(0,0,0,0.05); border: 1px solid #E2E8F0;">
            <div style="background: #1A365D; color: #F5C400; padding: .9rem 1.25rem; font-weight: 800; font-family: var(--fuente-titulo); font-size: .95rem; display: flex; align-items: center; gap: .6rem; text-transform: uppercase; letter-spacing: .5px;">
                <i class="fas fa-ranking-star"></i> Más vendidos · últimos 7 días
            </div>
            <div style="padding: .5rem 1.25rem 1rem;">
                <?php if (empty($top_vendidos)): ?>
                    <p class="text-center text-muted py-3 mb-0" style="font-size:.85rem">Aún no hay ventas esta semana.</p>
                <?php else: ?>
                    <?php $max_u = max(1, (int) $top_vendidos[0]['unidades']); foreach ($top_vendidos as $i => $tv): ?>
                    <div style="display:flex;align-items:center;gap:.75rem;padding:.5rem 0;<?= $i < count($top_vendidos) - 1 ? 'border-bottom:1px solid #F1F5F9;' : '' ?>">
                        <span style="background:#F1F5F9;color:#475569;font-weight:800;border-radius:8px;width:26px;height:26px;display:inline-flex;align-items:center;justify-content:center;font-size:.8rem;flex-shrink:0;"><?= $i + 1 ?></span>
                        <div style="flex-grow:1;min-width:0;">
                            <div style="font-weight:600;color:#1E293B;font-size:.88rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;"><?= e($tv['producto_nombre']) ?></div>
                            <div style="height:5px;background:#F1F5F9;border-radius:99px;margin-top:3px;overflow:hidden;">
                                <div style="height:100%;width:<?= round((int) $tv['unidades'] / $max_u * 100) ?>%;background:linear-gradient(90deg,#0284C7,#16A34A);border-radius:99px;"></div>
                            </div>
                        </div>
                        <div style="text-align:right;flex-shrink:0;">
                            <div style="font-weight:800;color:#1E293B;font-size:.9rem;"><?= (int) $tv['unidades'] ?> <span style="font-size:.7rem;color:#64748B;font-weight:600;">uds.</span></div>
                            <div style="font-size:.72rem;color:#64748B;">$<?= number_format((float) $tv['monto'], 2) ?></div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div style="background: white; border-radius: 16px; overflow: hidden; height: 100%; box-shadow: 0 4px 20px rgba(0,0,0,0.05); border: 1px solid #E2E8F0;">
            <div style="background: #1A365D; color: #F5C400; padding: .9rem 1.25rem; font-weight: 800; font-family: var(--fuente-titulo); font-size: .95rem; display: flex; align-items: center; gap: .6rem; text-transform: uppercase; letter-spacing: .5px;">
                <i class="fas fa-user-tag"></i> Ventas por vendedor · hoy
            </div>
            <div style="padding: .5rem 1.25rem 1rem;">
                <?php if (empty($ventas_vendedor)): ?>
                    <p class="text-center text-muted py-3 mb-0" style="font-size:.85rem">Nadie ha vendido hoy todavía.</p>
                <?php else: ?>
                    <?php foreach ($ventas_vendedor as $vv): ?>
                    <div style="display:flex;align-items:center;gap:.75rem;padding:.55rem 0;border-bottom:1px solid #F1F5F9;">
                        <div style="background:#5D87FF;color:#fff;width:32px;height:32px;border-radius:50%;display:inline-flex;align-items:center;justify-content:center;font-weight:700;font-size:.85rem;flex-shrink:0;"><?= strtoupper(substr($vv['usuario_nombre'], 0, 1)) ?></div>
                        <div style="flex-grow:1;">
                            <div style="font-weight:600;color:#1E293B;font-size:.88rem;"><?= e(trim($vv['usuario_nombre'] . ' ' . $vv['usuario_apellido'])) ?></div>
                            <div style="font-size:.72rem;color:#94A3B8;"><?= (int) $vv['n'] ?> venta<?= (int) $vv['n'] !== 1 ? 's' : '' ?></div>
                        </div>
                        <div style="font-weight:800;color:#16A34A;font-size:.95rem;">$<?= number_format((float) $vv['usd'], 2) ?></div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- MÓDULOS + ACTIVIDAD -->
<div class="row g-4">
    <div class="col-lg-6">
        <div style="background: white; border-radius: 16px; overflow: hidden; height: 100%; box-shadow: 0 4px 20px rgba(0,0,0,0.05); border: 1px solid #E2E8F0;">
            <div style="background: #1A365D; color: #F5C400; padding: 1.25rem 1.5rem; font-weight: 800; font-family: var(--fuente-titulo); font-size: 1.1rem; display: flex; align-items: center; gap: 0.75rem; text-transform: uppercase; letter-spacing: 0.5px;">
                <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor" viewBox="0 0 16 16"><path d="M8.354 1.146a.5.5 0 0 0-.708 0l-6 6A.5.5 0 0 0 1.5 7.5v7a.5.5 0 0 0 .5.5h4.5a.5.5 0 0 0 .5-.5v-4h2v4a.5.5 0 0 0 .5.5H14a.5.5 0 0 0 .5-.5v-7a.5.5 0 0 0-.146-.354z"/></svg>
                Módulos del sistema
            </div>
            <div style="padding: 1.5rem;">
                <div class="row g-3">
                    <div class="col-6">
                        <a href="index.php?vista=user_list&pagina=1" style="display:block; background:#F8FAFC; border:1px solid #E2E8F0; border-radius:12px; padding:1.25rem; text-decoration:none; color:#1E293B; transition:all 0.2s;" onmouseover="this.style.borderColor='#0284C7'; this.style.boxShadow='0 4px 12px rgba(2,132,199,0.1)';" onmouseout="this.style.borderColor='#E2E8F0'; this.style.boxShadow='none';">
                            <div style="color:#0284C7; margin-bottom:0.75rem;"><svg xmlns="http://www.w3.org/2000/svg" width="26" height="26" fill="currentColor" viewBox="0 0 16 16"><path d="M7 14s-1 0-1-1 1-4 5-4 5 3 5 4-1 1-1 1zm4-6a3 3 0 1 0 0-6 3 3 0 0 0 0 6m-5.784 6A2.24 2.24 0 0 1 5 13c0-1.355.68-2.75 1.936-3.72A6.3 6.3 0 0 0 5 9c-4 0-5 3-5 4s1 1 1 1zM4.5 8a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5"/></svg></div>
                            <div style="font-weight:700; font-size:1rem; margin-bottom:0.25rem;">Usuarios</div>
                            <div style="font-size:0.75rem; color:#64748B;">Gestión de cuentas</div>
                        </a>
                    </div>
                    <div class="col-6">
                        <a href="index.php?vista=productos" style="display:block; background:#F8FAFC; border:1px solid #E2E8F0; border-radius:12px; padding:1.25rem; text-decoration:none; color:#1E293B; transition:all 0.2s;" onmouseover="this.style.borderColor='#0284C7'; this.style.boxShadow='0 4px 12px rgba(2,132,199,0.1)';" onmouseout="this.style.borderColor='#E2E8F0'; this.style.boxShadow='none';">
                            <div style="color:#0284C7; margin-bottom:0.75rem;"><svg xmlns="http://www.w3.org/2000/svg" width="26" height="26" fill="currentColor" viewBox="0 0 16 16"><path d="M0 2.5A.5.5 0 0 1 .5 2H2a.5.5 0 0 1 .485.379L2.89 4H14.5a.5.5 0 0 1 .485.621l-1.5 6A.5.5 0 0 1 13 11H4a.5.5 0 0 1-.485-.379L1.61 3H.5a.5.5 0 0 1-.5-.5"/></svg></div>
                            <div style="font-weight:700; font-size:1rem; margin-bottom:0.25rem;">Productos</div>
                            <div style="font-size:0.75rem; color:#64748B;">Catálogo completo</div>
                        </a>
                    </div>
                    <div class="col-6">
                        <a href="index.php?vista=asignaciones" style="display:block; background:#F8FAFC; border:1px solid #E2E8F0; border-radius:12px; padding:1.25rem; text-decoration:none; color:#1E293B; transition:all 0.2s;" onmouseover="this.style.borderColor='#0284C7'; this.style.boxShadow='0 4px 12px rgba(2,132,199,0.1)';" onmouseout="this.style.borderColor='#E2E8F0'; this.style.boxShadow='none';">
                            <div style="color:#0284C7; margin-bottom:0.75rem;"><svg xmlns="http://www.w3.org/2000/svg" width="26" height="26" fill="currentColor" viewBox="0 0 16 16"><path d="M0 1.5A.5.5 0 0 1 .5 1H2a.5.5 0 0 1 .485.379L2.89 3H14.5a.5.5 0 0 1 .485.621l-1.5 6A.5.5 0 0 1 13 10H4a.5.5 0 0 1-.485-.379"/></svg></div>
                            <div style="font-weight:700; font-size:1rem; margin-bottom:0.25rem;">Inventario</div>
                            <div style="font-size:0.75rem; color:#64748B;">Control de stock</div>
                        </a>
                    </div>
                    <div class="col-6">
                        <a href="index.php?vista=ventas_listado" style="display:block; background:#F8FAFC; border:1px solid #E2E8F0; border-radius:12px; padding:1.25rem; text-decoration:none; color:#1E293B; transition:all 0.2s;" onmouseover="this.style.borderColor='#0284C7'; this.style.boxShadow='0 4px 12px rgba(2,132,199,0.1)';" onmouseout="this.style.borderColor='#E2E8F0'; this.style.boxShadow='none';">
                            <div style="color:#0284C7; margin-bottom:0.75rem;"><svg xmlns="http://www.w3.org/2000/svg" width="26" height="26" fill="currentColor" viewBox="0 0 16 16"><path d="M0 4a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2z"/></svg></div>
                            <div style="font-weight:700; font-size:1rem; margin-bottom:0.25rem;">Ventas</div>
                            <div style="font-size:0.75rem; color:#64748B;">Registro histórico</div>
                        </a>
                    </div>
                    <!-- v5: nuevos módulos -->
                    <div class="col-6">
                        <a href="index.php?vista=tasacion" style="display:block; background:#F8FAFC; border:1px solid #E2E8F0; border-radius:12px; padding:1.25rem; text-decoration:none; color:#1E293B; transition:all 0.2s;" onmouseover="this.style.borderColor='#0284C7'; this.style.boxShadow='0 4px 12px rgba(2,132,199,0.1)';" onmouseout="this.style.borderColor='#E2E8F0'; this.style.boxShadow='none';">
                            <div style="color:#0284C7; margin-bottom:0.75rem;"><svg xmlns="http://www.w3.org/2000/svg" width="26" height="26" fill="currentColor" viewBox="0 0 16 16"><path d="M4 10.781c.148 1.667 1.513 2.85 3.591 3.003V15h1.043v-1.216c2.27-.179 3.678-1.438 3.678-3.3 0-1.59-.947-2.51-2.956-3.028l-.722-.187V3.467c1.122.11 1.879.714 2.07 1.616h1.47c-.166-1.6-1.54-2.748-3.54-2.875V1H7.591v1.233c-1.939.23-3.27 1.472-3.27 3.156 0 1.454.966 2.483 2.661 2.917l.61.162v4.031c-1.149-.17-1.94-.8-2.131-1.718zm3.391-3.836c-1.043-.263-1.6-.825-1.6-1.616 0-.944.704-1.641 1.8-1.828v3.495l-.2-.05zm1.591 1.872c1.287.323 1.852.859 1.852 1.769 0 1.097-.826 1.828-2.2 1.939V8.73z"/></svg></div>
                            <div style="font-weight:700; font-size:1rem; margin-bottom:0.25rem;">Tasación</div>
                            <div style="font-size:0.75rem; color:#64748B;">Tasa de cambio del día</div>
                        </a>
                    </div>
                    <div class="col-6">
                        <a href="index.php?vista=categorias" style="display:block; background:#F8FAFC; border:1px solid #E2E8F0; border-radius:12px; padding:1.25rem; text-decoration:none; color:#1E293B; transition:all 0.2s;" onmouseover="this.style.borderColor='#0284C7'; this.style.boxShadow='0 4px 12px rgba(2,132,199,0.1)';" onmouseout="this.style.borderColor='#E2E8F0'; this.style.boxShadow='none';">
                            <div style="color:#0284C7; margin-bottom:0.75rem;"><svg xmlns="http://www.w3.org/2000/svg" width="26" height="26" fill="currentColor" viewBox="0 0 16 16"><path d="M2 2a1 1 0 0 1 1-1h4.586a1 1 0 0 1 .707.293l7 7a1 1 0 0 1 0 1.414l-4.586 4.586a1 1 0 0 1-1.414 0l-7-7A1 1 0 0 1 2 6.586zm3.5 4a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3"/></svg></div>
                            <div style="font-weight:700; font-size:1rem; margin-bottom:0.25rem;">Categorías</div>
                            <div style="font-size:0.75rem; color:#64748B;">Clasificación de productos</div>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-6">
        <div style="background: white; border-radius: 16px; overflow: hidden; height: 100%; box-shadow: 0 4px 20px rgba(0,0,0,0.05); border: 1px solid #E2E8F0;">
            <div style="background: #1A365D; color: #F5C400; padding: 1.25rem 1.5rem; font-weight: 800; font-family: var(--fuente-titulo); font-size: 1.1rem; display: flex; align-items: center; justify-content: space-between; text-transform: uppercase; letter-spacing: 0.5px;">
                <div style="display: flex; align-items: center; gap: 0.75rem;">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor" viewBox="0 0 16 16"><path d="M8 3.5a.5.5 0 0 0-1 0V9a.5.5 0 0 0 .252.434l3.5 2a.5.5 0 0 0 .496-.868L8 8.71z"/><path d="M8 16A8 8 0 1 0 8 0a8 8 0 0 0 0 16m7-8A7 7 0 1 1 1 8a7 7 0 0 1 14 0"/></svg>
                    Usuarios recientes
                </div>
                <div style="display:flex;gap:.5rem;align-items:center;">
                    <button id="btn-refrescar-usuarios" title="Actualizar lista" onclick="refrescarUsuariosRecientes()" style="background:rgba(245,196,0,.2);border:none;color:#F5C400;padding:.35rem .65rem;border-radius:6px;cursor:pointer;font-size:.85rem;display:flex;align-items:center;gap:.35rem;font-weight:700;transition:background .2s;" onmouseover="this.style.background='rgba(245,196,0,.35)'" onmouseout="this.style.background='rgba(245,196,0,.2)'">
                        <svg id="icon-refresh-usr" xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="currentColor" viewBox="0 0 16 16"><path fill-rule="evenodd" d="M8 3a5 5 0 1 0 4.546 2.914.5.5 0 0 1 .908-.417A6 6 0 1 1 8 2z"/><path d="M8 4.466V.534a.25.25 0 0 1 .41-.192l2.36 1.966c.12.1.12.284 0 .384L8.41 4.658A.25.25 0 0 1 8 4.466"/></svg>
                        Actualizar
                    </button>
                    <a href="index.php?vista=user_list&pagina=1" style="background: rgba(245, 196, 0, 0.2); color: #F5C400; text-decoration: none; padding: 0.35rem 0.75rem; border-radius: 6px; font-size: 0.75rem; font-weight: 700; text-transform: none; transition: background 0.2s;" onmouseover="this.style.background='rgba(245, 196, 0, 0.3)';" onmouseout="this.style.background='rgba(245, 196, 0, 0.2)';">Ver todos</a>
                </div>
            </div>
            <div style="padding: 0;" id="usuarios-recientes-lista">
                <?php if (empty($ultimos)): ?>
                    <p class="text-center text-muted py-4 m-0">No hay usuarios registrados.</p>
                <?php else: ?>
                <ul style="list-style: none; padding: 0; margin: 0;">
                    <?php 
                        $avatar_colors = ['#5D87FF', '#F5C400', '#13DEB9', '#FA896B', '#8B5CF6', '#EC4899'];
                        foreach ($ultimos as $idx => $u):
                        $inicial = strtoupper(substr($u['usuario_nombre'], 0, 1));
                        if ($u['rol_administrador'])   { $rol_txt = 'Admin';    $rol_bg = '#FEF3C7'; $rol_col = '#B45309'; }
                        elseif ($u['rol_agregador'])   { $rol_txt = 'Agregador'; $rol_bg = '#DCFCE7'; $rol_col = '#15803D'; }
                        else                           { $rol_txt = 'Vendedor'; $rol_bg = '#F1F5F9'; $rol_col = '#475569'; }
                        $dot = $u['usuario_activo'] ? '#10B981' : '#EF4444';
                        $color_idx = abs(crc32($u['usuario_nombre'])) % count($avatar_colors);
                        $avatar_bg = $avatar_colors[$color_idx];
                        $avatar_txt = ($avatar_bg == '#F5C400' || $avatar_bg == '#13DEB9') ? '#0F172A' : '#ffffff';
                        $is_last = ($idx === count($ultimos) - 1);
                    ?>
                    <li style="display: flex; align-items: center; gap: 1rem; padding: 1rem 1.5rem; <?= !$is_last ? 'border-bottom: 1px solid #F1F5F9;' : '' ?> transition: background 0.2s;" onmouseover="this.style.background='#F8FAFC';" onmouseout="this.style.background='transparent';">
                        <div style="position: relative;">
                            <div style="background: <?= $avatar_bg ?>; color: <?= $avatar_txt ?>; width: 40px; height: 40px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 1.1rem;"><?= $inicial ?></div>
                            <div style="position: absolute; bottom: 0; right: 0; width: 12px; height: 12px; background: <?= $dot ?>; border: 2px solid white; border-radius: 50%;"></div>
                        </div>
                        <div style="flex-grow: 1;">
                            <div style="font-weight: 600; color: #1E293B; line-height: 1.2; margin-bottom: 0.15rem;"><?= e($u['usuario_nombre'].' '.$u['usuario_apellido']) ?></div>
                            <div style="font-size: 0.75rem; color: #64748B;">@<?= e($u['usuario_usuario']) ?></div>
                        </div>
                        <div style="text-align: right;">
                            <div style="background: <?= $rol_bg ?>; color: <?= $rol_col ?>; font-size: 0.7rem; font-weight: 700; padding: 0.2rem 0.5rem; border-radius: 4px; display: inline-block; margin-bottom: 0.25rem;"><?= $rol_txt ?></div>
                            <div style="font-size: 0.75rem; color: #94A3B8;"><?= date('d/m/Y', strtotime($u['creado_en'])) ?></div>
                        </div>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- JS: refrescar usuarios recientes -->
<script>
function refrescarUsuariosRecientes() {
    var btn  = document.getElementById('btn-refrescar-usuarios');
    var icon = document.getElementById('icon-refresh-usr');
    var lista = document.getElementById('usuarios-recientes-lista');
    if (!lista) return;

    // Animación de carga
    if (icon) icon.style.animation = 'spin .6s linear infinite';
    if (btn)  btn.disabled = true;

    fetch('php/usuarios_recientes.php', { credentials: 'same-origin' })
        .then(function(r) {
            if (!r.ok) throw new Error('HTTP ' + r.status);
            return r.text();
        })
        .then(function(html) {
            lista.innerHTML = html;
        })
        .catch(function(err) {
            console.error('Error actualizando usuarios recientes:', err);
        })
        .finally(function() {
            if (icon) icon.style.animation = '';
            if (btn)  btn.disabled = false;
        });
}
// Estilo de animación
if (!document.getElementById('style-spin-usr')) {
    var s = document.createElement('style');
    s.id = 'style-spin-usr';
    s.textContent = '@keyframes spin { to { transform: rotate(360deg); } }';
    document.head.appendChild(s);
}
// Auto-refrescar cada 30 segundos
setInterval(refrescarUsuariosRecientes, 30000);
</script>

<?php
    $v_base_url = 'index.php?vista=inicio';
    if ($v_buscar !== '') $v_base_url .= '&v_buscar=' . urlencode($v_buscar);
?>
<div class="row g-4 mt-1">
    <div class="col-12">
        <div style="background: white; border-radius: 16px; overflow: hidden; height: 100%; box-shadow: 0 4px 20px rgba(0,0,0,0.05); border: 1px solid #E2E8F0;" id="fd-visitas-panel">
            <div style="background: #1A365D; color: #F5C400; padding: 1.25rem 1.5rem; font-weight: 800; font-family: var(--fuente-titulo); font-size: 1.1rem; display: flex; align-items: center; justify-content: space-between; text-transform: uppercase; letter-spacing: 0.5px; flex-wrap: wrap; gap: 1rem;">
                <div style="display: flex; align-items: center; gap: 0.75rem;">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" fill="currentColor" viewBox="0 0 16 16"><path d="M10.5 8a2.5 2.5 0 1 1-5 0 2.5 2.5 0 0 1 5 0"/><path d="M0 8s3-5.5 8-5.5S16 8 16 8s-3 5.5-8 5.5S0 8 0 8m8 3.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7"/></svg>
                    Accesos — Vendedores & Agregadores
                </div>
                <div style="display: flex; gap: 0.5rem; font-size: 0.75rem; text-transform: none; font-family: var(--fuente-base);">
                    <span style="background: rgba(255,255,255,0.1); color: white; padding: 0.35rem 0.75rem; border-radius: 99px; display: flex; align-items: center; gap: 0.35rem; font-weight: 600;">
                        <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" fill="currentColor" viewBox="0 0 16 16"><path d="M8 8a3 3 0 1 0 0-6 3 3 0 0 0 0 6m2-3a2 2 0 1 1-4 0 2 2 0 0 1 4 0m4 8c0 1-1 1-1 1H3s-1 0-1-1 1-4 6-4 6 3 6 4"/></svg>
                        <?= $visitas_clientes ?> accesos de vendedores
                    </span>
                    <span style="background: rgba(255,255,255,0.1); color: white; padding: 0.35rem 0.75rem; border-radius: 99px; display: flex; align-items: center; gap: 0.35rem; font-weight: 600;">
                        <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" fill="currentColor" viewBox="0 0 16 16"><path d="M15 14s1 0 1-1-1-4-5-4-5 3-5 4 1 1 1 1zm-7.978-1L7 12.996c.001-.264.167-1.03.76-1.72C8.312 10.629 9.282 10 11 10c1.717 0 2.687.63 3.24 1.276.593.69.758 1.457.76 1.72l-.008.002zM11 7a2 2 0 1 0 0-4 2 2 0 0 0 0 4m3-2a3 3 0 1 1-6 0 3 3 0 0 1 6 0M6.936 9.28a6 6 0 0 0-1.23-.247A7 7 0 0 0 5 9c-4 0-5 3-5 4q0 1 1 1h4.216A2.24 2.24 0 0 1 5 13c0-1.01.377-2.042 1.09-2.904.243-.294.526-.569.846-.816M4.92 10A5.5 5.5 0 0 0 4 13H1c0-.26.164-1.03.76-1.724.545-.636 1.492-1.256 3.16-1.275ZM1.5 5.5a3 3 0 1 1 6 0 3 3 0 0 1-6 0m3-2a2 2 0 1 0 0 4 2 2 0 0 0 0-4"/></svg>
                        <?= $visitas_agregadores ?> accesos de agregadores
                    </span>
                </div>
            </div>
            <div id="fd-visitas-contenido">
            <div class="fd-visit-search" style="border-bottom: 1px solid #E2E8F0; padding: 1.25rem 1.5rem; background: #F8FAFC;">
                <form method="get" action="index.php" class="fd-visit-search__form" id="form-buscar-visitas" style="display: flex; gap: 0.75rem; align-items: stretch; max-width: 500px;">
                    <input type="hidden" name="vista" value="inicio">
                    <div class="fd-visit-search__input-wrap" style="position: relative; flex-grow: 1;">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16" style="position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: #94A3B8;"><path d="M11.742 10.344a6.5 6.5 0 1 0-1.397 1.398h-.001q.044.06.098.115l3.85 3.85a1 1 0 0 0 1.415-1.414l-3.85-3.85a1 1 0 0 0-.115-.1zM12 6.5a5.5 5.5 0 1 1-11 0 5.5 5.5 0 0 1 11 0"/></svg>
                        <input type="text" name="v_buscar" id="input-buscar-visitas" placeholder="Buscar por nombre o usuario…" value="<?= e($v_buscar) ?>" autocomplete="off" style="width: 100%; height: 42px; padding: 0 2.5rem 0 2.5rem; border: 1px solid #CBD5E1; border-radius: 8px; font-size: 0.9rem; color: #1E293B; outline: none; transition: border-color 0.2s, box-shadow 0.2s;" onfocus="this.style.borderColor='#0284C7'; this.style.boxShadow='0 0 0 3px rgba(2, 132, 199, 0.1)';" onblur="this.style.borderColor='#CBD5E1'; this.style.boxShadow='none';">
                        <?php if ($v_buscar !== ''): ?>
                            <a href="index.php?vista=inicio" title="Limpiar búsqueda" style="position: absolute; right: 14px; top: 50%; transform: translateY(-50%); color: #94A3B8; text-decoration: none; transition: color 0.2s;" onmouseover="this.style.color='#EF4444';" onmouseout="this.style.color='#94A3B8';"><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16"><path d="M16 8A8 8 0 1 1 0 8a8 8 0 0 1 16 0M5.354 4.646a.5.5 0 1 0-.708.708L7.293 8l-2.647 2.646a.5.5 0 0 0 .708.708L8 8.707l2.646 2.647a.5.5 0 0 0 .708-.708L8.707 8l2.647-2.646a.5.5 0 0 0-.708-.708L8 7.293z"/></svg></a>
                        <?php endif; ?>
                    </div>
                    <button type="submit" style="background: #1A365D; color: #F5C400; border: none; border-radius: 8px; padding: 0 1.5rem; font-weight: 700; font-size: 0.9rem; cursor: pointer; transition: background 0.2s, transform 0.1s;" onmouseover="this.style.background='#0F172A';" onmouseout="this.style.background='#1A365D';" onmousedown="this.style.transform='scale(0.97)';" onmouseup="this.style.transform='scale(1)';">Buscar</button>
                </form>
                <div style="margin-top: 0.6rem; font-size: 0.8rem; color: #64748B; padding-left: 0.2rem;"><?= $v_total_reg ?> usuario<?= $v_total_reg !== 1 ? 's' : '' ?> encontrado<?= $v_total_reg !== 1 ? 's' : '' ?><?php if ($v_buscar !== ''): ?> para «<strong style="color: #1E293B;"><?= e($v_buscar) ?></strong>»<?php endif; ?></div>
            </div>
            <div style="padding: 0;">
                <?php if (empty($top_visitas)): ?>
                    <p class="text-center text-muted py-5 mb-0"><svg xmlns="http://www.w3.org/2000/svg" width="32" height="32" fill="currentColor" class="d-block mx-auto mb-3 opacity-25" viewBox="0 0 16 16"><path d="M10.5 8a2.5 2.5 0 1 1-5 0 2.5 2.5 0 0 1 5 0"/><path d="M0 8s3-5.5 8-5.5S16 8 16 8s-3 5.5-8 5.5S0 8 0 8m8 3.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7"/></svg><?= $v_buscar !== '' ? 'No se encontraron resultados para «' . e($v_buscar) . '».' : 'Ningún vendedor o agregador ha iniciado sesión aún.' ?></p>
                <?php else: ?>
                <div class="table-responsive">
                <table class="table mb-0" style="font-size: 0.85rem;">
                    <thead style="background: white; color: #64748B; font-size: 0.75rem; text-transform: uppercase;"><tr><th style="padding: 1rem 1.5rem; border-bottom: 1px solid #E2E8F0;">#</th><th style="padding: 1rem 1.5rem; border-bottom: 1px solid #E2E8F0;">Usuario</th><th style="padding: 1rem 1.5rem; border-bottom: 1px solid #E2E8F0;">Rol</th><th class="text-center" style="padding: 1rem 1.5rem; border-bottom: 1px solid #E2E8F0;">Total accesos</th><th style="padding: 1rem 1.5rem; border-bottom: 1px solid #E2E8F0;">Último acceso</th><th style="padding: 1rem 1.5rem; border-bottom: 1px solid #E2E8F0;">IP reciente</th></tr></thead>
                    <tbody>
                    <?php 
                    $avatar_colors = ['#5D87FF', '#F5C400', '#13DEB9', '#FA896B', '#8B5CF6', '#EC4899'];
                    foreach ($top_visitas as $i => $tv): 
                        $num_fila = $v_offset + $i + 1; 
                        if ($tv['rol_agregador']) { $r_txt = 'Agregador'; $r_bg = '#DCFCE7'; $r_col = '#15803D'; }
                        else                      { $r_txt = 'Vendedor'; $r_bg = '#F1F5F9'; $r_col = '#475569'; }
                        $bar_w = $top_visitas[0]['total_visitas'] > 0 ? round($tv['total_visitas'] / $top_visitas[0]['total_visitas'] * 100) : 0; 
                        $color_idx = abs(crc32($tv['usuario_nombre'])) % count($avatar_colors);
                        $avatar_bg = $avatar_colors[$color_idx];
                        $avatar_txt = ($avatar_bg == '#F5C400' || $avatar_bg == '#13DEB9') ? '#0F172A' : '#ffffff';
                    ?>
                    <tr style="transition: background 0.2s;" onmouseover="this.style.background='#F8FAFC';" onmouseout="this.style.background='transparent';">
                        <td style="padding: 1rem 1.5rem; border-bottom: 1px solid #E2E8F0; vertical-align: middle;"><span style="background: #F1F5F9; color: #475569; font-weight: 700; border-radius: 6px; padding: 0.15rem 0.4rem; font-size: 0.75rem;"><?= $num_fila ?></span></td>
                        <td style="padding: 1rem 1.5rem; border-bottom: 1px solid #E2E8F0; vertical-align: middle;"><div class="d-flex align-items-center gap-3"><div style="background: <?= $avatar_bg ?>; color: <?= $avatar_txt ?>; width: 36px; height: 36px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-weight: 700; font-size: 0.9rem; flex-shrink: 0;"><?= strtoupper(substr($tv['usuario_nombre'], 0, 1)) ?></div><div><div style="font-weight:600; color: #1E293B; margin-bottom: 0.1rem;"><?= e($tv['usuario_nombre'].' '.$tv['usuario_apellido']) ?></div><div style="font-size:.75rem; color:#64748B;">@<?= e($tv['usuario_usuario']) ?></div></div></div></td>
                        <td style="padding: 1rem 1.5rem; border-bottom: 1px solid #E2E8F0; vertical-align: middle;"><span style="background: <?= $r_bg ?>; color: <?= $r_col ?>; font-size: 0.7rem; font-weight: 700; padding: 0.2rem 0.5rem; border-radius: 4px; display: inline-block;"><?= $r_txt ?></span></td>
                        <td class="text-center" style="padding: 1rem 1.5rem; border-bottom: 1px solid #E2E8F0; vertical-align: middle;"><div class="d-flex align-items-center gap-2 justify-content-end"><div class="progress flex-grow-1" style="height:6px; border-radius:9999px; background: #E2E8F0;"><div class="progress-bar <?= $tv['rol_agregador'] ? 'bg-success' : 'bg-primary' ?>" style="width:<?= $bar_w ?>%; border-radius:9999px;"></div></div><strong style="font-size:0.9rem; min-width:28px; text-align:right; color: #0F172A;"><?= $tv['total_visitas'] ?></strong></div></td>
                        <td style="font-size:0.8rem; color:#64748B; padding: 1rem 1.5rem; border-bottom: 1px solid #E2E8F0; vertical-align: middle;"><?= $tv['ultima_visita'] ? date('d/m/Y H:i', strtotime($tv['ultima_visita'])) : '<span style="opacity:.4">—</span>' ?></td>
                        <td style="font-size:0.75rem; color:#94A3B8; font-family:monospace; padding: 1rem 1.5rem; border-bottom: 1px solid #E2E8F0; vertical-align: middle;"><?= $tv['visita_ip'] ? e($tv['visita_ip']) : '<span style="opacity:.4">—</span>' ?></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
                <?php if ($v_total_pags > 1): ?>
                <div style="padding: 1rem 1.5rem; border-top: 1px solid #E2E8F0; background: #F8FAFC; display: flex; align-items: center; justify-content: space-between; border-radius: 0 0 16px 16px;">
                    <div style="font-size: 0.85rem; color: #64748B;">
                        Mostrando página <span style="font-weight: 700; color: #1E293B;"><?= $v_pagina ?></span> de <span style="font-weight: 700; color: #1E293B;"><?= $v_total_pags ?></span>
                    </div>
                    <nav style="display: flex; gap: 0.35rem;">
                        <?php 
                        $btn_style = "display: flex; align-items: center; justify-content: center; width: 34px; height: 34px; border-radius: 8px; border: 1px solid #CBD5E1; background: white; color: #475569; text-decoration: none; font-size: 0.85rem; font-weight: 600; transition: all 0.2s;";
                        $btn_hover = "onmouseover=\"this.style.borderColor='#94A3B8'; this.style.color='#1E293B';\" onmouseout=\"this.style.borderColor='#CBD5E1'; this.style.color='#475569';\"";
                        $btn_active_style = "display: flex; align-items: center; justify-content: center; width: 34px; height: 34px; border-radius: 8px; border: 1px solid #1A365D; background: #1A365D; color: white; text-decoration: none; font-size: 0.85rem; font-weight: 700; box-shadow: 0 2px 4px rgba(26, 54, 93, 0.2);";
                        ?>
                        <?php if ($v_pagina > 1): ?>
                            <a href="<?= $v_base_url ?>&v_pag=1" class="fd-visit-pager__btn" title="Primera" style="<?= $btn_style ?>" <?= $btn_hover ?>><svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="currentColor" viewBox="0 0 16 16"><path fill-rule="evenodd" d="M8.354 1.646a.5.5 0 0 1 0 .708L2.707 8l5.647 5.646a.5.5 0 0 1-.708.708l-6-6a.5.5 0 0 1 0-.708l6-6a.5.5 0 0 1 .708 0"/><path fill-rule="evenodd" d="M12.354 1.646a.5.5 0 0 1 0 .708L6.707 8l5.647 5.646a.5.5 0 0 1-.708.708l-6-6a.5.5 0 0 1 0-.708l6-6a.5.5 0 0 1 .708 0"/></svg></a>
                            <a href="<?= $v_base_url ?>&v_pag=<?= $v_pagina - 1 ?>" class="fd-visit-pager__btn" title="Anterior" style="<?= $btn_style ?>" <?= $btn_hover ?>><svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="currentColor" viewBox="0 0 16 16"><path fill-rule="evenodd" d="M11.354 1.646a.5.5 0 0 1 0 .708L5.707 8l5.647 5.646a.5.5 0 0 1-.708.708l-6-6a.5.5 0 0 1 0-.708l6-6a.5.5 0 0 1 .708 0"/></svg></a>
                        <?php endif; ?>
                        
                        <?php $rango = 2; $inicio_pag = max(1, $v_pagina - $rango); $fin_pag = min($v_total_pags, $v_pagina + $rango); for ($p = $inicio_pag; $p <= $fin_pag; $p++): ?>
                            <a href="<?= $v_base_url ?>&v_pag=<?= $p ?>" class="fd-visit-pager__btn <?= $p === $v_pagina ? 'active' : '' ?>" style="<?= $p === $v_pagina ? $btn_active_style : $btn_style ?>" <?= $p === $v_pagina ? '' : $btn_hover ?>><?= $p ?></a>
                        <?php endfor; ?>
                        
                        <?php if ($v_pagina < $v_total_pags): ?>
                            <a href="<?= $v_base_url ?>&v_pag=<?= $v_pagina + 1 ?>" class="fd-visit-pager__btn" title="Siguiente" style="<?= $btn_style ?>" <?= $btn_hover ?>><svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="currentColor" viewBox="0 0 16 16"><path fill-rule="evenodd" d="M4.646 1.646a.5.5 0 0 1 .708 0l6 6a.5.5 0 0 1 0 .708l-6 6a.5.5 0 0 1-.708-.708L10.293 8 4.646 2.354a.5.5 0 0 1 0-.708"/></svg></a>
                            <a href="<?= $v_base_url ?>&v_pag=<?= $v_total_pags ?>" class="fd-visit-pager__btn" title="Última" style="<?= $btn_style ?>" <?= $btn_hover ?>><svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="currentColor" viewBox="0 0 16 16"><path fill-rule="evenodd" d="M3.646 1.646a.5.5 0 0 1 .708 0l6 6a.5.5 0 0 1 0 .708l-6 6a.5.5 0 0 1-.708-.708L9.293 8 3.646 2.354a.5.5 0 0 1 0-.708"/><path fill-rule="evenodd" d="M7.646 1.646a.5.5 0 0 1 .708 0l6 6a.5.5 0 0 1 0 .708l-6 6a.5.5 0 0 1-.708-.708L13.293 8 7.646 2.354a.5.5 0 0 1 0-.708"/></svg></a>
                        <?php endif; ?>
                    </nav>
                </div>
                <?php endif; ?>
                <?php endif; ?>
            </div>
            </div>
        </div>
    </div>
</div>
<script>
(function(){
    const panel = document.getElementById('fd-visitas-panel');
    if (!panel) return;
    function cargarVisitas(url) {
        const contenedor = document.getElementById('fd-visitas-contenido');
        if (!contenedor) return;
        contenedor.style.opacity = '.45'; contenedor.style.pointerEvents = 'none'; contenedor.style.transition = 'opacity .2s';
        fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } }).then(r => r.text()).then(html => {
            const doc = new DOMParser().parseFromString(html, 'text/html');
            const nuevo = doc.getElementById('fd-visitas-contenido');
            if (nuevo) { contenedor.innerHTML = nuevo.innerHTML; enlazarEventos(); }
            contenedor.style.opacity = '1'; contenedor.style.pointerEvents = '';
        }).catch(() => { contenedor.style.opacity = '1'; contenedor.style.pointerEvents = ''; });
        history.replaceState(null, '', url);
    }
    function enlazarEventos() {
        const form = document.getElementById('form-buscar-visitas');
        if (form) form.addEventListener('submit', function(e) { e.preventDefault(); const datos = new FormData(form); const params = new URLSearchParams(datos).toString(); cargarVisitas('index.php?' + params); });
        const clear = panel.querySelector('.fd-visit-search__clear');
        if (clear) clear.addEventListener('click', function(e) { e.preventDefault(); cargarVisitas('index.php?vista=inicio'); });
        panel.querySelectorAll('.fd-visit-pager__btn').forEach(function(btn) { btn.addEventListener('click', function(e) { e.preventDefault(); cargarVisitas(btn.getAttribute('href')); }); });
    }
    enlazarEventos();
})();
</script>

<?php /* ╔══════════════════════════════════════════════════════╗
         ║              VISTA AGREGADOR                        ║
         ╚══════════════════════════════════════════════════════╝ */
elseif ($es_agregador): ?>

<!-- NOTIFICACIONES DE SOLICITUDES DE STOCK PENDIENTES (para agregador) -->
<?php
$solicitudes_pendientes_agg = [];
$total_solicitudes_agg = 0;
try {
    $pdo_sol = obtenerConexion();
    $stmt_sol = $pdo_sol->query(
        "SELECT ss.solicitud_id, ss.cantidad_solicitada, ss.comentario, ss.creado_en,
                p.producto_nombre, u.usuario_nombre, u.usuario_apellido
         FROM solicitudes_stock ss
         JOIN producto p ON p.producto_id = ss.producto_id
         JOIN usuario u ON u.usuario_id = ss.usuario_id
         WHERE ss.estado = 'pendiente'
         ORDER BY ss.creado_en DESC
         LIMIT 20"
    );
    $solicitudes_pendientes_agg = $stmt_sol->fetchAll();
    $total_solicitudes_agg = count($solicitudes_pendientes_agg);
} catch (Exception $e) {
    $solicitudes_pendientes_agg = [];
}
?>
<?php if ($total_solicitudes_agg > 0): ?>
<div class="fd-stock-alerts mb-4" style="background:var(--fondo-tarjeta);border-radius:var(--borde-radio-lg);border:2px solid #8B5CF6;box-shadow:0 3px 0 #8B5CF6,0 6px 16px rgba(139,92,246,.08);overflow:hidden">
    <div style="background:linear-gradient(135deg,#8B5CF6 0%,#6D28D9 100%);padding:.65rem 1rem;display:flex;align-items:center;gap:.6rem">
        <span style="font-size:1.2rem">📝</span>
        <span style="font-family:var(--fuente-titulo);font-size:.85rem;font-weight:800;color:#fff">
            <?= $total_solicitudes_agg ?> solicitud<?= $total_solicitudes_agg !== 1 ? 'es' : '' ?> de stock pendiente<?= $total_solicitudes_agg !== 1 ? 's' : '' ?>
        </span>
        <button onclick="this.closest('.fd-stock-alerts').remove()" style="margin-left:auto;background:rgba(255,255,255,.2);border:none;color:#fff;width:26px;height:26px;border-radius:50%;cursor:pointer;font-size:.8rem;line-height:1">×</button>
    </div>
    <div style="padding:.6rem 1rem;max-height:250px;overflow-y:auto">
        <?php foreach ($solicitudes_pendientes_agg as $sol): ?>
            <div style="display:flex;align-items:flex-start;gap:.5rem;padding:.35rem 0;border-bottom:1px solid rgba(0,0,0,.04)">
                <div style="font-size:.72rem;color:#6D28D9;font-weight:700;background:#F5F3FF;padding:2px 8px;border-radius:4px;white-space:nowrap;margin-top:2px">
                    <?= e($sol['producto_nombre']) ?>
                </div>
                <div style="font-size:.72rem;flex:1">
                    <strong><?= e($sol['usuario_nombre'].' '.$sol['usuario_apellido']) ?></strong>
                    solicitó <strong><?= (int)$sol['cantidad_solicitada'] ?> uds.</strong>
                    <?= $sol['comentario'] ? '<br>"'.e($sol['comentario']).'"' : '' ?>
                </div>
                <div style="font-size:.65rem;color:var(--texto-placeholder);white-space:nowrap">
                    <?= date('d/m H:i', strtotime($sol['creado_en'])) ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<div class="d-none d-lg-block">
<!-- HERO AGREGADOR -->
<div class="fd-hero fd-hero--verde mb-5">
    <div class="fd-hero__bg fd-hero__bg--verde"></div>
    <div class="fd-hero__content">
        <div class="d-flex align-items-center gap-4 flex-wrap">
            <div class="fd-hero__avatar fd-hero__avatar--verde"><?= strtoupper(substr(explode(' ',$nombre_usuario)[0],0,1)) ?></div>
            <div>
                <div class="fd-hero__saludo">Panel de operaciones · Farmacia</div>
                <h1 class="fd-hero__titulo">¡Hola, <?= e(explode(' ',$nombre_usuario)[0]) ?>! 🛠️</h1>
                <div class="d-flex align-items-center gap-2 mt-2 flex-wrap">
                    <span class="badge fd-hero__badge-rol fd-hero__badge-rol--verde">
                        <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" fill="currentColor" class="me-1" viewBox="0 0 16 16"><path d="M8 8a3 3 0 1 0 0-6 3 3 0 0 0 0 6m2-3a2 2 0 1 1-4 0 2 2 0 0 1 4 0m4 8c0 1-1 1-1 1H3s-1 0-1-1 1-4 6-4 6 3 6 4"/></svg>
                        Operador
                    </span>
                    <span class="fd-hero__time"><?= $fecha_es ?></span>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- MÓDULOS OPERATIVOS -->
<div class="row g-4 mb-4">
    <div class="col-12">
        <div class="fd-panel">
            <div class="fd-panel__header fd-panel__header--verde">
                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" class="me-2" viewBox="0 0 16 16"><path d="M8.354 1.146a.5.5 0 0 0-.708 0l-6 6A.5.5 0 0 0 1.5 7.5v7a.5.5 0 0 0 .5.5h4.5a.5.5 0 0 0 .5-.5v-4h2v4a.5.5 0 0 0 .5.5H14a.5.5 0 0 0 .5-.5v-7a.5.5 0 0 0-.146-.354z"/></svg>
                Módulos disponibles
            </div>
            <div class="fd-panel__body">
                <div class="row g-3">
                    <div class="col-6 col-md-3">
                        <a href="index.php?vista=productos" class="fd-module fd-module--azul">
                            <div class="fd-module__icon"><svg xmlns="http://www.w3.org/2000/svg" width="26" height="26" fill="currentColor" viewBox="0 0 16 16"><path d="M0 2.5A.5.5 0 0 1 .5 2H2a.5.5 0 0 1 .485.379L2.89 4H14.5a.5.5 0 0 1 .485.621l-1.5 6A.5.5 0 0 1 13 11H4a.5.5 0 0 1-.485-.379L1.61 3H.5a.5.5 0 0 1-.5-.5"/></svg></div>
                            <div class="fd-module__name">Productos</div>
                            <div class="fd-module__desc">Catálogo de medicamentos</div>
                            <div class="fd-module__arrow">→</div>
                        </a>
                    </div>
                    <div class="col-6 col-md-3">
                        <a href="index.php?vista=asignaciones" class="fd-module fd-module--verde">
                            <div class="fd-module__icon"><svg xmlns="http://www.w3.org/2000/svg" width="26" height="26" fill="currentColor" viewBox="0 0 16 16"><path d="M0 1.5A.5.5 0 0 1 .5 1H2a.5.5 0 0 1 .485.379L2.89 3H14.5a.5.5 0 0 1 .485.621l-1.5 6A.5.5 0 0 1 13 10H4a.5.5 0 0 1-.485-.379"/></svg></div>
                            <div class="fd-module__name">Inventario</div>
                            <div class="fd-module__desc">Control de stock</div>
                            <div class="fd-module__arrow">→</div>
                        </a>
                    </div>
                    <div class="col-6 col-md-3">
                        <a href="index.php?vista=ventas_listado" class="fd-module fd-module--amarillo">
                            <div class="fd-module__icon"><svg xmlns="http://www.w3.org/2000/svg" width="26" height="26" fill="currentColor" viewBox="0 0 16 16"><path d="M0 4a2 2 0 0 1 2-2h12a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2z"/></svg></div>
                            <div class="fd-module__name">Ventas</div>
                            <div class="fd-module__desc">Historial de ventas</div>
                            <div class="fd-module__arrow">→</div>
                        </a>
                    </div>
                    <!-- v5: nuevo módulo -->
                    <div class="col-6 col-md-3">
                        <a href="index.php?vista=categorias" class="fd-module fd-module--azul">
                            <div class="fd-module__icon"><svg xmlns="http://www.w3.org/2000/svg" width="26" height="26" fill="currentColor" viewBox="0 0 16 16"><path d="M2 2a1 1 0 0 1 1-1h4.586a1 1 0 0 1 .707.293l7 7a1 1 0 0 1 0 1.414l-4.586 4.586a1 1 0 0 1-1.414 0l-7-7A1 1 0 0 1 2 6.586zm3.5 4a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3"/></svg></div>
                            <div class="fd-module__name">Categorías</div>
                            <div class="fd-module__desc">Clasificación de productos</div>
                            <div class="fd-module__arrow">→</div>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="fd-info-banner fd-info-banner--verde">
    <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" fill="currentColor" class="flex-shrink-0" viewBox="0 0 16 16"><path d="M8 16A8 8 0 1 0 8 0a8 8 0 0 0 0 16m.93-9.412-1 4.705c-.07.34.029.533.304.533.194 0 .487-.07.686-.246l-.088.416c-.287.346-.92.598-1.465.598-.703 0-1.002-.422-.808-1.319l.738-3.468c.064-.293.006-.399-.287-.47l-.451-.081.082-.381 2.29-.287zM8 5.5a1 1 0 1 1 0-2 1 1 0 0 1 0 2"/></svg>
    <div><strong>Modo Agregador:</strong> Tienes permisos para agregar y editar registros en los módulos operativos.</div>
</div>
</div><!-- cierra d-none d-lg-block -->

<?php /* ╔══════════════════════════════════════════════════════╗
         ║              VISTA VENDEDOR                         ║
         ╚══════════════════════════════════════════════════════╝ */
else: ?>

<!-- HERO VENDEDOR -->
<div class="fd-hero fd-hero--cliente mb-5">
    <div class="fd-hero__bg fd-hero__bg--cliente"></div>
    <div class="fd-hero__content">
        <div class="d-flex align-items-center gap-4 flex-wrap">
            <div class="fd-hero__avatar fd-hero__avatar--cliente"><?= strtoupper(substr(explode(' ',$nombre_usuario)[0],0,1)) ?></div>
            <div>
                <div class="fd-hero__saludo">Punto de venta · Farmacia</div>
                <h1 class="fd-hero__titulo">¡Hola, <?= e(explode(' ',$nombre_usuario)[0]) ?>! 💊</h1>
                <p class="fd-hero__desc">Agrega medicamentos al carrito y cobra en caja. Tus ventas quedan registradas a tu nombre.</p>
            </div>
        </div>
    </div>
</div>

<div class="row g-4 mb-4">
    <div class="col-12">
        <div class="fd-panel h-100">
            <div class="fd-panel__header fd-panel__header--amarillo">
                <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" fill="currentColor" class="me-2" viewBox="0 0 16 16"><path d="M0 2.5A.5.5 0 0 1 .5 2H2a.5.5 0 0 1 .485.379L2.89 4H14.5a.5.5 0 0 1 .485.621l-1.5 6A.5.5 0 0 1 13 11H4a.5.5 0 0 1-.485-.379L1.61 3H.5a.5.5 0 0 1-.5-.5"/></svg>
                Tu actividad de venta
            </div>
            <div class="fd-panel__body">
                <div class="row g-3">
                    <div class="col-sm-6 col-md-4">
                        <a href="index.php?vista=productos" class="fd-service-card text-decoration-none" style="cursor:pointer;display:flex;position:relative">
                            <div class="fd-service-card__icon">💊</div>
                            <div class="fd-service-card__body">
                                <div class="fd-service-card__title">Productos</div>
                                <div class="fd-service-card__desc">Para armar la venta</div>
                            </div>
                            <span style="position:absolute;bottom:.5rem;right:.75rem;font-size:.85rem;color:var(--fd-azul);opacity:.5">→</span>
                        </a>
                    </div>
                    <div class="col-sm-6 col-md-4">
                        <a href="index.php?vista=carrito" class="fd-service-card text-decoration-none" style="cursor:pointer;display:flex;position:relative">
                            <div class="fd-service-card__icon">🛒</div>
                            <div class="fd-service-card__body">
                                <div class="fd-service-card__title">Carrito</div>
                                <div class="fd-service-card__desc">Venta en curso</div>
                            </div>
                            <span style="position:absolute;bottom:.5rem;right:.75rem;font-size:.85rem;color:var(--fd-azul);opacity:.5">→</span>
                        </a>
                    </div>
                    <div class="col-sm-6 col-md-4">
                        <a href="index.php?vista=ventas_listado" class="fd-service-card fd-service-card--verde text-decoration-none" style="cursor:pointer;display:flex;position:relative">
                            <div class="fd-service-card__icon">📦</div>
                            <div class="fd-service-card__body">
                                <div class="fd-service-card__title">Mis ventas</div>
                                <div class="fd-service-card__desc">Historial de lo que cobraste</div>
                            </div>
                            <span style="position:absolute;bottom:.5rem;right:.75rem;font-size:.85rem;color:#15803D;opacity:.5">→</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="fd-info-banner fd-info-banner--amarillo">
    <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" fill="currentColor" class="flex-shrink-0" viewBox="0 0 16 16"><path d="M8 16A8 8 0 1 0 8 0a8 8 0 0 0 0 16m.93-9.412-1 4.705c-.07.34.029.533.304.533.194 0 .487-.07.686-.246l-.088.416c-.287.346-.92.598-1.465.598-.703 0-1.002-.422-.808-1.319l.738-3.468c-.064-.293-.006-.399-.287-.47l-.451-.081.082-.381 2.29-.287zM8 5.5a1 1 0 1 1 0-2 1 1 0 0 1 0 2"/></svg>
    <div><strong>Modo vendedor:</strong> selecciona los medicamentos, cobra en «Carrito › Pagar» y entrega el ticket. Si algo no tiene stock en el estante, avisa al administrador para que lo traslade del almacén.</div>
</div>

<?php endif; ?><!-- cierra if $es_admin / elseif $es_agregador / else -->

<?php if (!$es_admin):
    // v15: el móvil solo muestra medicamentos activos (antes sacaba también
    // los desactivados y los dados de baja automáticamente).
    $stmt_mob = obtenerConexion()->query("SELECT producto_id, producto_nombre, producto_precio, producto_foto
                                            FROM producto WHERE producto_activo = 1
                                           ORDER BY producto_id DESC LIMIT 4");
    $mob_prods = $stmt_mob ? $stmt_mob->fetchAll() : [];
?>
<div class="d-block d-lg-none fd-mobile-app">
    <div class="fd-mobile-header">
        <div class="fd-mobile-location"><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="var(--fd-azul)" viewBox="0 0 16 16"><path d="M8 16s6-5.686 6-10A6 6 0 0 0 2 6c0 4.314 6 10 6 10zm0-7a3 3 0 1 1 0-6 3 3 0 0 1 0 6z"/></svg> Edificio Mirador, Avenida Este ... <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" fill="currentColor" viewBox="0 0 16 16"><path fill-rule="evenodd" d="M1.646 4.646a.5.5 0 0 1 .708 0L8 10.293l5.646-5.647a.5.5 0 0 1 .708.708l-6 6a.5.5 0 0 1-.708 0l-6-6a.5.5 0 0 1 0-.708z"/></svg></div>
        <div class="d-flex gap-2 align-items-center"><div style="width:28px;height:28px;background:#e2e8f0;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:.8rem;font-weight:bold;color:var(--fd-azul)"><?= strtoupper(substr(explode(' ',$nombre_usuario)[0],0,1)) ?></div></div>
    </div>
    <div class="fd-mobile-search-wrapper"><div class="fd-mobile-search"><svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16"><path d="M11.742 10.344a6.5 6.5 0 1 0-1.397 1.398h-.001c.03.04.062.078.098.115l3.85 3.85a1 1 0 0 0 1.415-1.414l-3.85-3.85a1.007 1.007 0 0 0-.115-.1zM12 6.5a5.5 5.5 0 1 1-11 0 5.5 5.5 0 0 1 11 0z"/></svg><input type="text" placeholder="Busca en Farmacia"></div></div>
    <div class="fd-mobile-pill-scroll">
        <div class="fd-mobile-pill"><svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="currentColor" viewBox="0 0 16 16"><path d="M8 15s-6-5.686-6-10A6 6 0 0 1 8 1a6 6 0 0 1 6 4.5"/></svg> Cerca de ti</div>
        <div class="fd-mobile-pill fd-mobile-pill--active">💊 Medicamentos</div>
        <div class="fd-mobile-pill">✨ Ofertas</div>
        <div class="fd-mobile-pill">💧 Cuidado personal</div>
    </div>
    <div class="fd-mobile-grid">
        <?php if (!empty($mob_prods)): foreach ($mob_prods as $mp): ?>
        <a href="index.php?vista=productos&q=<?= e(urlencode($mp['producto_nombre'])) ?>" class="fd-mobile-card">
            <div class="fd-mobile-card__img"><?php if (!empty($mp['producto_foto'])): ?><img src="<?= e(UPLOAD_URL . $mp['producto_foto']) ?>" alt=""><?php else: ?><div class="fd-mobile-card__img-placeholder"><i class="fas fa-pills"></i></div><?php endif; ?></div>
            <div class="fd-mobile-card__body">
                <div class="fd-mobile-card__name"><?= e($mp['producto_nombre']) ?></div>
                <div class="fd-mobile-card__price"><?= moneda($mp['producto_precio']) ?></div>
            </div>
        </a>
        <?php endforeach; endif; ?>
    </div>
</div>
<?php endif; ?><!-- cierra if !$es_admin (mobile) -->
