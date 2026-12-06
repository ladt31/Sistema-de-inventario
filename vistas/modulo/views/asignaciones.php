<?php
// vistas/modulo/views/asignaciones.php
// Vista: resumen de asignaciones por departamento
?>
<div class="row g-4">
    <?php if (empty($resumen)): ?>
        <div class="col-12">
            <div class="fd-panel">
                <div class="fd-panel__body">
                    <div class="mod-empty"><p>No hay departamentos creados aún.</p></div>
                </div>
            </div>
        </div>
    <?php else: ?>
    <?php foreach ($resumen as $dep): ?>
    <div class="col-md-6 col-xl-4">
        <div class="fd-panel h-100">
            <div class="fd-panel__header">
                <div>
                    <div style="font-size:.95rem"><?= Security::e($dep['departamento_nombre']) ?></div>
                    <span class="badge-code" style="font-size:.65rem;margin-top:.25rem;display:inline-block">
                        <?= Security::e($dep['departamento_codigo']) ?>
                    </span>
                </div>
                <span class="badge ms-auto" style="background:rgba(245,196,0,.2);color:var(--fd-amarillo);font-size:.75rem;padding:.3rem .7rem;border-radius:9999px">
                    <?= $dep['total_productos'] ?> producto<?= $dep['total_productos'] != 1 ? 's' : '' ?>
                </span>
                <?php if (!$dep['departamento_activo']): ?>
                <span class="badge ms-1" style="background:rgba(220,38,38,.25);color:#FCA5A5;font-size:.65rem;padding:.2rem .5rem;border-radius:9999px">Inactivo</span>
                <?php endif; ?>
            </div>
            <div class="fd-panel__body p-0">
                <?php
                $prods_dep = $asignacionModel->getProductosDeDepartamento($dep['departamento_id']);
                ?>
                <?php if (empty($prods_dep)): ?>
                    <p style="text-align:center;color:var(--texto-secundario);font-size:.82rem;padding:1.25rem;margin:0">
                        Sin productos asignados
                    </p>
                <?php else: ?>
                <ul class="dep-prod-list">
                    <?php foreach ($prods_dep as $pp): ?>
                    <li>
                        <span class="dep-prod-dot"></span>
                        <span class="badge-code" style="font-size:.68rem"><?= Security::e($pp['producto_codigo']) ?></span>
                        <span><?= Security::e($pp['producto_nombre']) ?></span>
                        <button class="fd-btn-danger ms-auto" style="padding:.2rem .5rem;font-size:.68rem"
                            title="Quitar del departamento"
                            onclick="quitarAsignacion(<?= $pp['pd_id'] ?>, '<?= Security::e($pp['producto_nombre']) ?>')">×</button>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
</div>
