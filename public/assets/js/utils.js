/**
 * Melenudos · utilidades globales (espacio de nombres `Melenudos`).
 * Requiere jQuery. Sin dependencias adicionales.
 */
(function (window, $) {
    'use strict';

    var Melenudos = window.Melenudos = window.Melenudos || {};

    /** Token CSRF de la página (se envía en la cabecera X-CSRF-Token de toda petición que modifica estado). */
    Melenudos.csrfToken = function () {
        return $('meta[name="csrf-token"]').attr('content') || '';
    };

    /**
     * Muestra un aviso breve no bloqueante.
     * @param {string} message  texto (se inserta como texto, nunca como HTML)
     * @param {'info'|'error'} [type]
     */
    Melenudos.notify = function (message, type) {
        var $toast = $('<div class="toast"></div>')
            .toggleClass('toast-error', type === 'error')
            .text(message)
            .appendTo('#toast-area');
        window.setTimeout(function () {
            $toast.fadeOut(200, function () { $toast.remove(); });
        }, 4500);
    };
    Melenudos.toast = Melenudos.notify;

    /** Formatea segundos como m:ss o h:mm:ss. */
    Melenudos.formatTime = function (seconds) {
        seconds = Math.max(0, Math.floor(Number(seconds) || 0));
        var h = Math.floor(seconds / 3600);
        var m = Math.floor((seconds % 3600) / 60);
        var s = seconds % 60;
        var ss = (s < 10 ? '0' : '') + s;
        return h > 0 ? h + ':' + (m < 10 ? '0' : '') + m + ':' + ss : m + ':' + ss;
    };

    // CSRF automático para todas las peticiones AJAX de mismo origen que no sean de solo lectura.
    $.ajaxPrefilter(function (options, original, jqXHR) {
        var method = (options.type || 'GET').toUpperCase();
        if (['GET', 'HEAD', 'OPTIONS'].indexOf(method) === -1 && !options.crossDomain) {
            jqXHR.setRequestHeader('X-CSRF-Token', Melenudos.csrfToken());
        }
    });

})(window, window.jQuery);
