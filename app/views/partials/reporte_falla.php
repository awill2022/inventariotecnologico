<?php
/**
 * Formulario «Reportar una falla» del docente: equipo, descripción, si se puede seguir usando y fotos.
 * Se usa en /docente (elige entre sus equipos) y en /q/{token}/reportar (equipo fijo).
 * @var array   $reporte     errores, old, maxFotos, maxBytes (DocenteController::datosFormulario)
 * @var string  $csrf
 * @var ?array  $etiquetas   equipos a elegir (id, codigo, nombre) — en /docente
 * @var ?array  $equipoFijo  id, codigo, nombre — en la página del QR
 * @var ?string $qrToken     token del QR: el formulario se envía a /q/{token}/reportar
 * Sin JavaScript: el campo de fotos es un <input type="file" multiple> normal y el servidor valida todo.
 * Con JavaScript (fotos.js y reporte.js): botones «Tomar foto» y «Elegir de la galería», vista previa y fotos reducidas.
 */
$errores    = $reporte['errores'];
$old        = $reporte['old'] + ['equipo' => '', 'problema' => '', 'uso' => 'con_fallas'];
$equipoFijo ??= null;
$etiquetas  ??= [];
$qrToken    ??= null;
$maxFotos   = (int) $reporte['maxFotos'];
$e          = [View::class, 'e'];
?>
<form class="report" id="form-reporte" method="POST"
      action="<?= View::url($qrToken ? "/q/$qrToken/reportar" : '/docente/reportar') ?>"
      enctype="multipart/form-data" novalidate>
    <input type="hidden" name="_csrf" value="<?= $e($csrf) ?>">

    <?php if ($equipoFijo): ?>
        <input type="hidden" id="r-equipo" name="equipo" value="<?= (int) $equipoFijo['id'] ?>">
        <?php if (isset($errores['equipo'])): ?>
            <p class="field-error" id="e-equipo"><?= $e($errores['equipo']) ?></p>
        <?php endif; ?>
    <?php else: ?>
        <div class="field">
            <label for="r-equipo">Equipo</label>
            <select id="r-equipo" name="equipo" required aria-describedby="e-equipo"
                    <?= isset($errores['equipo']) ? 'aria-invalid="true"' : '' ?>>
                <option value="">Selecciona un equipo…</option>
                <?php foreach ($etiquetas as $t): ?>
                    <option value="<?= (int) $t['id'] ?>" <?= (string) $old['equipo'] === (string) $t['id'] ? 'selected' : '' ?>>
                        <?= $e($t['codigo'] . ' · ' . $t['nombre']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <p class="field-error" id="e-equipo" <?= isset($errores['equipo']) ? '' : 'hidden' ?>>
                <?= $e($errores['equipo'] ?? 'Elige el equipo que presenta la falla.') ?>
            </p>
        </div>
    <?php endif; ?>

    <div class="field">
        <label for="r-problema">¿Qué está pasando?</label>
        <textarea id="r-problema" name="problema" rows="4" required minlength="15" maxlength="2000"
                  aria-describedby="h-problema e-problema"
                  <?= isset($errores['problema']) ? 'aria-invalid="true"' : '' ?>
                  placeholder="Ej.: la pantalla se apaga sola después de 10 minutos de uso."><?= $e($old['problema']) ?></textarea>
        <p class="field-help" id="h-problema">Qué ocurre y desde cuándo.</p>
        <p class="field-error" id="e-problema" <?= isset($errores['problema']) ? '' : 'hidden' ?>>
            <?= $e($errores['problema'] ?? 'Describe la falla (mínimo 15 caracteres).') ?>
        </p>
    </div>

    <fieldset class="field">
        <legend>¿Puedes seguir usándolo?</legend>
        <div class="radios">
            <label class="radio"><input type="radio" name="uso" value="con_fallas" <?= $old['uso'] !== 'inoperativo' ? 'checked' : '' ?>> Sí, con limitaciones</label>
            <label class="radio"><input type="radio" name="uso" value="inoperativo" <?= $old['uso'] === 'inoperativo' ? 'checked' : '' ?>> No, no funciona</label>
        </div>
        <?php if (isset($errores['uso'])): ?>
            <p class="field-error"><?= $e($errores['uso']) ?></p>
        <?php endif; ?>
    </fieldset>

    <?php
    $fotosCampo = [
        'nombre'   => 'fotos',
        'id'       => 'fotos',
        'leyenda'  => 'Fotos de la falla',
        'ayuda'    => 'Hasta ' . Formato::plural($maxFotos, 'foto', 'fotos') . ' en JPG, PNG o WebP.',
        'max'      => $maxFotos,
        'maxBytes' => (int) $reporte['maxBytes'],
        'alt'      => 'Foto %n de la falla',
        'error'    => $errores['fotos'] ?? null,
    ];
    require APP_PATH . '/views/partials/campo_fotos.php';
    ?>

    <div class="report-actions">
        <button class="btn btn-primary" type="submit" id="btn-reportar">Enviar reporte</button>
        <button class="btn btn-text" type="reset">Limpiar</button>
    </div>
</form>
