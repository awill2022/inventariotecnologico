<?php
/**
 * «Cargar más» de un listado: trae la siguiente tanda de filas sin saturar la base con una
 * consulta grande. Conserva la búsqueda y los filtros de la URL.
 *
 * Con JavaScript (cargar-mas.js) la tanda siguiente se pide con ?parcial=1 y sus filas se agregan
 * al contenedor [data-carga-lista] de la página. Sin JavaScript el enlace abre la página siguiente.
 * @var array  $resultado  filas, total, pagina, paginas, por_pagina (listar() de los modelos)
 * @var string $ruta       ruta del listado, p. ej. '/categorias'
 * @var array  $filtros    parámetros a conservar, p. ej. ['q' => 'lab', 'estado' => 'activos']
 */
$pagina    = (int) $resultado['pagina'];
$paginas   = (int) $resultado['paginas'];
$total     = (int) $resultado['total'];
$porPagina = (int) ($resultado['por_pagina'] ?? count($resultado['filas']));
if ($paginas <= 1 || $total === 0) {
    return;
}
$desde  = ($pagina - 1) * $porPagina + 1;
$hasta  = min($total, $desde + count($resultado['filas']) - 1);
$quedan = $total - $hasta;
$enlace = fn (int $n) => View::url($ruta) . '?' . http_build_query(array_filter($filtros, fn ($v) => $v !== '' && $v !== null) + ['pagina' => $n]);
?>
<nav class="paginacion" aria-label="Más resultados" data-paginacion data-hasta="<?= $hasta ?>" data-total="<?= $total ?>">
    <p class="paginacion-info" data-paginacion-info aria-live="polite">
        <?php if ($pagina === 1 || $desde === $hasta): ?>
            Mostrando <strong><?= $hasta ?></strong> de <?= $total ?>
        <?php else: ?>
            Mostrando <strong><?= $desde ?>–<?= $hasta ?></strong> de <?= $total ?>
        <?php endif; ?>
    </p>

    <?php if ($pagina < $paginas): ?>
        <a class="btn btn-outline" href="<?= View::e($enlace($pagina + 1)) ?>" rel="next" data-cargar-mas>
            Cargar <?= min($porPagina, $quedan) ?> más
        </a>
    <?php endif; ?>
    <?php if ($pagina > 1): ?>
        <a class="btn btn-text" href="<?= View::e($enlace(1)) ?>" data-sin-js>Volver al principio</a>
    <?php endif; ?>
</nav>
