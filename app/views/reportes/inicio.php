<?php
/**
 * Página de reportes: elegir el equipo (hoja de vida) o los filtros del reporte general y su CSV.
 * Las hojas se abren en la misma pestaña, listas para imprimir. El documento de una persona es el
 * acta de entrega (Asignaciones), por eso aquí solo se enlaza.
 * @var array  $equipos   [[codigo, nombre], ...]
 * @var array  $opciones  sede, area, categoria: [id => nombre]
 * @var string $desde, $hasta  período predeterminado del mantenimiento (Y-m-d)
 */
$filtros = ['sede' => ['Sede', 'Todas las sedes'], 'area' => ['Área propietaria', 'Todas las áreas'],
            'categoria' => ['Categoría', 'Todas las categorías']];
?>
<div class="page-head">
    <div>
        <h1 class="section-title">Reportes</h1>
        <p class="section-note">Hojas A4 para imprimir o guardar en PDF.</p>
    </div>
</div>

<?php require APP_PATH . '/views/partials/flash.php'; ?>

<div class="reportes">
    <section class="panel reporte-opcion" aria-labelledby="t-rep-equipo">
        <div class="reporte-opcion-head">
            <svg class="icon" aria-hidden="true"><use href="#i-laptop"/></svg>
            <div>
                <h2 class="sub-title" id="t-rep-equipo">Hoja de vida de un equipo</h2>
                <p class="section-note">Datos, responsable y últimos 10 eventos.</p>
            </div>
        </div>
        <form class="reporte-form" method="GET" action="<?= View::url('/reportes/equipo') ?>">
            <div class="field">
                <label for="rep-codigo">Código del equipo</label>
                <input type="text" id="rep-codigo" name="codigo" list="rep-equipos" required maxlength="200"
                       autocomplete="off" spellcheck="false" placeholder="Ej.: EQ-PC-0001">
                <datalist id="rep-equipos">
                    <?php foreach ($equipos as $eq): ?>
                        <option value="<?= View::e($eq['codigo']) ?>"><?= View::e($eq['nombre']) ?></option>
                    <?php endforeach; ?>
                </datalist>
            </div>
            <button class="btn btn-primary" type="submit">
                <svg class="icon" aria-hidden="true"><use href="#i-file"/></svg>
                Ver hoja de vida
            </button>
        </form>
    </section>

    <section class="panel reporte-opcion" aria-labelledby="t-rep-acta">
        <div class="reporte-opcion-head">
            <svg class="icon" aria-hidden="true"><use href="#i-user-check"/></svg>
            <div>
                <h2 class="sub-title" id="t-rep-acta">Documento de una persona</h2>
                <p class="section-note">Es el acta de entrega de cada equipo; incluye la devolución.</p>
            </div>
        </div>
        <div class="reporte-form">
            <a class="btn btn-outline" href="<?= View::url('/asignaciones') ?>">
                <svg class="icon" aria-hidden="true"><use href="#i-user-check"/></svg>
                Ir a asignaciones
            </a>
        </div>
    </section>

    <section class="panel reporte-opcion reporte-opcion--ancha" aria-labelledby="t-rep-general">
        <div class="reporte-opcion-head">
            <svg class="icon" aria-hidden="true"><use href="#i-chart"/></svg>
            <div>
                <h2 class="sub-title" id="t-rep-general">Reporte general del inventario</h2>
                <p class="section-note">Cifras, distribución, antigüedad, alertas y mantenimiento del período. Listado completo en CSV.</p>
            </div>
        </div>
        <form class="reporte-form reporte-form--general" method="GET" action="<?= View::url('/reportes/general') ?>">
            <fieldset class="reporte-campos">
                <legend class="sr-only">Filtros de los equipos</legend>
                <?php foreach ($filtros as $nombre => [$rotulo, $todas]): ?>
                    <div class="field">
                        <label for="rep-<?= $nombre ?>"><?= View::e($rotulo) ?></label>
                        <select id="rep-<?= $nombre ?>" name="<?= $nombre ?>">
                            <option value=""><?= View::e($todas) ?></option>
                            <?php foreach ($opciones[$nombre] as $id => $texto): ?>
                                <option value="<?= (int) $id ?>"><?= View::e($texto) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endforeach; ?>
            </fieldset>
            <fieldset class="reporte-campos reporte-campos--periodo">
                <legend>Período del mantenimiento</legend>
                <div class="field">
                    <label for="rep-desde">Desde</label>
                    <input type="date" id="rep-desde" name="desde" value="<?= View::e($desde) ?>">
                </div>
                <div class="field">
                    <label for="rep-hasta">Hasta</label>
                    <input type="date" id="rep-hasta" name="hasta" value="<?= View::e($hasta) ?>">
                </div>
            </fieldset>
            <div class="reporte-acciones">
                <button class="btn btn-primary" type="submit">
                    <svg class="icon" aria-hidden="true"><use href="#i-chart"/></svg>
                    Ver reporte
                </button>
                <button class="btn btn-outline" type="submit" formaction="<?= View::url('/reportes/general/csv') ?>">
                    <svg class="icon" aria-hidden="true"><use href="#i-download"/></svg>
                    Descargar CSV
                </button>
            </div>
            <p class="field-help">El CSV incluye las bajas y no usa el período.</p>
        </form>
    </section>
</div>
