<?php
/**
 * php/usuarios_recientes.php
 * Endpoint AJAX — devuelve el HTML de la lista "Usuarios recientes"
 * Solo accesible para administradores.
 */
require_once __DIR__ . '/../config/helpers.php';

$u = usuario_actual();
if (!($u['admin'] ?? false)) {
    http_response_code(403);
    echo '<p class="text-center text-muted py-4 m-0">Sin permisos.</p>';
    exit;
}

$ultimos = [];
try {
    $pdo = obtenerConexion();
    $ultimos = $pdo->query(
        "SELECT u.usuario_nombre, u.usuario_apellido, u.usuario_usuario,
                u.usuario_activo, u.creado_en,
                r.rol_administrador, r.rol_agregador
         FROM usuario u JOIN roles r ON u.rol_id = r.rol_id
         ORDER BY u.usuario_id DESC LIMIT 5"
    )->fetchAll();
} catch (Exception $e) {
    error_log('usuarios_recientes AJAX: ' . $e->getMessage());
}

$avatar_colors = ['#5D87FF', '#F5C400', '#13DEB9', '#FA896B', '#8B5CF6', '#EC4899'];

if (empty($ultimos)):
    echo '<p class="text-center text-muted py-4 m-0">No hay usuarios registrados.</p>';
else:
    ?>
    <ul style="list-style:none;padding:0;margin:0;">
        <?php foreach ($ultimos as $idx => $u):
            $inicial = strtoupper(substr($u['usuario_nombre'], 0, 1));
            if ($u['rol_administrador']) {
                $rol_txt = 'Admin';
                $rol_bg = '#FEF3C7';
                $rol_col = '#B45309';
            } elseif ($u['rol_agregador']) {
                $rol_txt = 'Agregador';
                $rol_bg = '#DCFCE7';
                $rol_col = '#15803D';
            } else {
                $rol_txt = 'Vendedor';
                $rol_bg = '#F1F5F9';
                $rol_col = '#475569';
            }
            $dot = $u['usuario_activo'] ? '#10B981' : '#EF4444';
            $color_idx = abs(crc32($u['usuario_nombre'])) % count($avatar_colors);
            $avatar_bg = $avatar_colors[$color_idx];
            $avatar_txt = ($avatar_bg === '#F5C400' || $avatar_bg === '#13DEB9') ? '#0F172A' : '#ffffff';
            $is_last = ($idx === count($ultimos) - 1);
            ?>
            <li style="display:flex;align-items:center;gap:1rem;padding:1rem 1.5rem;<?= !$is_last ? 'border-bottom:1px solid #F1F5F9;' : '' ?>transition:background .2s;"
                onmouseover="this.style.background='#F8FAFC';" onmouseout="this.style.background='transparent';">
                <div style="position:relative;">
                    <div
                        style="background:<?= $avatar_bg ?>;color:<?= $avatar_txt ?>;width:40px;height:40px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-weight:700;font-size:1.1rem;">
                        <?= $inicial ?></div>
                    <div
                        style="position:absolute;bottom:0;right:0;width:12px;height:12px;background:<?= $dot ?>;border:2px solid white;border-radius:50%;">
                    </div>
                </div>
                <div style="flex-grow:1;">
                    <div style="font-weight:600;color:#1E293B;line-height:1.2;margin-bottom:.15rem;">
                        <?= e($u['usuario_nombre'] . ' ' . $u['usuario_apellido']) ?></div>
                    <div style="font-size:.75rem;color:#64748B;">@<?= e($u['usuario_usuario']) ?></div>
                </div>
                <div style="text-align:right;">
                    <div
                        style="background:<?= $rol_bg ?>;color:<?= $rol_col ?>;font-size:.7rem;font-weight:700;padding:.2rem .5rem;border-radius:4px;display:inline-block;margin-bottom:.25rem;">
                        <?= $rol_txt ?></div>
                    <div style="font-size:.75rem;color:#94A3B8;"><?= date('d/m/Y', strtotime($u['creado_en'])) ?></div>
                </div>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>