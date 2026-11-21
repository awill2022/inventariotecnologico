/**
 * app.js — Utilidades compartidas por todas las páginas.
 */
(function () {
  'use strict';

  /** Marca o desmarca un campo con error y muestra su mensaje. */
  window.marcarError = function (campo, idError, mensaje) {
    var caja = document.getElementById(idError);
    var hayError = Boolean(mensaje);
    if (hayError) {
      campo.setAttribute('aria-invalid', 'true');
    } else {
      campo.removeAttribute('aria-invalid');
    }
    if (caja) {
      if (hayError) caja.textContent = mensaje;
      caja.hidden = !hayError;
    }
  };

  /** true si el usuario prefiere movimiento reducido. */
  window.prefiereMenosMovimiento = function () {
    return window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  };

  /* Campana de notificaciones: al abrirla se marcan como leídas */
  document.addEventListener('DOMContentLoaded', function () {
    var campana = document.getElementById('campana');
    if (!campana) return;
    var boton = campana.querySelector('.campana-btn');
    var panel = document.getElementById('campana-panel');

    function cerrar(devolverFoco) {
      panel.hidden = true;
      boton.setAttribute('aria-expanded', 'false');
      if (devolverFoco) boton.focus();
    }

    function marcarLeidas() {
      var cuerpo = new URLSearchParams({ _csrf: campana.dataset.csrf });
      fetch(campana.dataset.leer, { method: 'POST', body: cuerpo, credentials: 'same-origin' })
        .then(function (r) { return r.ok; })
        .then(function (ok) {
          if (!ok) return;
          var n = campana.querySelector('.campana-n');
          if (n) n.remove();
          boton.setAttribute('aria-label', 'Notificaciones: sin novedades');
        })
        .catch(function () {});
    }

    boton.addEventListener('click', function () {
      if (!panel.hidden) { cerrar(false); return; }
      panel.hidden = false;
      boton.setAttribute('aria-expanded', 'true');
      // Las nuevas se siguen viendo resaltadas hasta recargar
      if (campana.querySelector('.campana-n')) marcarLeidas();
    });

    document.addEventListener('click', function (e) {
      if (!panel.hidden && !campana.contains(e.target)) cerrar(false);
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && !panel.hidden) cerrar(true);
    });
  });

  /* Menú del encabezado en celulares */
  document.addEventListener('DOMContentLoaded', function () {
    var boton = document.querySelector('.menu-toggle');
    var menu = document.getElementById('menu-principal');
    var velo = document.getElementById('menu-scrim');
    if (!boton || !menu) return;

    function estaAbierto() {
      return boton.getAttribute('aria-expanded') === 'true';
    }

    function abrir() {
      menu.classList.add('is-open');
      if (velo) velo.classList.add('is-visible');
      boton.setAttribute('aria-expanded', 'true');
    }

    /* devolverFoco: true cuando se cierra con Escape, para no perder la posición del teclado */
    function cerrar(devolverFoco) {
      if (!estaAbierto()) return;
      menu.classList.remove('is-open');
      if (velo) velo.classList.remove('is-visible');
      boton.setAttribute('aria-expanded', 'false');
      if (devolverFoco) boton.focus();
    }

    boton.addEventListener('click', function () {
      if (estaAbierto()) cerrar(false);
      else abrir();
    });

    menu.querySelectorAll('a').forEach(function (enlace) {
      enlace.addEventListener('click', function () { cerrar(false); });
    });

    // Tocar fuera del menú (sobre el velo) lo cierra sin activar lo que hay debajo
    if (velo) velo.addEventListener('click', function () { cerrar(false); });

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && estaAbierto()) cerrar(true);
    });

    // Si la pantalla crece hasta mostrar la navegación completa, el menú desplegable deja de existir
    var escritorio = window.matchMedia('(min-width: 901px)');
    var alCambiar = function (mq) { if (mq.matches) cerrar(false); };
    if (escritorio.addEventListener) escritorio.addEventListener('change', alCambiar);
    else if (escritorio.addListener) escritorio.addListener(alCambiar);
  });
})();
