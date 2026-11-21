<?php
/**
 * Hoja de vida de un equipo (A4, una página): QR y estados, identificación con el responsable
 * actual, especificaciones en una línea, cifras y la línea de tiempo (10 eventos o todos).
 * @var array  $e                 Equipo::porId()
 * @var array  $especificaciones  [atributo, valor]
 * @var array  $cifras            Reporte::cifrasEquipo()
 * @var array  $eventos           EventoEquipo::desde()[]
 * @var int    $totalEventos
 * @var bool   $completo          true = historial completo
 * @var int    $limite            eventos que se muestran si no es completo
 * @var string $emitido           fecha y hora de emisión
 * @var string $volver
 */
$id      = (int) $e['id'];
$deBaja  = $e['estado_inventario'] === 'de_baja';
$modelo  = trim(($e['marca'] ?? '') . ' ' . ($e['modelo'] ?? ''));
$edad    = Antiguedad::sello($e['antiguedad']);
$hoy     = date('Y-m-d');
$lugar   = implode(' · ', array_filter([$e['ubicacion'], $e['sede']]));
$volverQ = '&volver=' . rawurlencode($volver);

$garantia = null;
if ($e['fecha_fin_garantia']) {
    $garantia = Formato::fecha($e['fecha_fin_garantia']) . ($e['fecha_fin_garantia'] < $hoy ? ' (vencida)' : '');
}
$adquisicion = implode(' · ', array_filter([
    Formato::fecha($e['fecha_adquisicion']),
    Formato::ORIGENES[$e['origen']] ?? null,
    $e['proveedor'],
]));
$responsable = $e['responsable']
    ? $e['responsable'] . ' · desde el ' . Formato::fecha($e['fecha_entrega'])
    : ($deBaja ? null : 'Sin responsable asignado');

$fila = function (string $rotulo, ?string $valor): void {
    ?>
    <div>
        <dt><?= View::e($rotulo) ?></dt>
        <dd><?= $valor === null || $valor === '' ? '—' : View::e($valor) ?></dd>
    </div>
    <?php
};

/** Cifras: [rótulo, valor, nota] */
$tarjetas = [
    ['Entregas', (string) (int) $cifras['entregas'], null],
    ['Traslados', (string) (int) $cifras['traslados'], null],
    ['Mantenimientos', (string) (int) $cifras['mantenimientos'], 'finalizados'],
    ['Fallas reportadas', (string) (int) $cifras['fallas'], null],
    ['Último mantenimiento', $cifras['ultimo'] ? Formato::fecha($cifras['ultimo']) : '—', null],
    ['Próximo mantenimiento', $cifras['proximo'] ? Formato::fecha($cifras['proximo']) : '—',
        $cifras['proximo'] && $cifras['proximo'] < $hoy ? 'atrasado' : null],
];
?>
<div class="hoja-intro">
    <h1 class="section-title">Hoja de vida de <?= View::e($e['codigo']) ?></h1>
    <p class="section-note">
        <?php if ($completo): ?>
            Historial completo: <?= Formato::plural($totalEventos, 'evento', 'eventos') ?>.
            <a href="<?= View::url("/reportes/equipos/$id?" . ltrim($volverQ, '&')) ?>">Ver solo los <?= (int) $limite ?> más recientes</a>
        <?php elseif ($totalEventos > count($eventos)): ?>
            Muestra los <?= count($eventos) ?> eventos más recientes de <?= $totalEventos ?>.
            <a href="<?= View::url("/reportes/equipos/$id?completo=1$volverQ") ?>">Ver historial completo</a>
        <?php else: ?>
            Imprímela en A4 o guárdala como PDF desde el cuadro de impresión.
        <?php endif; ?>
    </p>
</div>

<article class="acta reporte" aria-label="Hoja de vida de <?= View::e($e['codigo']) ?>">
    <header class="acta-banda">
        <img src="<?= View::asset(App::config('app.escudo')) ?>" alt="" width="44" height="44">
        <div>
            <p class="acta-inst"><?= View::e(App::config('app.institucion', 'Instituto')) ?></p>
            <p class="acta-unidad">Unidad de Inventario Tecnológico</p>
        </div>
        <p class="acta-numero"><span>Hoja de vida</span> <?= View::e($e['codigo']) ?></p>
    </header>

    <div class="rep-cabecera">
        <div class="rep-qr" data-qr="<?= View::e(View::absoluteUrl('/q/' . $e['qr_token'])) ?>"
             role="img" aria-label="Código QR de la ficha pública de <?= View::e($e['codigo']) ?>"></div>
        <div class="rep-id">
            <h2 class="rep-nombre"><?= View::e($e['nombre']) ?></h2>
            <?php if ($modelo): ?><p class="rep-modelo"><?= View::e($modelo) ?></p><?php endif; ?>
            <p class="rep-estados">
                <?php foreach (Formato::sellosEquipo($e) as $s): ?>
                    <span class="rep-estado rep-estado--<?= View::e($s['clase']) ?>"><?= View::e($s['texto']) ?></span>
                <?php endforeach; ?>
                <span class="rep-estado rep-estado--edad-<?= View::e($edad['clase']) ?>">Antigüedad: <?= View::e($edad['texto']) ?></span>
            </p>
            <?php if ($deBaja): ?>
                <p class="rep-baja">Dado de baja el <?= View::e(Formato::fecha($e['fecha_baja'])) ?>: <?= View::e((string) $e['motivo_baja']) ?></p>
            <?php endif; ?>
        </div>
    </div>

    <section class="acta-seccion">
        <h3>Identificación</h3>
        <dl class="acta-datos">
            <?php
            $fila('Categoría', $e['categoria']);
            $fila('Número de serie', $e['numero_serie']);
            $fila('Año del equipo', $e['anio_equipo'] ? (string) $e['anio_equipo'] : null);
            $fila('Área propietaria', $e['area_propietaria']);
            $fila('Ubicación', $lugar);
            $fila('Responsable', $responsable);
            $fila('Adquisición', $adquisicion);
            $fila('Garantía hasta', $garantia);
            ?>
        </dl>
        <p class="rep-nota"><?= View::e(Antiguedad::detalle($e)) ?></p>
        <?php if ($especificaciones): ?>
            <p class="acta-specs">
                <?php foreach ($especificaciones as $i => $s): ?><?= $i ? ' · ' : '' ?><span><?= View::e($s['atributo']) ?>: <?= View::e($s['valor']) ?></span><?php endforeach; ?>
            </p>
        <?php endif; ?>
    </section>

    <section class="acta-seccion">
        <h3>En cifras</h3>
        <ul class="rep-cifras rep-cifras--6">
            <?php foreach ($tarjetas as [$rotulo, $valor, $nota]): ?>
                <li>
                    <strong><?= View::e($valor) ?></strong>
                    <span><?= View::e($rotulo) ?><?= $nota ? ' · ' . View::e($nota) : '' ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>

    <section class="acta-seccion rep-seccion-linea">
        <h3>
            <?= $completo ? 'Historial completo' : 'Últimos eventos' ?>
            <?php if (!$completo && $totalEventos > count($eventos)): ?>
                <span class="rep-h3-nota"><?= count($eventos) ?> de <?= $totalEventos ?></span>
            <?php endif; ?>
        </h3>
        <?php if (!$eventos): ?>
            <p class="rep-vacio">Sin entregas, traslados ni mantenimientos.</p>
        <?php else: ?>
            <ol class="rep-linea">
                <?php foreach ($eventos as $ev): ?>
                    <li>
                        <span class="rep-linea-fecha"><?= View::e($ev['fecha']) ?></span>
                        <span class="rep-linea-tipo rep-linea-tipo--<?= View::e($ev['clase']) ?>"><?= View::e($ev['tipo']) ?></span>
                        <span class="rep-linea-texto">
                            <strong><?= View::e($ev['titulo']) ?></strong>
                            <?php if ($ev['detalle'] !== ''): ?><span><?= View::e($ev['detalle']) ?></span><?php endif; ?>
                        </span>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>
    </section>

    <footer class="acta-pie">
        <span>Generada por el Sistema de Inventario Tecnológico el <?= View::e(Formato::fechaHora($emitido)) ?></span>
        <span><?= View::e($e['codigo']) ?></span>
    </footer>
</article>
