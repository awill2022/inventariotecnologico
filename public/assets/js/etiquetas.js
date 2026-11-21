/**
 * etiquetas.js — Hoja de etiquetas: dibuja el QR real de cada equipo
 * (librería qrcode-generator) y abre el cuadro de impresión.
 */
(function () {
  'use strict';

  function dibujarQR(texto) {
    // Corrección baja (L): con la etiqueta de 22 mm cada módulo queda más grande y se lee mejor
    var qr = qrcode(0, 'L');
    qr.addData(texto);
    qr.make();
    var n = qr.getModuleCount();
    var d = '';
    for (var y = 0; y < n; y++) {
      for (var x = 0; x < n; x++) {
        if (qr.isDark(y, x)) d += 'M' + x + ' ' + y + 'h1v1h-1z';
      }
    }
    // Margen de 2 módulos para que los lectores lo reconozcan aun pegado al borde
    return '<svg viewBox="-2 -2 ' + (n + 4) + ' ' + (n + 4) + '" shape-rendering="crispEdges" aria-hidden="true">' +
           '<rect x="-2" y="-2" width="' + (n + 4) + '" height="' + (n + 4) + '" fill="#fff"/>' +
           '<path fill="#000" d="' + d + '"/></svg>';
  }

  if (typeof qrcode === 'function') {
    // Etiquetas (.etiqueta-qr) y hoja de vida del equipo (.rep-qr)
    document.querySelectorAll('[data-qr]').forEach(function (caja) {
      caja.innerHTML = dibujarQR(caja.dataset.qr);
    });
  }

  var boton = document.querySelector('[data-imprimir]');
  if (boton) {
    boton.addEventListener('click', function () { window.print(); });
  }

  // "Volver": si la hoja se abrió en una pestaña nueva (etiquetas, actas), la cierra para no
  // acumular pestañas; la pestaña de origen sigue abierta. Si el navegador no deja cerrarla,
  // o la hoja se abrió en la misma pestaña (reportes), navega a la ruta del enlace.
  var volver = document.querySelector('[data-volver]');
  if (volver && window.history.length <= 1) {
    volver.addEventListener('click', function (e) {
      e.preventDefault();
      var destino = volver.href;
      window.close();
      setTimeout(function () { window.location.href = destino; }, 300);
    });
  }
})();
