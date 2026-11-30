/*
 * "Cargando datos…" mientras se espera la página siguiente.
 *
 * Las páginas se arman en el servidor: mientras llega la siguiente, el
 * navegador deja la actual quieta y parece que el clic no hizo nada (el
 * dashboard llegó a tardar 10 s al entrar después de un rato sin uso,
 * 2026-11-30). Al seguir un enlace del sitio o enviar un formulario, si la
 * página siguiente no llegó en DEMORA ms aparece un aviso encima.
 *
 * No se muestra para: enlaces que abren otra pestaña o descargan (target,
 * download, PDF, respaldos, registros), anclas de la misma página, clics con
 * Ctrl/Cmd/Shift o con la rueda, ni lo marcado con data-sin-cargando. Si al
 * final no hubo navegación (una descarga que no se reconoció), se quita solo.
 */
(function () {
    'use strict';
    var DEMORA = 500;          // ms: lo que llega antes no muestra nada
    var TOPE = 45000;          // ms: si no hubo navegación, se quita solo
    // lo que devuelve un archivo en vez de una página (Content-Disposition)
    var DESCARGA = /(\.pdf|\.csv|\.xlsx|\.zip|\.gz|\.sqlite)(\?|$)|_download\.php|_pdf\.php|_photo\.php|normativa_planilla\.php|dashboard_report\.php|\/student\/(ficha_estudio|informe)\.php|[?&]descargar/i;
    var temporizador = null;
    var tope = null;
    var capa = null;

    function crear() {
        if (capa) return capa;
        var estilo = document.createElement('style');
        estilo.textContent =
            '#cargando-datos{position:fixed;inset:0;z-index:9997;display:flex;align-items:center;justify-content:center;' +
            'background:rgba(0,0,0,0.25);opacity:0;transition:opacity .15s;cursor:progress}' +
            '#cargando-datos.visible{opacity:1}' +
            '#cargando-datos .caja{display:flex;align-items:center;gap:.7rem;padding:.9rem 1.3rem;border-radius:.6rem;' +
            'background:var(--color-surface,#fff);color:var(--color-text,#111);box-shadow:0 10px 40px rgba(0,0,0,.25);font-size:.95rem}' +
            '#cargando-datos .giro{width:1.2rem;height:1.2rem;border-radius:50%;border:3px solid currentColor;' +
            'border-right-color:transparent;animation:cargando-giro .8s linear infinite;opacity:.7}' +
            '@keyframes cargando-giro{to{transform:rotate(360deg)}}' +
            '@media (prefers-reduced-motion:reduce){#cargando-datos .giro{animation:none}}';
        document.head.appendChild(estilo);
        capa = document.createElement('div');
        capa.id = 'cargando-datos';
        capa.setAttribute('role', 'status');
        capa.setAttribute('aria-live', 'polite');
        capa.innerHTML = '<div class="caja"><span class="giro" aria-hidden="true"></span><span>Cargando datos…</span></div>';
        return capa;
    }

    function mostrar() {
        var c = crear();
        if (!c.parentNode) document.body.appendChild(c);
        // un cuadro después, para que la transición se vea
        requestAnimationFrame(function () { c.classList.add('visible'); });
        tope = setTimeout(quitar, TOPE);
    }

    function quitar() {
        clearTimeout(temporizador);
        clearTimeout(tope);
        temporizador = tope = null;
        if (capa && capa.parentNode) {
            capa.classList.remove('visible');
            capa.parentNode.removeChild(capa);
        }
    }

    function esperar() {
        if (temporizador) return;
        temporizador = setTimeout(mostrar, DEMORA);
    }

    function navega(a) {
        if (!a || a.hasAttribute('download') || a.hasAttribute('data-sin-cargando')) return false;
        if (a.target && a.target !== '_self') return false;
        var href = a.getAttribute('href') || '';
        if (href === '' || href.charAt(0) === '#' || /^(javascript|mailto|tel):/i.test(href)) return false;
        var url;
        try { url = new URL(a.href, location.href); } catch (e) { return false; }
        if (url.origin !== location.origin) return false;
        // misma página, otra ancla
        if (url.pathname === location.pathname && url.search === location.search && url.hash !== '') return false;
        return !DESCARGA.test(url.pathname + url.search);
    }

    document.addEventListener('click', function (e) {
        if (e.defaultPrevented || e.button !== 0 || e.ctrlKey || e.metaKey || e.shiftKey || e.altKey) return;
        var a = e.target.closest ? e.target.closest('a[href]') : null;
        if (navega(a)) esperar();
    });

    // submit llega solo si el formulario de verdad se envía (un confirm()
    // cancelado o un preventDefault de otro script no lo muestran)
    document.addEventListener('submit', function (e) {
        var f = e.target;
        if (e.defaultPrevented || !f || f.hasAttribute('data-sin-cargando')) return;
        if (f.target && f.target !== '_self') return;
        var accion = f.getAttribute('action') || location.href;
        if (DESCARGA.test(accion)) return;
        esperar();
    });

    // volver con el botón Atrás deja la página como estaba (bfcache): sin aviso
    window.addEventListener('pageshow', quitar);
})();
