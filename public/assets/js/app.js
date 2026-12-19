/**
 * Melenudos · arranque de la interfaz.
 * Cada página/módulo se engancha a `melenudos:pageload` (se dispara tras la carga inicial
 * y tras cada navegación interna) para inicializarse sobre el contenido recién insertado.
 */
(function (window, document, $) {
    'use strict';

    $(function () {
        $(document).trigger('melenudos:pageload', [window.location.href]);
    });

})(window, document, window.jQuery);
