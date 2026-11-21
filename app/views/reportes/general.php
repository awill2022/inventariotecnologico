<?php
/**
 * Reporte general del inventario (A4, una o dos páginas): cifras clave, equipos por categoría,
 * por sede y antigüedad, lo que requiere atención y el mantenimiento del período.
 * Las tablas cuentan solo los equipos vigentes; las cifras clave muestran también los de baja.
 * @var array   $filtros       sede, area, categoria (id o null)
 * @var string  $textoFiltros  "Todo el instituto" o "Sede: … · Categoría: …"
 * @var string  $consulta      query string de los filtros (para el CSV)
 * @var string  $desde, $hasta período del mantenimiento (Y-m-d)
 * @var ?string $avisoPeriodo
 * @var array   $cifras        Reporte::cifrasGenerales()
 * @var array   $categorias    Reporte::porCategoria()
 * @var array   $sedes         Reporte::porSedeYAntiguedad()
 * @var array   $atencion      Reporte::requiereAtencion()
 * @var array   $periodo       Reporte::mantenimientoDelPeriodo()
 * @var string  $emitido
 */
$numero = fn (int $n) => number_format($n, 0, ',', '.');
$tipoMant = fn (string $t) => mb_strtoupper(mb_substr(Formato::TIPOS_MANTENIMIENTO[$t], 0, 1)) . mb_substr(Formato::TIPOS_MANTENIMIENTO[$t], 1);

$tarjetas = [
    ['Equipos vigentes', $cifras['vigentes'], ''],
    ['En uso', $cifras['en_uso'], ''],
    ['En bodega', $cifras['en_bodega'], ''],
    ['Con fallas o en mantenimiento', $cifras['con_problemas'], $cifras['con_problemas'] ? 'warn' : ''],
    ['Por renovar', $cifras['por_renovar'], $cifras['por_renovar'] ? 'bad' : ''],
    ['Dados de baja', $cifras['de_baja'], ''],
];

$sinFiltro = $textoFiltros === 'Todo el instituto';
$bloques = [
    'fallas'          => ['Con fallas o inoperativos', 'Equipos vigentes que no funcionan bien.'],
    'vencidos'        => ['Mantenimientos atrasados', 'Programados con fecha ya pasada.'],
    'garantias'       => ['Garantías por vencer', 'En los próximos ' . Reporte::DIAS_GARANTIA . ' días.'],
    'sin_responsable' => ['Sin ubicación o sin responsable', 'En uso fuera de aulas o laboratorios y sin entrega.'],
    'repuestos'       => ['Repuestos bajo el mínimo', 'De todo el instituto' . ($sinFiltro ? '.' : ' (no dependen de los filtros).')],
];
$pendientesAtencion = array_sum(array_map(fn ($b) => $b['total'], $atencion));

/** Dato de cada fila de "Requiere atención" según la lista. */
$datoAtencion = function (string $clave, array $r): string {
    return match ($clave) {
        'fallas'          => Equipo::OPERATIVOS[$r['dato']] ?? $r['dato'],
        'vencidos'        => 'Desde el ' . Formato::fecha($r['dato']),
        'garantias'       => 'Vence el ' . Formato::fecha($r['dato']),
        'sin_responsable' => $r['dato'] === 'sin_ubicacion' ? 'Sin ubicación' : 'Sin responsable',
        'repuestos'       => Formato::conUnidad($r['stock'], $r['unidad']) . ' (mín. ' . Formato::cantidad($r['stock_minimo']) . ')',
    };
};

$c = $periodo['cifras'];
$tarjetasPeriodo = [
    ['Fallas reportadas', $c['reportes']],
    ['Mantenimientos finalizados', $c['finalizados']],
    ['Equipos atendidos', $c['equipos']],
    ['Pendientes hoy', $c['programados'] + $c['en_proceso']],
];
?>
<div class="hoja-intro">
    <h1 class="section-title">Reporte general</h1>
    <p class="section-note">
        <?= View::e($textoFiltros) ?>.
        <a href="<?= View::url('/reportes/general/csv' . $consulta) ?>">Descargar el listado completo en CSV</a>
        · <a href="<?= View::url('/reportes') ?>">Cambiar filtros</a>
    </p>
    <?php if ($avisoPeriodo): ?>
        <p class="notice notice--warn" role="note"><?= View::e($avisoPeriodo) ?></p>
    <?php endif; ?>
</div>

<article class="acta reporte reporte--general" aria-label="Reporte general del inventario">
    <header class="acta-banda">
        <img src="<?= View::asset(App::config('app.escudo')) ?>" alt="" width="44" height="44">
        <div>
            <p class="acta-inst"><?= View::e(App::config('app.institucion', 'Instituto')) ?></p>
            <p class="acta-unidad">Unidad de Inventario Tecnológico</p>
        </div>
        <p class="acta-numero"><span>Reporte general</span> <?= View::e(date('Y-m-d', strtotime($emitido))) ?></p>
    </header>

    <div class="rep-encabezado">
        <h2 class="acta-titulo">Reporte general del inventario tecnológico</h2>
        <p class="rep-alcance">
            <span><strong>Alcance:</strong> <?= View::e($textoFiltros) ?></span>
            <span><strong>Mantenimiento:</strong> del <?= View::e(Formato::fecha($desde)) ?> al <?= View::e(Formato::fecha($hasta)) ?></span>
        </p>
    </div>

    <section class="acta-seccion">
        <h3>Cifras clave <span class="rep-h3-nota"><?= Formato::plural($cifras['registrados'], 'equipo registrado', 'equipos registrados') ?></span></h3>
        <ul class="rep-cifras rep-cifras--6">
            <?php foreach ($tarjetas as [$rotulo, $valor, $clase]): ?>
                <li class="<?= $clase ? "rep-cifra--$clase" : '' ?>">
                    <strong><?= $numero($valor) ?></strong>
                    <span><?= View::e($rotulo) ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>

    <?php if (!$cifras['vigentes']): ?>
        <p class="rep-vacio">No hay equipos vigentes con estos filtros.</p>
    <?php else: ?>
        <section class="acta-seccion">
            <h3>Equipos vigentes por categoría</h3>
            <table class="rep-tabla rep-tabla--cifras">
                <thead>
                    <tr>
                        <th scope="col">Categoría</th>
                        <th scope="col">Equipos</th>
                        <th scope="col">Operativos</th>
                        <th scope="col">Con fallas</th>
                        <th scope="col">En mant.</th>
                        <th scope="col">Inoperativos</th>
                        <th scope="col">Por renovar</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($categorias as $r): ?>
                        <tr>
                            <th scope="row"><?= View::e($r['nombre']) ?></th>
                            <td><strong><?= $numero((int) $r['total']) ?></strong></td>
                            <?php foreach (['operativo', 'con_fallas', 'en_mantenimiento', 'inoperativo', 'por_renovar'] as $col): ?>
                                <td class="<?= (int) $r[$col] ? '' : 'rep-cero' ?>"><?= $numero((int) $r[$col]) ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </section>

        <section class="acta-seccion">
            <h3>Equipos vigentes por sede y antigüedad</h3>
            <table class="rep-tabla rep-tabla--cifras">
                <thead>
                    <tr>
                        <th scope="col">Sede</th>
                        <?php foreach (Antiguedad::NIVELES as [$texto]): ?>
                            <th scope="col"><?= View::e($texto) ?></th>
                        <?php endforeach; ?>
                        <th scope="col">Total</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($sedes as $r): ?>
                        <tr>
                            <th scope="row"><?= View::e($r['sede']) ?></th>
                            <?php foreach (array_keys(Antiguedad::NIVELES) as $nivel): ?>
                                <?php $n = $r['niveles'][$nivel] ?? 0; ?>
                                <td class="<?= $n ? '' : 'rep-cero' ?>"><?= $numero($n) ?></td>
                            <?php endforeach; ?>
                            <td><strong><?= $numero($r['total']) ?></strong></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <p class="rep-nota">Antigüedad: año del equipo (o de adquisición) frente a la vida útil.</p>
        </section>
    <?php endif; ?>

    <section class="acta-seccion rep-salto">
        <h3>Requiere atención <span class="rep-h3-nota"><?= $pendientesAtencion ? Formato::plural($pendientesAtencion, 'caso', 'casos') : 'nada pendiente' ?></span></h3>
        <div class="rep-atencion">
            <?php foreach ($bloques as $clave => [$nombreBloque, $nota]): ?>
                <?php $b = $atencion[$clave]; ?>
                <div class="rep-bloque <?= $b['total'] ? 'rep-bloque--alerta' : '' ?>">
                    <p class="rep-bloque-titulo"><strong><?= $numero($b['total']) ?></strong> <?= View::e($nombreBloque) ?></p>
                    <p class="rep-bloque-nota"><?= View::e($nota) ?></p>
                    <?php if ($b['filas']): ?>
                        <ul>
                            <?php foreach ($b['filas'] as $r): ?>
                                <li>
                                    <span class="rep-codigo"><?= View::e($r['codigo'] ?: '—') ?></span>
                                    <span class="rep-bloque-nombre"><?= View::e($r['nombre']) ?></span>
                                    <span class="rep-bloque-dato"><?= View::e($datoAtencion($clave, $r)) ?></span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <?php if ($b['total'] > count($b['filas'])): ?>
                            <p class="rep-bloque-mas">y <?= $numero($b['total'] - count($b['filas'])) ?> más<?= $clave === 'repuestos' ? ' en Repuestos' : ' en el CSV o en el listado de equipos' ?>.</p>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="acta-seccion">
        <h3>Mantenimiento del período</h3>
        <ul class="rep-cifras rep-cifras--4">
            <?php foreach ($tarjetasPeriodo as [$rotulo, $valor]): ?>
                <li><strong><?= $numero($valor) ?></strong><span><?= View::e($rotulo) ?></span></li>
            <?php endforeach; ?>
        </ul>
        <p class="rep-nota">
            <?php if ($periodo['por_tipo']): ?>
                Finalizados por tipo:
                <?php $partes = []; foreach (array_keys(Formato::TIPOS_MANTENIMIENTO) as $t): ?>
                    <?php if (!empty($periodo['por_tipo'][$t])) { $partes[] = $tipoMant($t) . ' ' . $periodo['por_tipo'][$t]; } ?>
                <?php endforeach; ?>
                <?= View::e(implode(' · ', $partes)) ?>.
            <?php else: ?>
                Sin mantenimientos finalizados en el período.
            <?php endif; ?>
            Pendientes hoy: <?= $c['programados'] ?> programados y <?= $c['en_proceso'] ?> en proceso.
        </p>
        <?php if ($periodo['repuestos']): ?>
            <table class="rep-tabla">
                <caption>Repuestos más usados en el período</caption>
                <thead>
                    <tr>
                        <th scope="col">Repuesto</th>
                        <th scope="col" class="rep-num">Cantidad</th>
                        <th scope="col" class="rep-num">Trabajos</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($periodo['repuestos'] as $r): ?>
                        <tr>
                            <td><?= View::e($r['nombre']) ?></td>
                            <td class="rep-num"><?= View::e(Formato::conUnidad($r['cantidad'], $r['unidad'])) ?></td>
                            <td class="rep-num"><?= (int) $r['trabajos'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <footer class="acta-pie">
        <span>Generado por el Sistema de Inventario Tecnológico el <?= View::e(Formato::fechaHora($emitido)) ?></span>
        <span><?= View::e($textoFiltros) ?></span>
    </footer>
</article>
