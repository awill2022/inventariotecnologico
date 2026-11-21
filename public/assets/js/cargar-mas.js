/**
 * cargar-mas.js — «Cargar más» de los listados del panel (partials/paginacion.php).
 *
 * En vez de cambiar de página, pide la tanda siguiente con ?parcial=1 (el servidor responde solo el
 * contenido, sin barra lateral) y agrega sus filas al contenedor [data-carga-lista] de la página.
 * Así cada consulta a la base trae pocas filas y la persona no pierde lo que ya estaba viendo.
 * Sin JavaScript, o si la petición falla, el enlace abre la página siguiente de forma normal.
 */
(function () {
  'use strict';

  if (!window.fetch || !window.DOMParser) return;

  // Sin JavaScript el bloque ofrece «Volver al principio»; con «Cargar más» no hace falta
  function limpiar(nav) {
    nav.querySelectorAll('[data-sin-js]').forEach(function (el) { el.remove(); });
  }
  document.querySelectorAll('[data-paginacion]').forEach(function (nav) {
    if (new URLSearchParams(location.search).get('pagina') <= 1) limpiar(nav);
  });

  document.addEventListener('click', function (e) {
    var boton = e.target.closest && e.target.closest('a[data-cargar-mas]');
    if (!boton || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0) return;

    var nav = boton.closest('[data-paginacion]');
    var lista = document.querySelector('[data-carga-lista]');
    if (!nav || !lista) return;
    e.preventDefault();
    if (boton.getAttribute('aria-busy') === 'true') return;

    var url = new URL(boton.href, location.href);
    var pedido = new URL(url);
    pedido.searchParams.set('parcial', '1');

    var texto = boton.textContent;
    boton.setAttribute('aria-busy', 'true');
    boton.classList.add('is-cargando');
    boton.textContent = 'Cargando…';

    fetch(pedido.toString(), { credentials: 'same-origin', headers: { 'X-Requested-With': 'fetch' } })
      .then(function (r) {
        // Si la sesión venció, el servidor redirige al login: mejor ir a la página normal
        if (!r.ok || r.redirected) throw new Error('respuesta ' + r.status);
        return r.text();
      })
      .then(function (html) {
        var doc = new DOMParser().parseFromString(html, 'text/html');
        var nuevas = doc.querySelector('[data-carga-lista]');
        if (!nuevas) throw new Error('sin filas');

        var primera = null;
        Array.prototype.slice.call(nuevas.children).forEach(function (fila) {
          var copia = document.importNode(fila, true);
          lista.appendChild(copia);
          if (!primera) primera = copia;
        });

        var siguiente = doc.querySelector('[data-paginacion]');
        if (siguiente) {
          siguiente = document.importNode(siguiente, true);
          limpiar(siguiente);
          // Ya están todas las tandas a la vista: el resumen cuenta desde la primera fila
          var info = siguiente.querySelector('[data-paginacion-info]');
          if (info) {
            info.innerHTML = 'Mostrando <strong>' + siguiente.dataset.hasta + '</strong> de ' + siguiente.dataset.total;
          }
          nav.replaceWith(siguiente);
          var mas = siguiente.querySelector('a[data-cargar-mas]');
          if (!mas && info) {
            info.textContent = 'Se muestran los ' + siguiente.dataset.total + ' resultados.';
          }
        } else {
          nav.remove();
        }

        // El foco pasa a la primera fila nueva, para seguir leyendo desde ahí con el teclado o el lector
        if (primera) {
          primera.setAttribute('tabindex', '-1');
          primera.focus({ preventScroll: false });
        }
        document.dispatchEvent(new CustomEvent('cargar-mas:listo', { detail: { filas: nuevas.children.length } }));
      })
      .catch(function () {
        // Plan B: la página siguiente completa
        location.href = url.toString();
      })
      .finally(function () {
        if (document.body.contains(boton)) {
          boton.removeAttribute('aria-busy');
          boton.classList.remove('is-cargando');
          boton.textContent = texto;
        }
      });
  });
})();
