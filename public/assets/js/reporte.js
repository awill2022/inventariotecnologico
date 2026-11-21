/**
 * reporte.js — Formulario «Reportar una falla» (página del docente y página del QR).
 *
 * Validación en el navegador (el servidor valida todo de nuevo).
 * Las fotos de la falla las maneja fotos.js, que se carga antes que este archivo.
 */
document.addEventListener('DOMContentLoaded', function () {
  'use strict';

  var form = document.getElementById('form-reporte');
  if (!form) return;

  var selectEquipo = document.getElementById('r-equipo');
  var problema = document.getElementById('r-problema');
  var botonEnviar = document.getElementById('btn-reportar');
  var esSelect = selectEquipo && selectEquipo.tagName === 'SELECT';
  var MIN_PROBLEMA = 15;

  var caja = form.querySelector('[data-fotos]');

  /* ---------- 1. Validación ---------- */
  form.addEventListener('submit', function (e) {
    if (e.defaultPrevented) return; // fotos.js lo frenó: todavía prepara las fotos
    var errEquipo = esSelect && selectEquipo.value === '' ? 'Elige el equipo que presenta la falla.' : '';
    var errProblema = problema.value.trim().length < MIN_PROBLEMA
      ? 'Describe la falla (mínimo ' + MIN_PROBLEMA + ' caracteres).' : '';

    if (esSelect) marcarError(selectEquipo, 'e-equipo', errEquipo);
    marcarError(problema, 'e-problema', errProblema);

    if (errEquipo || errProblema) {
      e.preventDefault();
      (errEquipo ? selectEquipo : problema).focus();
      return;
    }
    botonEnviar.disabled = true;
    botonEnviar.textContent = caja && parseInt(caja.dataset.listas || '0', 10) ? 'Enviando fotos…' : 'Enviando…';
  });

  form.addEventListener('reset', function () {
    if (esSelect) marcarError(selectEquipo, 'e-equipo', '');
    marcarError(problema, 'e-problema', '');
  });

  if (esSelect) {
    selectEquipo.addEventListener('change', function () {
      if (selectEquipo.value) marcarError(selectEquipo, 'e-equipo', '');
    });
  }
  problema.addEventListener('input', function () {
    if (problema.value.trim().length >= MIN_PROBLEMA) marcarError(problema, 'e-problema', '');
  });
});
