<?php
/**
 * Hoja de etiquetas para imprimir (A4, 3 columnas de 60 × 30 mm): código, nombre y QR.
 * El QR apunta a la página pública del equipo: /q/{qr_token}.
 * @var array $equipos  Equipo::paraEtiquetas()
 */
$total = count($equipos);
?>
<div class="hoja-intro">
    <h1 class="section-title"><?= $total === 1 ? 'Etiqueta de ' . View::e($equipos[0]['codigo']) : View::e("$total etiquetas") ?></h1>
    <p class="section-note">
        60 × 30 mm en hoja A4. Imprime a escala 100 % («Tamaño real»).
    </p>
</div>

<div class="etiquetas">
    <?php foreach ($equipos as $eq): ?>
        <article class="etiqueta" aria-label="Etiqueta de <?= View::e($eq['codigo']) ?>">
            <div class="etiqueta-banda"><span>ISTSGA</span><span>Propiedad del instituto</span></div>
            <div class="etiqueta-cuerpo">
                <div class="etiqueta-datos">
                    <p class="etiqueta-codigo"><?= View::e($eq['codigo']) ?></p>
                    <p class="etiqueta-nombre"><?= View::e($eq['nombre']) ?></p>
                </div>
                <div class="etiqueta-qr" data-qr="<?= View::e(View::absoluteUrl('/q/' . $eq['qr_token'])) ?>"
                     role="img" aria-label="Código QR de <?= View::e($eq['codigo']) ?>"></div>
            </div>
        </article>
    <?php endforeach; ?>
</div>
