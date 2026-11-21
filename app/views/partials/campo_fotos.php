<?php
/**
 * Bloque de fotos de un formulario: reporte de falla y fotos del estado de entrega.
 * Sin JavaScript es un <input type="file" multiple> normal; con fotos.js muestra «Tomar foto» y
 * «Elegir de la galería», la vista previa, y reduce cada foto antes de enviarla.
 * El formulario que lo incluye debe ser multipart/form-data.
 * @var array $fotosCampo nombre (del input, sin []), id, leyenda, ayuda, max, maxBytes, alt (con %n), error (?string)
 */
$fc      = $fotosCampo;
$fcError = $fc['error'] ?? null;
$fcId    = $fc['id'];
?>
<fieldset class="field fotos" data-fotos data-max="<?= (int) $fc['max'] ?>" data-max-bytes="<?= (int) $fc['maxBytes'] ?>"
          data-error="e-<?= View::e($fcId) ?>" data-alt="<?= View::e($fc['alt']) ?>">
    <legend><?= View::e($fc['leyenda']) ?> <span class="opcional">(opcional)</span></legend>
    <p class="field-help" id="h-<?= View::e($fcId) ?>"><?= View::e($fc['ayuda']) ?></p>

    <input class="fotos-nativo" type="file" id="<?= View::e($fcId) ?>" name="<?= View::e($fc['nombre']) ?>[]" multiple
           accept="image/jpeg,image/png,image/webp" aria-describedby="h-<?= View::e($fcId) ?> e-<?= View::e($fcId) ?>"
           <?= $fcError ? 'aria-invalid="true"' : '' ?>>

    <div class="fotos-botones" data-fotos-botones hidden>
        <label class="btn btn-outline fotos-boton">
            <svg class="icon" aria-hidden="true"><use href="#i-camera"/></svg>
            Tomar foto
            <input type="file" accept="image/*" capture="environment" data-fotos-camara
                   aria-describedby="h-<?= View::e($fcId) ?> e-<?= View::e($fcId) ?>">
        </label>
        <label class="btn btn-outline fotos-boton">
            <svg class="icon" aria-hidden="true"><use href="#i-image"/></svg>
            Elegir de la galería
            <input type="file" accept="image/*" multiple data-fotos-galeria
                   aria-describedby="h-<?= View::e($fcId) ?> e-<?= View::e($fcId) ?>">
        </label>
    </div>

    <ul class="fotos-lista" data-fotos-lista aria-label="Fotos adjuntas"></ul>
    <p class="fotos-conteo" data-fotos-conteo aria-live="polite" hidden></p>
    <p class="field-error" id="e-<?= View::e($fcId) ?>" <?= $fcError ? '' : 'hidden' ?>><?= View::e($fcError) ?></p>
</fieldset>
