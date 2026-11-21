<?php
/**
 * Campana del panel: avisos de reportes de falla (solo administrador y técnico).
 * Cada aviso se conserva Notificacion::DIAS_VIDA días.
 */
$u = Auth::user();
if (!in_array($u['rol'] ?? null, MantenimientoController::GESTIONAR, true)) {
    return;
}
$modelo = new Notificacion();
// Limpieza de avisos viejos, como mucho una vez por hora y sesión
if (Session::get('notif_purga', 0) < time() - 3600) {
    $modelo->purgar();
    Session::set('notif_purga', time());
}
$notif    = $modelo->de($u['id']);
$sinLeer  = $notif['sin_leer'];
$etiqueta = $sinLeer === 0
    ? 'Notificaciones: sin novedades'
    : 'Notificaciones: ' . Formato::plural($sinLeer, 'sin leer', 'sin leer');
?>
<div class="campana" id="campana" data-leer="<?= View::url('/notificaciones/leer') ?>"
     data-csrf="<?= View::e(Session::csrfToken()) ?>">
    <button class="campana-btn" type="button" aria-expanded="false" aria-controls="campana-panel"
            aria-label="<?= View::e($etiqueta) ?>">
        <svg class="icon" aria-hidden="true"><use href="#i-bell"/></svg>
        <?php if ($sinLeer > 0): ?>
            <span class="campana-n" aria-hidden="true"><?= $sinLeer > 99 ? '99+' : $sinLeer ?></span>
        <?php endif; ?>
    </button>
    <div class="campana-panel" id="campana-panel" hidden>
        <p class="campana-titulo">Notificaciones</p>
        <?php if (!$notif['filas']): ?>
            <p class="campana-vacio">Sin notificaciones.</p>
        <?php else: ?>
            <ul>
                <?php foreach ($notif['filas'] as $n): ?>
                    <li<?= $n['leida_en'] === null ? ' class="es-nueva"' : '' ?>>
                        <a href="<?= View::url('/mantenimientos/' . (int) $n['mantenimiento_id']) ?>">
                            <strong><?= View::e($n['titulo']) ?></strong>
                            <?php if ($n['detalle']): ?><span><?= View::e($n['detalle']) ?></span><?php endif; ?>
                            <small><?= View::e(Formato::relativa($n['creado_en'])) ?></small>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</div>
