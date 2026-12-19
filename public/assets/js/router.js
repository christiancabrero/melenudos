/**
 * Melenudos · navegación interna sin recarga («pjax»).
 *
 * Intercepta los enlaces internos, pide al servidor SOLO el fragmento de contenido
 * (cabecera `X-Melenudos-Partial: 1`) y lo coloca en `#app-content`. La barra lateral
 * y el reproductor viven fuera de ese contenedor, así que el audio no se interrumpe.
 *
 * Contrato con el servidor (ver PageRenderer):
 *   - Respuesta 200/4xx/5xx con HTML del fragmento + `X-Page-Title` (URL-encoded).
 *   - Respuesta 204 + `X-Melenudos-Location` = redirección que debemos seguir.
 *
 * Los scripts de cada página NO se ejecutan al insertarse el fragmento: las páginas
 * se inicializan escuchando el evento `melenudos:pageload` sobre `document`.
 *
 * Quedan fuera (navegación normal del navegador): formularios, enlaces con `target`,
 * `download`, `data-no-ajax`, `rel="external"`, otros orígenes, /sse/ y /stream/.
 */
(function (window, document, $) {
    'use strict';

    var Melenudos = window.Melenudos;
    var $content = $('#app-content');
    var $body = $('body');
    var inflight = null;
    var EXCLUDED_PREFIXES = ['/sse/', '/stream/', '/api/'];

    if (!$content.length || !window.history || !window.history.pushState) {
        return; // sin soporte: la web funciona igualmente con navegación completa
    }
    window.history.scrollRestoration = 'manual';
    window.history.replaceState({ scroll: 0 }, '', window.location.href);

    function isInternal(a, event) {
        if (event.isDefaultPrevented() || event.which > 1 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) { return false; }
        if (a.target && a.target !== '_self') { return false; }
        if (a.hasAttribute('download') || a.hasAttribute('data-no-ajax') || a.getAttribute('rel') === 'external') { return false; }
        if (a.origin !== window.location.origin) { return false; }
        for (var i = 0; i < EXCLUDED_PREFIXES.length; i++) {
            if (a.pathname.indexOf(EXCLUDED_PREFIXES[i]) === 0) { return false; }
        }
        // Solo cambia el ancla dentro de la misma página
        if (a.pathname === window.location.pathname && a.search === window.location.search && a.hash) { return false; }
        return true;
    }

    function setActiveNav(pathname) {
        $('.sidebar [data-nav-path]').each(function () {
            var p = $(this).attr('data-nav-path');
            var active = p === '/' ? pathname === '/' : (pathname === p || pathname.indexOf(p + '/') === 0);
            $(this).toggleClass('is-active', active);
            if (active) { $(this).attr('aria-current', 'page'); } else { $(this).removeAttr('aria-current'); }
        });
    }

    function closeSidebar() {
        $body.removeClass('sidebar-open');
        $('#sidebar-backdrop').prop('hidden', true);
        $('#menu-toggle').attr('aria-expanded', 'false');
        $('#menu-toggle-icon').attr('class', 'fa-solid fa-bars');
    }

    function render(html, xhr, url, scrollTo) {
        var title = xhr.getResponseHeader('X-Page-Title');
        if (title) { document.title = decodeURIComponent(title); }
        var csrf = xhr.getResponseHeader('X-CSRF-Token');
        if (csrf) {
            var $meta = $('meta[name="csrf-token"]');
            if ($meta.length) { $meta.attr('content', csrf); }
            else { $('<meta name="csrf-token">').attr('content', csrf).appendTo('head'); }
        }
        var fontScale = xhr.getResponseHeader('X-Font-Scale');
        var accentColor = xhr.getResponseHeader('X-Accent-Color');
        var paginationMode = xhr.getResponseHeader('X-Pagination-Mode');
        if (fontScale || accentColor) {
            var $html = $('html');
            if (fontScale) {
                $html.removeClass('font-scale-small font-scale-normal font-scale-large font-scale-xlarge')
                     .addClass('font-scale-' + fontScale);
            }
            if (accentColor) {
                $html.removeClass('accent-orange accent-emerald accent-blue accent-violet accent-rose accent-amber accent-cyan')
                     .addClass('accent-' + accentColor);
            }
        }
        if (paginationMode) {
            $body.attr('data-pagination-mode', paginationMode);
        }
        var playbackRestr = xhr.getResponseHeader('X-Playback-Restricted');
        if (playbackRestr !== null) {
            var isPlayRestr = playbackRestr === '1';
            $body.attr('data-playback-restricted', isPlayRestr ? '1' : '0')
                 .toggleClass('is-playback-restricted', isPlayRestr);
        }
        var coversRestr = xhr.getResponseHeader('X-Covers-Restricted');
        if (coversRestr !== null) {
            $body.attr('data-covers-restricted', coversRestr === '1' ? '1' : '0');
        }

        // Guardar posiciones de scroll de las columnas del explorador de directorios si existen
        var colScrolls = {};
        $('.dir-col-body').each(function (idx) {
            colScrolls['col_' + idx] = this.scrollTop;
        });

        $content.html(html);

        // Restaurar posiciones de scroll de columnas de directorio si corresponden
        $('.dir-col-body').each(function (idx) {
            if (typeof colScrolls['col_' + idx] === 'number') {
                this.scrollTop = colScrolls['col_' + idx];
            }
        });

        // Asegurar que el nodo activo de la columna 2 sea visible sin alterar el scroll global
        var $activeNode = $('.dir-col-2 .dir-node.is-active, .dir-col-1 .dir-node.is-active').last();
        if ($activeNode.length) {
            var activeEl = $activeNode[0];
            var parentCol = activeEl.closest('.dir-col-body');
            if (parentCol) {
                var offsetTop = activeEl.offsetTop - parentCol.offsetTop;
                if (offsetTop < parentCol.scrollTop || offsetTop > (parentCol.scrollTop + parentCol.clientHeight - 60)) {
                    parentCol.scrollTop = Math.max(0, offsetTop - 40);
                }
            }
        }

        setActiveNav(new URL(url, window.location.origin).pathname);
        closeSidebar();
        window.scrollTo(0, scrollTo || 0);
        $content[0].focus({ preventScroll: true });
        $(document).trigger('melenudos:pageload', [url]);
    }

    /**
     * @param {string} url
     * @param {'push'|'replace'|'none'} history  cómo registrar la navegación
     * @param {number} [scrollTo]
     */
    function load(url, history, scrollTo) {
        if (inflight) { inflight.abort(); }
        $body.addClass('is-loading');

        inflight = $.ajax({
            url: url,
            method: 'GET',
            dataType: 'html',
            cache: false,
            headers: { 'X-Melenudos-Partial': '1' }
        }).done(function (html, status, xhr) {
            var redirect = xhr.getResponseHeader('X-Melenudos-Location');
            if (xhr.status === 204 && redirect) { load(redirect, history === 'none' ? 'replace' : history, scrollTo); return; }
            if (history === 'push') { window.history.pushState({ scroll: 0 }, '', url); }
            if (history === 'replace') { window.history.replaceState({ scroll: 0 }, '', url); }
            render(html, xhr, url, scrollTo);
        }).fail(function (xhr, textStatus) {
            if (textStatus === 'abort') { return; }
            // El servidor devuelve la página de error como fragmento: se muestra igual.
            if (xhr.status >= 400 && xhr.responseText && xhr.getResponseHeader('X-Page-Title')) {
                if (history === 'push') { window.history.pushState({ scroll: 0 }, '', url); }
                render(xhr.responseText, xhr, url, 0);
                return;
            }
            // Sin conexión o respuesta inesperada: no recargamos (cortaría el audio).
            Melenudos.notify('No se pudo cargar la página. Comprueba tu conexión.', 'error');
        }).always(function () {
            inflight = null;
            $body.removeClass('is-loading');
        });
    }

    $(document).on('click', 'a[href]', function (event) {
        var a = this;
        if (!isInternal(a, event)) { return; }
        event.preventDefault();

        // Si se hace clic dentro del árbol de directorios, preservamos la posición del scroll de la página
        var keepScroll = $(a).closest('#directory-tree-explorer, .dir-explorer-grid, .dir-node, .dir-col').length > 0;
        var targetScroll = keepScroll ? window.scrollY : 0;

        // Recuerda el scroll de la página actual antes de salir
        window.history.replaceState({ scroll: window.scrollY }, '', window.location.href);
        if (a.pathname === window.location.pathname && a.search === window.location.search) {
            load(a.href, 'replace', targetScroll); // mismo destino: recarga el contenido sin duplicar historial
        } else {
            load(a.href, 'push', targetScroll);
        }
    });

    window.addEventListener('popstate', function (event) {
        if (!event.state) { return; } // cambio de ancla (#): lo gestiona el navegador
        var scroll = (event.state && event.state.scroll) || 0;
        load(window.location.href, 'none', scroll);
    });

    // Menú lateral en móvil
    $(document).on('click', '#menu-toggle', function () {
        var open = !$body.hasClass('sidebar-open');
        $body.toggleClass('sidebar-open', open);
        $('#sidebar-backdrop').prop('hidden', !open);
        $(this).attr('aria-expanded', open ? 'true' : 'false');
        $('#menu-toggle-icon').attr('class', open ? 'fa-solid fa-xmark' : 'fa-solid fa-bars');
    });
    $(document).on('click', '#sidebar-backdrop, #sidebar-close-mobile', closeSidebar);
    $(document).on('keydown', function (e) { if (e.key === 'Escape') { closeSidebar(); } });

    Melenudos.navigate = function (url) { load(url, 'push', 0); };

})(window, document, window.jQuery);
