<?php
/**
 * vistas/auditoria.php  (v16)
 * Bitácora de auditoría: constancia de lo que hace cada usuario en el
 * sistema (quién, qué, cuándo, desde dónde y con qué resultado).
 * Solo administradores (index.php ya lo exige; se vuelve a comprobar
 * aquí por si la vista se cargara por otro camino).
 *
 * Filtros (GET): modulo, accion, resultado, usuario_id, texto,
 *                desde, hasta
 * El botón "Exportar PDF" abre php/auditoria_pdf.php con los mismos
 * parámetros, de modo que el PDF contiene exactamente lo filtrado.
 */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/auth.php';

exigir_login();
if (!puede_gestionar_usuarios()) {
    flash('danger', 'Solo un administrador puede ver la bitácora de auditoría.');
    redirigir('index.php?vista=inicio');
}

$fecha_ok = fn($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : '';

// ── Filtros (mismos nombres que usa aud_filtros_sql) ────────
$f_modulo    = (string) ($_GET['modulo'] ?? '');
$f_accion    = (string) ($_GET['accion'] ?? '');
$f_resultado = (string) ($_GET['resultado'] ?? '');
$f_usuario   = isset($_GET['usuario_id']) && ctype_digit((string) $_GET['usuario_id']) ? (int) $_GET['usuario_id'] : 0;
$f_texto     = trim(limpiar((string) ($_GET['texto'] ?? '')));
$f_desde     = $fecha_ok($_GET['desde'] ?? '');
$f_hasta     = $fecha_ok($_GET['hasta'] ?? '');
// Si el rango viene invertido se corrige en lugar de devolver vacío
if ($f_desde !== '' && $f_hasta !== '' && $f_desde > $f_hasta) {
    [$f_desde, $f_hasta] = [$f_hasta, $f_desde];
}

$filtros = [
    'modulo'     => $f_modulo,
    'accion'     => $f_accion,
    'resultado'  => $f_resultado,
    'usuario_id' => $f_usuario,
    'texto'      => $f_texto,
    'desde'      => $f_desde,
    'hasta'      => $f_hasta,
];

// ── Paginación ──────────────────────────────────────────────
$pagina  = max(1, (int) ($_GET['pagina'] ?? 1));
$por_pag = 50;
$total   = aud_total($filtros);
$paginas = max(1, (int) ceil($total / $por_pag));
if ($pagina > $paginas) {
    $pagina = $paginas;
}
$filas             = aud_consulta($filtros, $por_pag, ($pagina - 1) * $por_pag);
$usuarios_bitacora = aud_usuarios_bitacora();

// Cadena de consulta que conserva los filtros (paginación y PDF)
$query_filtros = array_filter([
    'vista'      => 'auditoria',
    'modulo'     => $f_modulo,
    'accion'     => $f_accion,
    'resultado'  => $f_resultado,
    'usuario_id' => $f_usuario ?: '',
    'texto'      => $f_texto,
    'desde'      => $f_desde,
    'hasta'      => $f_hasta,
], fn($v) => $v !== '' && $v !== null);
$query_pdf = http_build_query(array_diff_key($query_filtros, ['vista' => '']));

$badge_resultado = [
    'exito' => 'success',
    'aviso' => 'warning',
    'error' => 'danger',
];
?>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
    <div>
        <h1 class="h4 mb-1"><i class="fas fa-clipboard-list me-2"></i>Bitácora de auditoría</h1>
        <p class="text-muted mb-0 small">
            Cada acción registrada deja constancia de quién la hizo, cuándo, desde dónde y con qué resultado.
        </p>
    </div>
    <a href="php/auditoria_pdf.php<?= $query_pdf !== '' ? '?' . e($query_pdf) : '' ?>"
       class="btn btn-outline-danger" target="_blank" rel="noopener">
        <i class="fas fa-file-pdf me-1"></i> Exportar PDF
    </a>
</div>

<!-- Filtros -->
<div class="card shadow-sm border-0 mb-3">
    <div class="card-body">
        <form method="GET" action="index.php" class="row g-2 align-items-end">
            <input type="hidden" name="vista" value="auditoria">
            <div class="col-12 col-md-3">
                <label class="form-label small text-muted mb-1">Buscar</label>
                <input type="text" name="texto" class="form-control" value="<?= e($f_texto) ?>"
                       placeholder="Descripción, usuario o detalle">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted mb-1">Módulo</label>
                <select name="modulo" class="form-select">
                    <option value="">Todos</option>
                    <?php foreach (aud_modulos() as $clave => $etiqueta): ?>
                    <option value="<?= e($clave) ?>" <?= $f_modulo === $clave ? 'selected' : '' ?>><?= e($etiqueta) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted mb-1">Acción</label>
                <select name="accion" class="form-select">
                    <option value="">Todas</option>
                    <?php foreach (aud_acciones() as $clave => $etiqueta): ?>
                    <option value="<?= e($clave) ?>" <?= $f_accion === $clave ? 'selected' : '' ?>><?= e($etiqueta) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted mb-1">Resultado</label>
                <select name="resultado" class="form-select">
                    <option value="">Todos</option>
                    <?php foreach (['exito' => 'Realizado', 'aviso' => 'Aviso', 'error' => 'Falló'] as $clave => $etiqueta): ?>
                    <option value="<?= e($clave) ?>" <?= $f_resultado === $clave ? 'selected' : '' ?>><?= e($etiqueta) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small text-muted mb-1">Usuario</label>
                <select name="usuario_id" class="form-select">
                    <option value="">Todos</option>
                    <?php foreach ($usuarios_bitacora as $ub): ?>
                    <option value="<?= (int) $ub['usuario_id'] ?>" <?= $f_usuario === (int) $ub['usuario_id'] ? 'selected' : '' ?>>
                        <?= e($ub['nombre']) ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-6 col-md-1">
                <label class="form-label small text-muted mb-1">Desde</label>
                <input type="date" name="desde" class="form-control" value="<?= e($f_desde) ?>">
            </div>
            <div class="col-6 col-md-1">
                <label class="form-label small text-muted mb-1">Hasta</label>
                <input type="date" name="hasta" class="form-control" value="<?= e($f_hasta) ?>">
            </div>
            <div class="col-12 col-md-1 d-flex gap-1">
                <button type="submit" class="btn btn-primary w-100" title="Filtrar">
                    <i class="fas fa-filter"></i>
                </button>
                <a href="index.php?vista=auditoria" class="btn btn-outline-secondary" title="Limpiar filtros">
                    <i class="fas fa-eraser"></i>
                </a>
            </div>
        </form>
    </div>
</div>

<!-- Resultados -->
<div class="card shadow-sm border-0">
    <div class="card-header bg-white d-flex justify-content-between align-items-center">
        <span><strong><?= number_format($total, 0, ',', '.') ?></strong> registro<?= $total !== 1 ? 's' : '' ?></span>
        <span class="text-muted small">Página <?= $pagina ?> de <?= $paginas ?></span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th style="width:150px">Fecha</th>
                    <th style="width:180px">Usuario</th>
                    <th>Módulo / acción</th>
                    <th>Descripción</th>
                    <th style="width:90px">Resultado</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$filas): ?>
                <tr>
                    <td colspan="5" class="text-center text-muted py-4">
                        No hay registros que coincidan con los filtros.<br>
                        <small>La bitácora se llena sola con cada acción del sistema: inicios de sesión,
                        ventas, cambios de inventario, usuarios, configuración…</small>
                    </td>
                </tr>
                <?php else: foreach ($filas as $f): ?>
                <tr>
                    <td class="text-nowrap small"><?= e(date('d/m/Y h:i a', strtotime($f['creado_en']))) ?></td>
                    <td>
                        <?= e($f['usuario_nombre']) ?>
                        <span class="badge bg-secondary-subtle text-secondary-emphasis border"><?= e($f['usuario_rol']) ?></span>
                    </td>
                    <td class="small">
                        <strong><?= e(aud_modulo_etiqueta($f['modulo'])) ?></strong><br>
                        <span class="text-muted"><?= e(aud_accion_etiqueta($f['accion'])) ?></span>
                    </td>
                    <td class="small">
                        <?= e($f['descripcion']) ?>
                        <?php if ($f['pagina'] !== '' || $f['ip'] !== ''): ?>
                        <br><span class="text-muted" style="font-size:.75rem">
                            <?= e(trim($f['pagina'] . ($f['pagina'] !== '' && $f['ip'] !== '' ? ' · ' : '') . $f['ip'])) ?>
                        </span>
                        <?php endif; ?>
                    </td>
                    <td>
                        <?php [$res_txt, $res_color] = aud_resultado_etiqueta($f['resultado']); ?>
                        <span class="badge bg-<?= $badge_resultado[$f['resultado']] ?? 'secondary' ?>"><?= e($res_txt) ?></span>
                    </td>
                </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
    <?php if ($paginas > 1): ?>
    <div class="card-footer bg-white">
        <nav>
            <ul class="pagination mb-0 justify-content-center">
                <?php for ($p = 1; $p <= $paginas; $p++): ?>
                <li class="page-item <?= $p === $pagina ? 'active' : '' ?>">
                    <a class="page-link" href="index.php?<?= e(http_build_query(array_merge($query_filtros, ['pagina' => $p]))) ?>">
                        <?= $p ?>
                    </a>
                </li>
                <?php endfor; ?>
            </ul>
        </nav>
    </div>
    <?php endif; ?>
</div>
