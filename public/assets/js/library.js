/**
 * Melenudos · Interacciones de Biblioteca Musical (Módulos 2 y 3):
 * - Colapso / fijación persistente del menú lateral (100% ancho disponible)
 * - Buscador global y formularios de filtrado GET vía navegación interna (PJAX)
 * - Auto-filtrado al cambiar selectores de género, formato, filas o parámetros técnicos
 * - Conmutación en vivo y persistencia de las 21 columnas técnicas (estilo Cog)
 * - Inspector modal de metadatos técnicos (`GET /api/canciones/{id}`)
 * - Telemetría en tiempo real del escáner en `/admin` (`GET /api/escaner/estado`)
 */
(function (window, document, $) {
    'use strict';

    var Melenudos = window.Melenudos = window.Melenudos || {};
    var STORAGE_COLS_KEY = 'melenudos.tech_columns.v1';
    var STORAGE_SIDEBAR_KEY = 'melenudos.sidebar_collapsed.v1';
    var scanPollTimer = null;

    // 1. Menú lateral colapsable y fijable como expandido
    function applySidebarState(collapsed) {
        $('body').toggleClass('sidebar-collapsed', !!collapsed);
        var $btn = $('#sidebar-collapse-toggle');
        var $icon = $('#sidebar-collapse-icon');
        if ($btn.length) {
            $btn.attr('aria-expanded', collapsed ? 'false' : 'true');
            $btn.attr('title', collapsed
                ? 'Expandir y fijar menú lateral'
                : 'Colapsar menú lateral (100% ancho)');
        }
        if ($icon.length) {
            $icon.toggleClass('fa-angles-left', !collapsed)
                 .toggleClass('fa-angles-right', !!collapsed);
        }
    }

    try {
        if (window.localStorage.getItem(STORAGE_SIDEBAR_KEY) === '1') {
            applySidebarState(true);
        }
    } catch (e) { /* sin localStorage */ }

    $(document).on('click', '#sidebar-collapse-toggle', function () {
        var nextCollapsed = !$('body').hasClass('sidebar-collapsed');
        applySidebarState(nextCollapsed);
        try {
            window.localStorage.setItem(STORAGE_SIDEBAR_KEY, nextCollapsed ? '1' : '0');
        } catch (e) { /* sin localStorage */ }
    });

    // 2. Buscador global en la barra superior (navegación PJAX sin cortar el audio)
    $(document).on('submit', '#topbar-search-form', function (event) {
        var q = $.trim($('#topbar-search-input').val() || '');
        var targetUrl = q !== '' ? ('/canciones?q=' + encodeURIComponent(q)) : '/canciones';
        if (typeof Melenudos.navigate === 'function') {
            event.preventDefault();
            Melenudos.navigate(targetUrl);
        }
    });

    // 3. Envío PJAX y auto-filtrado al cambiar selectores (Género, Formato, Filas, Orden…)
    function submitFilterForm($form) {
        if (!$form || !$form.length) { return; }
        var action = $form.attr('action') || window.location.pathname;
        var pairs = $form.serializeArray();
        var clean = [];
        for (var i = 0; i < pairs.length; i++) {
            var val = $.trim(pairs[i].value || '');
            if (val !== '') {
                clean.push(encodeURIComponent(pairs[i].name) + '=' + encodeURIComponent(val));
            }
        }
        var url = action + (clean.length ? ('?' + clean.join('&')) : '');
        if (typeof Melenudos.navigate === 'function') {
            Melenudos.navigate(url);
        } else {
            window.location.href = url;
        }
    }

    $(document).on('submit', '#tech-filter-form, .js-get-filter-form', function (event) {
        if (typeof Melenudos.navigate === 'function') {
            event.preventDefault();
            submitFilterForm($(this));
        }
    });

    $(document).on('change', '.js-auto-filter', function () {
        submitFilterForm($(this).closest('form'));
    });

    // 4. Desplegar / ocultar panel de filtros técnicos avanzados
    $(document).on('click', '.js-toggle-filters', function () {
        var $btn = $(this);
        var $panel = $('#tech-filter-panel');
        if (!$panel.length) { return; }
        var isHidden = $panel.prop('hidden');
        $panel.prop('hidden', !isHidden);
        $btn.attr('aria-expanded', isHidden ? 'true' : 'false');
    });

    // 5. Desplegar / ocultar selector de columnas técnicas (estilo Cog)
    $(document).on('click', '.js-toggle-col-picker', function (event) {
        event.stopPropagation();
        var $btn = $(this);
        var $menu = $('#col-picker-menu');
        if (!$menu.length) { return; }
        var isHidden = $menu.prop('hidden');
        $menu.prop('hidden', !isHidden);
        $btn.attr('aria-expanded', isHidden ? 'true' : 'false');
    });

    $(document).on('click', '#col-picker-menu', function (event) {
        event.stopPropagation();
    });

    $(document).on('click', function () {
        var $menu = $('#col-picker-menu');
        if ($menu.length && !$menu.prop('hidden')) {
            $menu.prop('hidden', true);
            $('.js-toggle-col-picker').attr('aria-expanded', 'false');
        }
    });

    // 6. Mostrar u ocultar columnas en la tabla técnica y persistir selección
    function applyColumnVisibility(colKey, visible) {
        $('#cog-tech-table [data-col="' + colKey + '"]').prop('hidden', !visible);
    }

    function collectVisibleColumns() {
        var cols = [];
        $('[data-col-toggle]').each(function () {
            if (this.checked) {
                cols.push($(this).attr('data-col-toggle'));
            }
        });
        if (cols.indexOf('title') === -1) {
            cols.unshift('title');
        }
        return cols;
    }

    $(document).on('change', '[data-col-toggle]', function () {
        var colKey = $(this).attr('data-col-toggle');
        var visible = !!this.checked;
        applyColumnVisibility(colKey, visible);

        var cols = collectVisibleColumns();
        try {
            window.localStorage.setItem(STORAGE_COLS_KEY, JSON.stringify(cols));
        } catch (e) { /* sin localStorage */ }

        if (Melenudos.csrfToken && Melenudos.csrfToken() !== '') {
            $.ajax({
                url: '/api/preferencias/columnas',
                method: 'POST',
                dataType: 'json',
                data: { columns: cols }
            });
        }
    });

    // 7. Inspector modal de metadatos técnicos (`GET /api/canciones/{id}`)
    function closeTrackModal() {
        $('#track-info-modal').prop('hidden', true);
    }

    $(document).on('click', '.js-close-track-modal', closeTrackModal);
    $(document).on('click', '#track-info-modal', function (event) {
        if (event.target === this) {
            closeTrackModal();
        }
    });
    $(document).on('keydown', function (event) {
        if (event.key === 'Escape') {
            closeTrackModal();
        }
    });

    $(document).on('click', '.js-track-info', function () {
        var trackId = $(this).attr('data-track-id');
        var $modal = $('#track-info-modal');
        if (!trackId || !$modal.length) { return; }

        $.ajax({
            url: '/api/canciones/' + encodeURIComponent(trackId),
            method: 'GET',
            dataType: 'json'
        }).done(function (res) {
            if (!res || !res.track) { return; }
            var t = res.track;

            $('#ti-format-badge').text((t.format || 'AUDIO') + (t.is_lossless ? ' · LOSSLESS' : ''));
            $('#ti-title').text(t.title || '—');
            $('#ti-artist').text(t.artist_name || '—');
            $('#ti-album').text(t.album_title || '—');
            $('#ti-album-artist').text(t.album_artist || '—');
            $('#ti-genre').text(t.genre || '—');

            var yc = [];
            if (t.year) { yc.push(t.year); }
            if (t.country && t.country !== '—') { yc.push(t.country); }
            $('#ti-year-country').text(yc.length ? yc.join(' · ') : '—');

            $('#ti-track-disc').text((t.track_number || '—') + ' / Disco ' + (t.disc_number || 1));
            $('#ti-duration').text((t.duration_formatted || '0:00') + ' (' + Number(t.duration || 0).toFixed(2) + ' s)');
            $('#ti-format-codec').text((t.format || '—') + ' / ' + (t.codec || '—'));
            $('#ti-bitrate').text(t.bitrate_formatted || '—');
            $('#ti-sample-rate').text(t.sample_rate_formatted || '—');
            $('#ti-bit-depth').text(t.bit_depth_formatted || '—');
            $('#ti-channels').text(t.channels_formatted || '—');
            $('#ti-file-size').text(t.file_size_formatted || '—');
            $('#ti-created-at').text(t.created_at || '—');
            $('#ti-stats').text((t.play_count || 0) + ' reprod. · ' + Number(t.avg_rating || 0).toFixed(1) + ' ★');
            $('#ti-embedded-cover').text(t.has_embedded_cover ? 'Sí (extraída a caché)' : 'No');
            $('#ti-file-path').text(t.file_path || '—');
            $('#ti-file-hash').text(t.file_hash || '—');

            var $coverBox = $('#ti-cover-box').empty();
            if (t.cover_url) {
                $('<img>').attr('src', t.cover_url).attr('alt', '').appendTo($coverBox);
            } else {
                $('<i class="fa-solid fa-compact-disc" aria-hidden="true"></i>').appendTo($coverBox);
            }

            $modal.prop('hidden', false);
        }).fail(function () {
            Melenudos.notify('No se pudieron cargar los metadatos técnicos de la pista.', 'error');
        });
    });

    // 8. Telemetría en vivo del escáner en `/admin`
    function stopScanPolling() {
        if (scanPollTimer) {
            window.clearInterval(scanPollTimer);
            scanPollTimer = null;
        }
    }

    function pollScannerStatus() {
        var $box = $('#admin-scanner-status');
        if (!$box.length) {
            stopScanPolling();
            return;
        }

        $.ajax({
            url: '/api/escaner/estado',
            method: 'GET',
            dataType: 'json',
            cache: false
        }).done(function (data) {
            if (!data) { return; }
            var running = !!data.is_running;
            $box.attr('data-scan-running', running ? '1' : '0');
            $('#scan-state-badge')
                .text(running ? 'Escaneando…' : 'En espera')
                .toggleClass('badge-degraded', running)
                .toggleClass('badge-ok', !running);
            $('#scan-start-btn').prop('disabled', running);

            if (data.latest_job) {
                var j = data.latest_job;
                $('#scan-status-text').text(j.status || '');
                $('#scan-percent-text').text(Number(j.progress_percent || 0).toFixed(1) + '%');
                $('#scan-progress-bar').attr('value', j.progress_percent || 0);
                $('#scan-found').text(j.files_found || 0);
                $('#scan-processed').text(j.files_processed || 0);
                $('#scan-skipped').text(j.files_skipped || 0);
                $('#scan-added-updated').text((j.tracks_added || 0) + ' / ' + (j.tracks_updated || 0));
                $('#scan-errored').text(j.files_errored || 0);
                $('#scan-elapsed').text((Number(j.execution_ms || 0) / 1000).toFixed(2) + ' s');
            }

            if (!running) {
                stopScanPolling();
            }
        });
    }

    $(document).on('melenudos:pageload', function () {
        stopScanPolling();
        var $box = $('#admin-scanner-status');
        if ($box.length && $box.attr('data-scan-running') === '1') {
            scanPollTimer = window.setInterval(pollScannerStatus, 2000);
        }
        clearMultiSelection();
        initInfiniteScroll();
    });

    // 9. Filtrado interactivo multi-álbum en la ficha de artista (`/artistas/{id}`)
    function applyArtistAlbumFilter() {
        var $grid = $('#artist-albums-grid');
        if (!$grid.length) { return; }

        var selectedIds = [];
        $grid.find('.js-artist-album-filter.is-selected-filter').each(function () {
            var id = parseInt($(this).attr('data-album-id') || '0', 10);
            if (id > 0) {
                selectedIds.push(id);
            }
        });

        var $rows = $('#artist-tracks-tbody .js-artist-track-row');
        var $clearBtn = $('#artist-clear-album-filter');
        var $status = $('#artist-tracks-filter-status');

        if (selectedIds.length === 0) {
            $rows.prop('hidden', false);
            $clearBtn.prop('hidden', true);
            $status.text('Mostrando todas las ' + $rows.length + ' pistas del artista');
            return;
        }

        var visibleCount = 0;
        $rows.each(function () {
            var rowAlbumId = parseInt($(this).attr('data-album-id') || '0', 10);
            var match = selectedIds.indexOf(rowAlbumId) !== -1;
            this.hidden = !match;
            if (match) { visibleCount++; }
        });

        $clearBtn.prop('hidden', false);
        $status.text(
            'Filtrado por ' + selectedIds.length + ' '
            + (selectedIds.length === 1 ? 'álbum seleccionado' : 'álbumes seleccionados')
            + ' (' + visibleCount + ' ' + (visibleCount === 1 ? 'pista visible' : 'pistas visibles') + ')'
        );
    }

    $(document).on('click', '.js-album-filter-trigger', function (event) {
        event.preventDefault();
        event.stopPropagation();
        var $card = $(this).closest('.js-artist-album-filter');
        if (!$card.length) { return; }
        $card.toggleClass('is-selected-filter');
        applyArtistAlbumFilter();
    });

    $(document).on('click', '#artist-clear-album-filter', function (event) {
        event.preventDefault();
        $('#artist-albums-grid .js-artist-album-filter').removeClass('is-selected-filter');
        applyArtistAlbumFilter();
    });

    // 10. Selección múltiple en las 4 vistas (lazo rectangular con ratón, clic mantenido y toque largo móvil)
    var $lassoSvg = $('#selection-lasso-svg');
    var lassoRect = document.getElementById('selection-lasso-rect');
    var $selBar = $('#selection-action-bar');
    var $selCount = $('#selection-count');

    var lassoActive = false;
    var lassoStarted = false;
    var startX = 0;
    var startY = 0;
    var holdTimer = null;
    var suppressNextClick = false;

    function updateSelectionBar() {
        var $selected = $('.selectable-item.is-multi-selected');
        var count = $selected.length;
        if (count > 0) {
            $selCount.text(count + ' ' + (count === 1 ? 'elemento seleccionado' : 'elementos seleccionados'));
            $selBar.prop('hidden', false);
        } else {
            $selBar.prop('hidden', true);
        }
    }

    function clearMultiSelection() {
        $('.selectable-item.is-multi-selected').removeClass('is-multi-selected');
        updateSelectionBar();
    }

    function collectSelectedPayload() {
        var trackIds = [];
        var albumIds = [];
        var artistIds = [];
        var dirPaths = [];

        $('.selectable-item.is-multi-selected').each(function () {
            if (this.hidden || $(this).closest('[hidden]').length) { return; }
            var $el = $(this);
            var tId = parseInt($el.attr('data-track-id') || '0', 10);
            var alId = parseInt($el.attr('data-album-id') || '0', 10);
            var arId = parseInt($el.attr('data-artist-id') || '0', 10);
            var dPath = $el.attr('data-dir-path') || '';

            if (tId > 0) { trackIds.push(tId); }
            else if (alId > 0) { albumIds.push(alId); }
            else if (arId > 0) { artistIds.push(arId); }
            else if (dPath !== '') { dirPaths.push(dPath); }
        });

        return {
            track_ids: trackIds,
            album_ids: albumIds,
            artist_ids: artistIds,
            dir_paths: dirPaths
        };
    }

    $('#selection-clear').on('click', clearMultiSelection);

    $('#selection-play-now').on('click', function () {
        if (Melenudos.player) {
            Melenudos.player.playNow(collectSelectedPayload());
            clearMultiSelection();
        }
    });

    $('#selection-play-next').on('click', function () {
        if (Melenudos.player) {
            Melenudos.player.playNext(collectSelectedPayload());
            clearMultiSelection();
        }
    });

    $('#selection-enqueue').on('click', function () {
        if (Melenudos.player) {
            Melenudos.player.enqueue(collectSelectedPayload());
            clearMultiSelection();
        }
    });

    $('#selection-add-playlist').on('click', function () {
        var payload = collectSelectedPayload();
        var ids = payload.track_ids || [];
        if (!ids.length) {
            Melenudos.notify('Selecciona canciones para añadir a una lista.', 'warn');
            return;
        }
        openAddToPlaylistModal(ids);
    });

    // Cmd/Ctrl + clic o clic mantenido (450 ms) en escritorio sobre cualquier elemento seleccionable
    $(document).on('click', '.selectable-item', function (event) {
        if (suppressNextClick) {
            event.preventDefault();
            event.stopPropagation();
            suppressNextClick = false;
            return;
        }
        if (event.metaKey || event.ctrlKey || event.shiftKey) {
            event.preventDefault();
            event.stopPropagation();
            $(this).toggleClass('is-multi-selected');
            updateSelectionBar();
        }
    });

    $(document).on('dragstart', function (e) {
        if ($(e.target).closest('.js-queue-item-draggable, .js-queue-row-reorder, .js-reorderable-row, .js-queue-drag-handle, .js-track-drag-handle').length) {
            return;
        }
        if (lassoActive || $(e.target).closest('.selectable-item').length) {
            e.preventDefault();
            return false;
        }
    });

    $(document).on('mousedown', '#app-content', function (event) {
        if (event.which !== 1) { return; }
        if ($(event.target).closest('button, input, select, textarea, .icon-btn, .card-mini-btn, .card-play-btn, .js-queue-drag-handle, .js-track-drag-handle, .js-star-rating, .queue-item, #current-queue-table').length) {
            return;
        }

        // Si se inicia arrastre sobre una tarjeta, evitamos la selección nativa de texto
        if (window.getSelection) {
            window.getSelection().removeAllRanges();
        }

        startX = event.clientX;
        startY = event.clientY;
        lassoActive = true;
        lassoStarted = false;

        var $item = $(event.target).closest('.selectable-item');
        if ($item.length && !$item.closest('#current-queue-table, .queue-drawer-body').length) {
            if (holdTimer) { window.clearTimeout(holdTimer); }
            holdTimer = window.setTimeout(function () {
                if (lassoActive && !lassoStarted) {
                    $item.toggleClass('is-multi-selected');
                    updateSelectionBar();
                    suppressNextClick = true;
                    lassoActive = false;
                }
            }, 380);
        }
    });

    $(document).on('mousemove', function (event) {
        if (!lassoActive) { return; }
        var dx = Math.abs(event.clientX - startX);
        var dy = Math.abs(event.clientY - startY);

        if (!lassoStarted && (dx > 5 || dy > 5)) {
            lassoStarted = true;
            if (window.getSelection) {
                window.getSelection().removeAllRanges();
            }
            if (holdTimer) {
                window.clearTimeout(holdTimer);
                holdTimer = null;
            }
            if (!event.metaKey && !event.ctrlKey && !event.shiftKey) {
                $('.selectable-item.is-multi-selected').removeClass('is-multi-selected');
            }
            $lassoSvg.prop('hidden', false);
        }

        if (!lassoStarted || !lassoRect) { return; }

        var left = Math.min(startX, event.clientX);
        var top = Math.min(startY, event.clientY);
        var width = Math.abs(event.clientX - startX);
        var height = Math.abs(event.clientY - startY);

        lassoRect.setAttribute('x', String(left));
        lassoRect.setAttribute('y', String(top));
        lassoRect.setAttribute('width', String(width));
        lassoRect.setAttribute('height', String(height));

        var right = left + width;
        var bottom = top + height;

        $('.selectable-item').each(function () {
            if (this.hidden || $(this).closest('[hidden]').length || $(this).closest('#current-queue-table, .queue-drawer-body').length) { return; }
            var r = this.getBoundingClientRect();
            var intersects = !(r.right < left || r.left > right || r.bottom < top || r.top > bottom);
            if (intersects) {
                $(this).addClass('is-multi-selected');
            } else if (!event.metaKey && !event.ctrlKey && !event.shiftKey) {
                $(this).removeClass('is-multi-selected');
            }
        });
        updateSelectionBar();
    });

    $(document).on('mouseup', function () {
        if (holdTimer) {
            window.clearTimeout(holdTimer);
            holdTimer = null;
        }
        if (lassoStarted) {
            suppressNextClick = true;
            window.setTimeout(function () { suppressNextClick = false; }, 120);
        }
        lassoActive = false;
        lassoStarted = false;
        $lassoSvg.prop('hidden', true);
    });

    // Toque largo (480 ms) en dispositivos móviles / táctiles
    var touchHoldTimer = null;
    var touchStartPos = { x: 0, y: 0 };

    $(document).on('touchstart', '.selectable-item', function (event) {
        if ($(event.target).closest('button, input, select, .icon-btn, .card-hover-actions').length) {
            return;
        }
        var touch = event.originalEvent && event.originalEvent.touches ? event.originalEvent.touches[0] : null;
        if (!touch) { return; }
        touchStartPos.x = touch.clientX;
        touchStartPos.y = touch.clientY;
        var $item = $(this);

        if (touchHoldTimer) { window.clearTimeout(touchHoldTimer); }
        touchHoldTimer = window.setTimeout(function () {
            $item.toggleClass('is-multi-selected');
            updateSelectionBar();
            suppressNextClick = true;
        }, 480);
    });

    $(document).on('touchmove touchend touchcancel', function (event) {
        if (!touchHoldTimer) { return; }
        if (event.type === 'touchmove') {
            var touch = event.originalEvent && event.originalEvent.touches ? event.originalEvent.touches[0] : null;
            if (touch && (Math.abs(touch.clientX - touchStartPos.x) > 12 || Math.abs(touch.clientY - touchStartPos.y) > 12)) {
                window.clearTimeout(touchHoldTimer);
                touchHoldTimer = null;
            }
        } else {
            window.clearTimeout(touchHoldTimer);
            touchHoldTimer = null;
        }
    });

    // 11. Scroll infinito opcional en vistas paginadas (`body[data-pagination-mode="infinite"]`)
    var infiniteLoading = false;
    var infiniteObserver = null;

    function loadNextInfinitePage(nextUrl) {
        if (infiniteLoading || !nextUrl) { return; }
        infiniteLoading = true;

        $.ajax({
            url: nextUrl,
            method: 'GET',
            dataType: 'html',
            headers: { 'X-Melenudos-Partial': '1' }
        }).done(function (html) {
            var $parsed = $('<div>').html(html);

            var $newRows = $parsed.find('#cog-tech-table tbody tr');
            if ($newRows.length && $('#cog-tech-table tbody').length) {
                $('#cog-tech-table tbody').append($newRows);
            } else {
                var $newCards = $parsed.find('.media-grid').first().children('.media-card');
                if ($newCards.length && $('.media-grid').first().length) {
                    $('.media-grid').first().append($newCards);
                }
            }

            var $newPagination = $parsed.find('.pagination').first();
            if ($newPagination.length) {
                $('.pagination').first().replaceWith($newPagination);
            } else {
                $('.pagination').remove();
            }

            infiniteLoading = false;
            initInfiniteScroll();
        }).fail(function () {
            infiniteLoading = false;
        });
    }

    function initInfiniteScroll() {
        if (infiniteObserver) {
            infiniteObserver.disconnect();
            infiniteObserver = null;
        }
        if ($('body').attr('data-pagination-mode') !== 'infinite') {
            return;
        }
        var $nextLink = $('.pagination .js-pagination-next').first();
        if (!$nextLink.length || !('IntersectionObserver' in window)) {
            return;
        }
        var nextUrl = $nextLink.attr('href');
        var navEl = $('.pagination')[0];
        if (!navEl || !nextUrl) { return; }

        infiniteObserver = new window.IntersectionObserver(function (entries) {
            entries.forEach(function (entry) {
                if (entry.isIntersecting) {
                    loadNextInfinitePage(nextUrl);
                }
            });
        }, { rootMargin: '280px' });

        infiniteObserver.observe(navEl);
    }

    initInfiniteScroll();

    // 11. Ordenación interactiva de columnas en tablas de datos (.data-table th.is-sortable)
    $(document).on('click', '.data-table th.is-sortable', function () {
        var $th = $(this);
        var $table = $th.closest('.data-table');
        var $tbody = $table.find('tbody').first();
        var colIndex = $th.index();
        var sortType = $th.attr('data-sort-type') || 'text'; // 'text' | 'num' | 'time'
        var isAsc = $th.hasClass('is-sorted-asc');
        var nextAsc = !isAsc;

        $table.find('th.is-sortable').removeClass('is-sorted-asc is-sorted-desc');
        $table.find('th .sort-indicator i').attr('class', 'fa-solid fa-sort');

        $th.addClass(nextAsc ? 'is-sorted-asc' : 'is-sorted-desc');
        $th.find('.sort-indicator i').attr('class', nextAsc ? 'fa-solid fa-arrow-up-wide-short' : 'fa-solid fa-arrow-down-wide-short');

        var rows = $tbody.find('tr').get();
        rows.sort(function (a, b) {
            var valA = $(a).children('td').eq(colIndex).text().trim();
            var valB = $(b).children('td').eq(colIndex).text().trim();

            if (sortType === 'num') {
                var numA = parseFloat(valA.replace(/[^0-9.-]/g, '')) || 0;
                var numB = parseFloat(valB.replace(/[^0-9.-]/g, '')) || 0;
                return nextAsc ? (numA - numB) : (numB - numA);
            }

            if (sortType === 'fav') {
                var isFavA = $(a).children('td').eq(colIndex).find('.js-toggle-like.is-liked').length ? 1 : 0;
                var isFavB = $(b).children('td').eq(colIndex).find('.js-toggle-like.is-liked').length ? 1 : 0;
                return nextAsc ? (isFavA - isFavB) : (isFavB - isFavA);
            }

            if (sortType === 'rating') {
                var rateA = parseInt($(a).children('td').eq(colIndex).find('.js-star-rating').attr('data-current-rating') || '0', 10);
                var rateB = parseInt($(b).children('td').eq(colIndex).find('.js-star-rating').attr('data-current-rating') || '0', 10);
                if (!rateA && !rateB) {
                    rateA = parseFloat(valA.replace(/[^0-9.-]/g, '')) || 0;
                    rateB = parseFloat(valB.replace(/[^0-9.-]/g, '')) || 0;
                }
                return nextAsc ? (rateA - rateB) : (rateB - rateA);
            }

            if (sortType === 'time') {
                var secA = parseDurationSeconds(valA);
                var secB = parseDurationSeconds(valB);
                return nextAsc ? (secA - secB) : (secB - secA);
            }

            return nextAsc
                ? valA.localeCompare(valB, undefined, { numeric: true, sensitivity: 'base' })
                : valB.localeCompare(valA, undefined, { numeric: true, sensitivity: 'base' });
        });

        $.each(rows, function (_idx, row) {
            $tbody.append(row);
        });
    });

    function parseDurationSeconds(str) {
        if (!str || str === '—') return 0;
        var parts = str.split(':').map(function (p) { return parseInt(p, 10) || 0; });
        if (parts.length === 3) return parts[0] * 3600 + parts[1] * 60 + parts[2];
        if (parts.length === 2) return parts[0] * 60 + parts[1];
        return parseFloat(str) || 0;
    }

    // 12. Barra vertical Abecedario (A-Z) para scroll rápido en móvil (solo visible al hacer scroll)
    var alphabetChars = ['#', 'A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M', 'N', 'O', 'P', 'Q', 'R', 'S', 'T', 'U', 'V', 'W', 'X', 'Y', 'Z'];
    var $scrubber = null;
    var $bubble = null;
    var scrubberHideTimer = null;
    var scrubberBarHideTimer = null;

    function buildMobileAzScrubber() {
        if ($('#mobile-az-scrubber').length) {
            $('#mobile-az-scrubber').remove();
        }
        if ($('#az-scrubber-bubble').length) {
            $('#az-scrubber-bubble').remove();
        }

        if (window.innerWidth > 800 || $('body').attr('data-pagination-mode') !== 'infinite') {
            return;
        }

        var $items = $('.media-grid .media-card, #cog-tech-table tbody tr');
        if ($items.length < 8) {
            return;
        }

        $scrubber = $('<div class="mobile-az-scrubber" id="mobile-az-scrubber" aria-hidden="true"></div>');
        $bubble = $('<div class="az-scrubber-bubble" id="az-scrubber-bubble" hidden></div>');

        alphabetChars.forEach(function (ch) {
            var $letter = $('<span class="az-letter" data-char="' + ch + '">' + ch + '</span>');
            $scrubber.append($letter);
        });

        $('body').append($scrubber).append($bubble);
    }

    function showScrubberTemporarily() {
        var $bar = $('#mobile-az-scrubber');
        if (!$bar.length) {
            buildMobileAzScrubber();
            $bar = $('#mobile-az-scrubber');
        }
        if (!$bar.length) return;

        $bar.addClass('is-visible');
        clearTimeout(scrubberBarHideTimer);
        scrubberBarHideTimer = setTimeout(function () {
            $bar.removeClass('is-visible');
        }, 1300);
    }

    function updateActiveScrubberLetterFromScroll() {
        var $bar = $('#mobile-az-scrubber');
        if (!$bar.length) return;
        var $items = $('.media-grid .media-card, #cog-tech-table tbody tr');
        var activeChar = null;

        $items.each(function () {
            var rect = this.getBoundingClientRect();
            if (rect.bottom > 70) {
                var $el = $(this);
                var $titleEl = $el.find('.media-card-title, [data-col="title"]');
                var title = $titleEl.length ? $.trim($titleEl.text()) : $.trim($el.attr('data-album-title') || '');
                if (title) {
                    var first = title.charAt(0).toUpperCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
                    activeChar = /^[A-Z]$/.test(first) ? first : '#';
                }
                return false;
            }
        });

        if (activeChar) {
            $bar.find('.az-letter').removeClass('is-active');
            $bar.find('.az-letter[data-char="' + activeChar + '"]').addClass('is-active');
        }
    }

    function scrollToChar(ch) {
        var targetCh = ch.toUpperCase();
        var $items = $('.media-grid .media-card, #cog-tech-table tbody tr');
        var $found = null;

        $items.each(function () {
            var $el = $(this);
            var title = '';
            var $titleEl = $el.find('.media-card-title, [data-col="title"]');
            if ($titleEl.length) {
                title = $.trim($titleEl.text());
            } else {
                title = $.trim($el.attr('data-album-title') || $el.text());
            }
            if (!title) return true;

            var first = title.charAt(0).toUpperCase();
            first = first.normalize('NFD').replace(/[\u0300-\u036f]/g, '');

            if (targetCh === '#') {
                if (!/^[A-Z]$/.test(first)) {
                    $found = $el;
                    return false;
                }
            } else if (first === targetCh) {
                $found = $el;
                return false;
            }
        });

        if ($found && $found.length) {
            $found[0].scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    }

    $(window).on('scroll', function () {
        if (window.innerWidth <= 800 && $('body').attr('data-pagination-mode') === 'infinite') {
            showScrubberTemporarily();
            updateActiveScrubberLetterFromScroll();
        }
    });

    $(document).on('touchstart mousedown', '.az-letter', function (e) {
        e.preventDefault();
        showScrubberTemporarily();
        var ch = $(this).attr('data-char');
        if (!ch) return;

        $('.az-letter').removeClass('is-active');
        $(this).addClass('is-active');

        if ($bubble) {
            $bubble.text(ch).addClass('is-active').prop('hidden', false);
            clearTimeout(scrubberHideTimer);
            scrubberHideTimer = setTimeout(function () {
                $bubble.removeClass('is-active').prop('hidden', true);
            }, 1000);
        }

        scrollToChar(ch);
    });

    $(document).on('touchmove', '.mobile-az-scrubber', function (e) {
        showScrubberTemporarily();
        var touch = e.originalEvent.touches ? e.originalEvent.touches[0] : null;
        if (!touch) return;
        var el = document.elementFromPoint(touch.clientX, touch.clientY);
        if (!el) return;
        var $target = $(el).closest('.az-letter');
        if ($target.length) {
            var ch = $target.attr('data-char');
            if (ch && !$target.hasClass('is-active')) {
                $('.az-letter').removeClass('is-active');
                $target.addClass('is-active');
                if ($bubble) {
                    $bubble.text(ch).addClass('is-active').prop('hidden', false);
                    clearTimeout(scrubberHideTimer);
                    scrubberHideTimer = setTimeout(function () {
                        $bubble.removeClass('is-active').prop('hidden', true);
                    }, 1000);
                }
                scrollToChar(ch);
            }
        }
    });

    $(window).on('resize', function () {
        buildMobileAzScrubber();
    });

    $(document).on('melenudos:pageload', function () {
        buildMobileAzScrubber();
    });

    // 13. Modales generales y confirmación de borrado
    $(document).on('click', '.js-close-modal', function () {
        $(this).closest('.modal-backdrop').prop('hidden', true);
    });

    $(document).on('click', '.modal-backdrop', function (e) {
        if (e.target === this) {
            $(this).prop('hidden', true);
        }
    });

    $(document).on('click', '.js-open-create-playlist', function () {
        $('#create-playlist-modal').prop('hidden', false);
        $('#new-pl-name').trigger('focus');
    });

    $(document).on('submit', 'form[data-confirm]', function (e) {
        var msg = $(this).attr('data-confirm') || '¿Estás seguro?';
        if (!window.confirm(msg)) {
            e.preventDefault();
            return false;
        }
    });

    // 14. Favoritos y valoraciones interactivas
    $(document).on('click', '.js-toggle-like', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var $btn = $(this);
        var trackId = parseInt($btn.attr('data-track-id') || '0', 10);
        if (!trackId) return;

        var token = Melenudos.csrfToken ? Melenudos.csrfToken() : '';
        $.ajax({
            url: '/api/canciones/' + encodeURIComponent(trackId) + '/favorito',
            method: 'POST',
            dataType: 'json',
            headers: token ? { 'X-CSRF-Token': token } : {}
        }).done(function (res) {
            if (!res || res.status !== 'ok') return;
            var isLiked = !!res.is_liked;
            $('.js-toggle-like[data-track-id="' + trackId + '"]').each(function () {
                $(this).toggleClass('is-liked', isLiked);
                $(this).find('i').attr('class', isLiked ? 'fa-solid fa-heart' : 'fa-regular fa-heart');
                $(this).attr('title', isLiked ? 'Quitar de favoritos' : 'Añadir a favoritos');
            });

            // Si es la pista en curso en la barra de reproducción
            var $playerLike = $('#player-like-btn');
            if ($playerLike.attr('data-track-id') === String(trackId)) {
                $playerLike.toggleClass('is-liked', isLiked);
                $('#player-like-icon').attr('class', isLiked ? 'fa-solid fa-heart' : 'fa-regular fa-heart');
            }

            $(document).trigger('melenudos:track-liked', [{ trackId: trackId, isLiked: isLiked }]);

            Melenudos.notify(isLiked ? 'Canción añadida a favoritos.' : 'Canción eliminada de favoritos.', 'info');
        }).fail(function () {
            Melenudos.notify('Inicia sesión para gestionar tus favoritos.', 'warn');
        });
    });

    // Valoración interactiva 1 a 5 estrellas
    $(document).on('click', '.js-rate-star', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var $star = $(this);
        var $widget = $star.closest('.js-star-rating');
        var trackId = parseInt($widget.attr('data-track-id') || '0', 10);
        var clickedRating = parseInt($star.attr('data-rating') || '0', 10);
        var currentRating = parseInt($widget.attr('data-current-rating') || '0', 10);

        // Si se pulsa la misma estrella que ya tenía asignada, se retira la valoración (0)
        var newRating = (clickedRating === currentRating) ? 0 : clickedRating;

        var token = Melenudos.csrfToken ? Melenudos.csrfToken() : '';
        $.ajax({
            url: '/api/canciones/' + encodeURIComponent(trackId) + '/valorar',
            method: 'POST',
            dataType: 'json',
            data: { rating: newRating },
            headers: token ? { 'X-CSRF-Token': token } : {}
        }).done(function (res) {
            if (!res || res.status !== 'ok') return;
            var applied = parseInt(res.user_rating || '0', 10);
            $('.js-star-rating[data-track-id="' + trackId + '"]').each(function () {
                $(this).attr('data-current-rating', applied);
                $(this).find('.js-rate-star').each(function () {
                    var sVal = parseInt($(this).attr('data-rating') || '0', 10);
                    var isStarred = sVal <= applied;
                    $(this).toggleClass('is-starred', isStarred);
                    $(this).find('i').attr('class', isStarred ? 'fa-solid fa-star' : 'fa-regular fa-star');
                });
            });

            $(document).trigger('melenudos:track-rated', [{ trackId: trackId, rating: applied }]);

            // Sincronizar con el reproductor inferior si coincide la pista activa
            if (Melenudos.player && typeof Melenudos.player.getState === 'function') {
                var pState = Melenudos.player.getState();
                var cur = (pState && pState.queue) ? pState.queue[pState.queueIndex] : null;
                if (cur && Number(cur.id) === Number(trackId)) {
                    cur.rating = applied;
                    cur.user_rating = applied;
                    var $playerStars = $('#player-star-rating');
                    if ($playerStars.length) {
                        $playerStars.attr('data-current-rating', applied);
                        $playerStars.find('.js-rate-star').each(function () {
                            var sVal = parseInt($(this).attr('data-rating') || '0', 10);
                            var isStarred = sVal <= applied;
                            $(this).toggleClass('is-starred', isStarred);
                            $(this).find('i').attr('class', isStarred ? 'fa-solid fa-star' : 'fa-regular fa-star');
                        });
                    }
                }
            }

            Melenudos.notify(
                applied > 0
                    ? 'Pista valorada con ' + applied + ' ' + (applied === 1 ? 'estrella' : 'estrellas') + '.'
                    : 'Valoración retirada.',
                'info'
            );
        }).fail(function () {
            Melenudos.notify('Inicia sesión para valorar canciones.', 'warn');
        });
    });

    // 15. Diálogo global para añadir canciones a lista de reproducción existente o nueva
    var pendingPlaylistTrackIds = [];

    function openAddToPlaylistModal(trackIds) {
        pendingPlaylistTrackIds = Array.isArray(trackIds) ? trackIds : [trackIds];
        var $modal = $('#add-to-playlist-modal');
        var $list = $('#playlist-modal-user-lists').empty().append('<p class="muted">Cargando listas…</p>');
        $modal.removeAttr('hidden').css('display', 'grid');

        $.ajax({
            url: '/api/listas',
            method: 'GET',
            dataType: 'json'
        }).done(function (res) {
            $list.empty();
            var pls = (res && Array.isArray(res.playlists)) ? res.playlists : [];
            if (!pls.length) {
                $list.append('<p class="muted">No tienes listas aún. Crea una abajo:</p>');
                return;
            }
            pls.forEach(function (p) {
                var $item = $('<div class="playlist-modal-item" role="button" tabindex="0">')
                    .attr('data-playlist-id', p.id)
                    .append($('<strong>').text(p.name))
                    .append($('<span class="muted mono">').text(p.track_count + ' pistas'));
                $list.append($item);
            });
        }).fail(function () {
            $list.html('<p class="muted">Inicia sesión para añadir canciones a listas de reproducción.</p>');
        });
    }

    function closeAddToPlaylistModal() {
        $('#add-to-playlist-modal').attr('hidden', '').css('display', 'none');
        pendingPlaylistTrackIds = [];
    }

    Melenudos.openAddToPlaylistModal = openAddToPlaylistModal;
    Melenudos.closeAddToPlaylistModal = closeAddToPlaylistModal;

    $(document).on('click', '.js-close-playlist-modal', function () {
        closeAddToPlaylistModal();
    });

    $(document).on('click', '#add-to-playlist-modal', function (e) {
        if (e.target === this) {
            closeAddToPlaylistModal();
        }
    });

    // Modal de creación de usuario en administración
    $(document).on('click', '.js-open-user-modal', function (e) {
        e.preventDefault();
        $('#admin-create-user-modal').removeAttr('hidden').css('display', 'grid');
        $('#new-u-username').trigger('focus');
    });

    $(document).on('click', '.js-close-user-modal', function () {
        $('#admin-create-user-modal').attr('hidden', '').css('display', 'none');
    });

    $(document).on('click', '#admin-create-user-modal', function (e) {
        if (e.target === this) {
            $('#admin-create-user-modal').attr('hidden', '').css('display', 'none');
        }
    });

    $(document).on('click', '.js-add-to-playlist', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var $btn = $(this);
        var trackId = parseInt($btn.attr('data-track-id') || $btn.closest('[data-track-id]').attr('data-track-id') || '0', 10);
        var albumId = parseInt($btn.attr('data-album-id') || $btn.closest('[data-album-id]').attr('data-album-id') || '0', 10);
        var artistId = parseInt($btn.attr('data-artist-id') || $btn.closest('[data-artist-id]').attr('data-artist-id') || '0', 10);
        var dirPath = $btn.attr('data-dir-path') || '';

        if (trackId > 0) {
            openAddToPlaylistModal([trackId]);
            return;
        }

        if (albumId > 0 || artistId > 0 || dirPath) {
            var params = {};
            if (albumId > 0) params.album_ids = String(albumId);
            if (artistId > 0) params.artist_ids = String(artistId);
            if (dirPath) params.dir_paths = JSON.stringify([dirPath]);

            $.getJSON('/api/reproductor/resolver-cola', params).done(function (res) {
                var tracks = (res && Array.isArray(res.tracks)) ? res.tracks : [];
                if (!tracks.length) {
                    Melenudos.notify('No se encontraron pistas para añadir a la lista.', 'warn');
                    return;
                }
                var ids = tracks.map(function (t) { return t.id; });
                openAddToPlaylistModal(ids);
            }).fail(function () {
                Melenudos.notify('Error al resolver pistas para la lista.', 'error');
            });
            return;
        }
    });

    // Añadir todo el álbum o artista a favoritos desde la carátula
    $(document).on('click', '.js-toggle-like-album', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var albumId = parseInt($(this).attr('data-album-id') || '0', 10);
        if (!albumId) return;
        var $btn = $(this);
        $.getJSON('/api/reproductor/resolver-cola', { album_ids: String(albumId) }).done(function (res) {
            var tracks = (res && Array.isArray(res.tracks)) ? res.tracks : [];
            if (!tracks.length) return;
            var token = typeof Melenudos.csrfToken === 'function' ? Melenudos.csrfToken() : Melenudos.csrfToken;
            var promises = tracks.map(function (t) {
                return $.ajax({
                    url: '/api/canciones/' + encodeURIComponent(t.id) + '/favorito',
                    method: 'POST',
                    dataType: 'json',
                    data: { liked: 1 },
                    headers: token ? { 'X-CSRF-Token': token } : {}
                });
            });
            Promise.all(promises).then(function () {
                $btn.find('i').attr('class', 'fa-solid fa-heart is-liked');
                Melenudos.notify('Álbum añadido a favoritos (' + tracks.length + ' canciones).', 'info');
            }).catch(function () {
                Melenudos.notify('Inicia sesión para gestionar tus favoritos.', 'warn');
            });
        });
    });

    $(document).on('click', '.js-toggle-like-artist', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var artistId = parseInt($(this).attr('data-artist-id') || '0', 10);
        if (!artistId) return;
        var $btn = $(this);
        $.getJSON('/api/reproductor/resolver-cola', { artist_ids: String(artistId) }).done(function (res) {
            var tracks = (res && Array.isArray(res.tracks)) ? res.tracks : [];
            if (!tracks.length) return;
            var token = typeof Melenudos.csrfToken === 'function' ? Melenudos.csrfToken() : Melenudos.csrfToken;
            var promises = tracks.map(function (t) {
                return $.ajax({
                    url: '/api/canciones/' + encodeURIComponent(t.id) + '/favorito',
                    method: 'POST',
                    dataType: 'json',
                    data: { liked: 1 },
                    headers: token ? { 'X-CSRF-Token': token } : {}
                });
            });
            Promise.all(promises).then(function () {
                $btn.find('i').attr('class', 'fa-solid fa-heart is-liked');
                Melenudos.notify('Artista añadido a favoritos (' + tracks.length + ' canciones).', 'info');
            }).catch(function () {
                Melenudos.notify('Inicia sesión para gestionar tus favoritos.', 'warn');
            });
        });
    });

    $(document).on('click', '.playlist-modal-item', function () {
        var playlistId = parseInt($(this).attr('data-playlist-id') || '0', 10);
        if (!playlistId || !pendingPlaylistTrackIds.length) return;

        var token = typeof Melenudos.csrfToken === 'function' ? Melenudos.csrfToken() : Melenudos.csrfToken;
        $.ajax({
            url: '/api/listas/' + encodeURIComponent(playlistId) + '/pistas',
            method: 'POST',
            dataType: 'json',
            data: {
                track_ids: pendingPlaylistTrackIds,
                _csrf: token
            },
            headers: token ? { 'X-CSRF-Token': token } : {}
        }).done(function (res) {
            closeAddToPlaylistModal();
            var added = res ? (res.added_count || 0) : 0;
            Melenudos.notify(
                added > 0
                    ? added + (added === 1 ? ' pista añadida' : ' pistas añadidas') + ' a la lista.'
                    : 'Las pistas seleccionadas ya estaban en esa lista.',
                'info'
            );
        }).fail(function () {
            Melenudos.notify('No se pudieron añadir las pistas a la lista.', 'error');
        });
    });

    $('#playlist-modal-new-form').on('submit', function (e) {
        e.preventDefault();
        var name = $.trim($('#pl-modal-new-name').val() || '');
        if (!name) return;

        var token = typeof Melenudos.csrfToken === 'function' ? Melenudos.csrfToken() : Melenudos.csrfToken;
        $.ajax({
            url: '/api/listas/crear',
            method: 'POST',
            dataType: 'json',
            data: {
                name: name,
                track_ids: pendingPlaylistTrackIds,
                _csrf: token
            },
            headers: token ? { 'X-CSRF-Token': token } : {}
        }).done(function (res) {
            closeAddToPlaylistModal();
            $('#pl-modal-new-name').val('');
            var added = res ? (res.added_count || 0) : 0;
            Melenudos.notify('Lista «' + name + '» creada con ' + added + ' pistas.', 'info');
            if (window.location.pathname === '/listas' && typeof Melenudos.navigate === 'function') {
                Melenudos.navigate('/listas');
            }
        }).fail(function () {
            Melenudos.notify('No se pudo crear la lista.', 'error');
        });
    });

    // Guardar la cola en reproducción desde el modal
    $(document).on('click', '.js-modal-save-current-queue', function () {
        var pState = Melenudos.player ? Melenudos.player.getState() : null;
        var queue = (pState && Array.isArray(pState.queue)) ? pState.queue : [];
        if (!queue.length) {
            Melenudos.notify('La cola de reproducción está vacía.', 'warn');
            return;
        }
        pendingPlaylistTrackIds = queue.map(function (t) { return t.id; });
        var defaultName = 'Cola (' + queue.length + ' ' + (queue.length === 1 ? 'pista' : 'pistas') + ')';
        $('#pl-modal-new-name').val(defaultName).focus();
        Melenudos.notify('Cola cargada para guardar (' + queue.length + ' pistas). Confirma el nombre y pulsa "Crear y añadir".', 'info');
    });

    // Envío por AJAX del diálogo "Nueva lista" sin recargar página (no interrumpe el audio)
    $(document).on('submit', '#create-playlist-dialog-form', function (e) {
        e.preventDefault();
        var $f = $(this);
        var name = $.trim($f.find('input[name="name"]').val() || '');
        var desc = $.trim($f.find('textarea[name="description"]').val() || '');
        var isPub = $f.find('input[name="is_public"]').is(':checked') ? 1 : 0;
        if (!name) return;

        var token = Melenudos.csrfToken ? Melenudos.csrfToken() : '';
        $.ajax({
            url: '/api/listas/crear',
            method: 'POST',
            dataType: 'json',
            data: { name: name, description: desc, is_public: isPub },
            headers: token ? { 'X-CSRF-Token': token } : {}
        }).done(function (res) {
            $('#create-playlist-modal').prop('hidden', true);
            $f[0].reset();
            Melenudos.notify('Lista «' + name + '» creada correctamente.', 'info');
            if (typeof Melenudos.navigate === 'function') {
                Melenudos.navigate('/listas');
            }
        }).fail(function (xhr) {
            var msg = (xhr.responseJSON && xhr.responseJSON.error) || 'No se pudo crear la lista.';
            Melenudos.notify(msg, 'error');
        });
    });

    // Guardar la cola actual en /listas sin recargar página
    $(document).on('submit', '#save-current-queue-form', function (e) {
        e.preventDefault();
        var name = $.trim($('#save-queue-name').val() || '');
        if (!name) return;
        var pState = Melenudos.player ? Melenudos.player.getState() : null;
        var queue = (pState && Array.isArray(pState.queue)) ? pState.queue : [];
        if (!queue.length) {
            Melenudos.notify('La cola de reproducción está vacía.', 'warn');
            return;
        }
        var trackIds = queue.map(function (t) { return t.id; });
        var token = Melenudos.csrfToken ? Melenudos.csrfToken() : '';
        $.ajax({
            url: '/api/listas/crear',
            method: 'POST',
            dataType: 'json',
            data: { name: name, track_ids: trackIds },
            headers: token ? { 'X-CSRF-Token': token } : {}
        }).done(function () {
            $('#save-queue-name').val('');
            Melenudos.notify('Lista «' + name + '» guardada con ' + trackIds.length + ' pistas.', 'info');
            if (typeof Melenudos.navigate === 'function') {
                Melenudos.navigate('/listas');
            }
        }).fail(function () {
            Melenudos.notify('Error al guardar la cola como lista.', 'error');
        });
    });

    function escapeHtmlText(str) {
        return String(str || '').replace(/[&<>"']/g, function (m) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[m];
        });
    }

    function renderPlaylistsCurrentQueue() {
        var $wraps = $('.js-full-queue-container, #playlists-current-queue-content, #full-queue-content');
        if (!$wraps.length) return;
        var pState = Melenudos.player ? Melenudos.player.getState() : null;
        var queue = (pState && Array.isArray(pState.queue)) ? pState.queue : [];

        // Si la cola en memoria está vacía, intentar recuperar de localStorage
        if (!queue.length) {
            try {
                for (var k = 0; k < window.localStorage.length; k++) {
                    var lKey = window.localStorage.key(k);
                    if (lKey && lKey.indexOf('mel_player_state_') === 0) {
                        var rawState = window.localStorage.getItem(lKey);
                        if (rawState) {
                            var p = JSON.parse(rawState);
                            if (p && Array.isArray(p.queue) && p.queue.length > 0) {
                                queue = p.queue;
                                if (Melenudos.player && typeof Melenudos.player.setQueue === 'function') {
                                    Melenudos.player.setQueue(queue, p.current_track_id);
                                }
                                break;
                            }
                        }
                    }
                }
            } catch (_e) {}
        }

        var $sub = $('#playlists-queue-subtitle, #queue-subtitle, .js-queue-subtitle');
        if ($sub.length) {
            $sub.text(queue.length + (queue.length === 1 ? ' pista en cola' : ' pistas en cola') + ' actualmente.');
        }
        var $submitBtn = $('#save-queue-submit-btn');
        if ($submitBtn.length) {
            $submitBtn.prop('disabled', queue.length === 0);
        }

        if (!queue.length) {
            // Si el servidor ya renderizó una tabla con pistas, no la sobreescribimos
            if ($wraps.find('#current-queue-table tbody tr').length > 0) {
                return;
            }
            $wraps.html('<p class="muted field-hint">La cola de reproducción está vacía. Añade canciones, álbumes o listas para reproducir.</p>');
            return;
        }

        var curIdx = (pState && typeof pState.queueIndex === 'number') ? pState.queueIndex : 0;
        var isPlaying = (pState && !!pState.isPlaying);
        var currentQuality = (pState && typeof pState.quality === 'number') ? pState.quality : 0;

        var html = '<div class="table-wrap"><table class="data-table" id="current-queue-table"><thead><tr>'
            + '<th class="col-track-num">#</th>'
            + '<th class="col-cover">Cover</th>'
            + '<th class="col-play-actions">Play</th>'
            + '<th>Título</th>'
            + '<th>Artista</th>'
            + '<th>Álbum</th>'
            + '<th>Formato</th>'
            + '<th>kHz</th>'
            + '<th>Bitrate</th>'
            + '<th>Fav</th>'
            + '<th>Valoración</th>'
            + '<th>Playflow</th>'
            + '<th>Duración</th>'
            + '<th class="col-actions">Acciones</th>'
            + '</tr></thead><tbody>';

        queue.forEach(function (t, i) {
            if (!t) return;
            var isCur = (i === curIdx);
            var isPlayingNow = isCur && isPlaying;
            var artistHtml = t.artist_id
                ? '<a href="/artistas/' + t.artist_id + '" class="table-link">' + escapeHtmlText(t.artist_name || 'Desconocido') + '</a>'
                : escapeHtmlText(t.artist_name || 'Desconocido');
            var albumHtml = t.album_id
                ? '<a href="/albumes/' + t.album_id + '" class="table-link">' + escapeHtmlText(t.album_title || 'Desconocido') + '</a>'
                : escapeHtmlText(t.album_title || 'Desconocido');

            var ratingVal = parseInt(t.rating || t.user_rating || 0, 10);
            var starHtml = '<td><div class="star-rating-widget js-star-rating" data-track-id="' + t.id + '" data-current-rating="' + ratingVal + '" title="Valorar de 1 a 5 estrellas">';
            for (var s = 1; s <= 5; s++) {
                var isStarred = (s <= ratingVal);
                starHtml += '<button type="button" class="star-btn js-rate-star' + (isStarred ? ' is-starred' : '') + '" data-rating="' + s + '" aria-label="' + s + ' estrellas">'
                    + '<i class="' + (isStarred ? 'fa-solid' : 'fa-regular') + ' fa-star"></i>'
                    + '</button>';
            }
            starHtml += '</div></td>';

            var playActionBtn = isPlayingNow
                ? '<button type="button" class="icon-btn icon-btn-sm js-queue-play-btn is-playing-track" data-queue-index="' + i + '" data-track-id="' + t.id + '" title="Pausar reproducción" aria-label="Pausar"><i class="fa-solid fa-pause"></i></button>'
                : (isCur
                    ? '<button type="button" class="icon-btn icon-btn-sm js-queue-play-btn" data-queue-index="' + i + '" data-track-id="' + t.id + '" title="Reanudar reproducción" aria-label="Reanudar"><i class="fa-solid fa-play"></i></button>'
                    : '<button type="button" class="icon-btn icon-btn-sm js-queue-play-btn" data-queue-index="' + i + '" data-track-id="' + t.id + '" title="Reproducir" aria-label="Reproducir"><i class="fa-solid fa-play"></i></button>');

            var coverInner = t.cover_url
                ? '<img src="' + escapeHtmlText(t.cover_url) + '" alt="Portada" loading="lazy">'
                : '<span class="table-cover-thumb-fallback"><i class="fa-solid fa-music"></i></span>';
            var coverLink = t.album_id
                ? '<a href="/albumes/' + t.album_id + '" class="table-cover-thumb" title="Ver álbum">' + coverInner + '</a>'
                : '<span class="table-cover-thumb">' + coverInner + '</span>';

            var formatBadge = '<span class="badge badge-subtle">' + escapeHtmlText((t.format || 'MP3').toUpperCase()) + '</span>';
            var sampleRateText = t.sample_rate_formatted || (t.sample_rate ? (Math.round(t.sample_rate / 100) / 10 + ' kHz') : '—');
            var bitrateText = (currentQuality > 0)
                ? (currentQuality + ' kbps')
                : (t.bitrate_formatted || (t.bitrate ? Math.round(t.bitrate / 1000) + ' kbps' : '—'));

            var numValHtml = (isCur && isPlayingNow)
                ? '<i class="fa-solid fa-volume-high accent-text" aria-hidden="true"></i>'
                : String(i + 1);

            html += '<tr class="selectable-item js-queue-row-reorder' + (isCur ? ' is-current-row is-playing-item' : '') + '" draggable="true" data-queue-index="' + i + '" data-track-id="' + t.id + '">'
                + '<td class="col-track-num mono muted js-queue-drag-handle" role="button" title="Arrastra para reordenar la cola">'
                + '<span class="queue-num-val">' + numValHtml + '</span>'
                + '<span class="queue-drag-grip"><i class="fa-solid fa-grip-vertical"></i></span>'
                + '</td>'
                + '<td class="col-cover">' + coverLink + '</td>'
                + '<td class="col-play-actions">' + playActionBtn + '</td>'
                + '<td class="col-title"><strong>' + escapeHtmlText(t.title || 'Sin título') + '</strong></td>'
                + '<td class="muted">' + artistHtml + '</td>'
                + '<td class="muted">' + albumHtml + '</td>'
                + '<td>' + formatBadge + '</td>'
                + '<td class="mono muted">' + escapeHtmlText(sampleRateText) + '</td>'
                + '<td class="mono muted">' + escapeHtmlText(bitrateText) + '</td>'
                + '<td><button type="button" class="icon-btn icon-btn-sm js-toggle-like' + (t.is_liked ? ' is-liked' : '') + '" data-track-id="' + t.id + '" title="Favorito"><i class="' + (t.is_liked ? 'fa-solid fa-heart' : 'fa-regular fa-heart') + '"></i></button></td>'
                + starHtml
                + '<td><button type="button" class="icon-btn icon-btn-sm js-playflow-add-track" data-track-id="' + t.id + '" title="Añadir a Playflow"><i class="fa-solid fa-tower-broadcast"></i></button></td>'
                + '<td class="mono muted">' + escapeHtmlText(t.duration_formatted || '') + '</td>'
                + '<td class="col-actions"><div class="inline-controls">'
                + '<button type="button" class="icon-btn icon-btn-sm js-add-to-playlist" data-track-id="' + t.id + '" title="Añadir a lista personalizada"><i class="fa-solid fa-folder-plus"></i></button>'
                + '<button type="button" class="icon-btn icon-btn-sm btn-danger-ghost js-current-queue-remove" data-queue-index="' + i + '" title="Quitar de la cola"><i class="fa-solid fa-xmark"></i></button>'
                + '</div></td>'
                + '</tr>';
        });
        html += '</tbody></table></div>';
        $wraps.html(html);
        if (Melenudos.player && typeof Melenudos.player.updateDetailedQueueActiveRow === 'function') {
            Melenudos.player.updateDetailedQueueActiveRow();
        }
    }

    $(document).on('melenudos:pageload melenudos:queue-changed', function () {
        renderPlaylistsCurrentQueue();
    });

    $(document).on('melenudos:playback-state-changed', function () {
        if ($('#current-queue-table').length) {
            if (Melenudos.player && typeof Melenudos.player.updateDetailedQueueActiveRow === 'function') {
                Melenudos.player.updateDetailedQueueActiveRow();
            }
        } else {
            renderPlaylistsCurrentQueue();
        }
    });

    window.addEventListener('storage', function (e) {
        if (e.key && e.key.indexOf('mel_player_state_') === 0) {
            renderPlaylistsCurrentQueue();
        }
    });

    // ── Expansión en línea de géneros, álbumes y artistas en biblioteca visual ──
    $(document).on('click', '.js-expand-genres', function (e) {
        e.preventDefault();
        var $btn = $(this);
        var isExp = $btn.attr('aria-expanded') === 'true';
        var count = parseInt($btn.attr('data-count') || '0', 10);
        var initial = parseInt($btn.attr('data-initial') || '16', 10);
        var $extras = $('.genre-pill-extra');

        if (isExp) {
            $extras.attr('hidden', 'hidden').prop('hidden', true);
            $btn.attr('aria-expanded', 'false').removeClass('is-expanded');
            $btn.find('i').attr('class', 'fa-solid fa-chevron-down');
            $btn.find('.js-expand-genres-text').text('Ver todos (' + count + ')');
        } else {
            $extras.removeAttr('hidden').prop('hidden', false);
            $btn.attr('aria-expanded', 'true').addClass('is-expanded');
            $btn.find('i').attr('class', 'fa-solid fa-chevron-up');
            $btn.find('.js-expand-genres-text').text('Ver menos (' + initial + ')');
        }
    });

    $(document).on('click', '.js-expand-albums', function (e) {
        e.preventDefault();
        var $btn = $(this);
        var isExp = $btn.attr('aria-expanded') === 'true';
        var count = parseInt($btn.attr('data-count') || '0', 10);
        var initial = parseInt($btn.attr('data-initial') || '12', 10);
        var $extras = $('.album-card-extra');

        if (isExp) {
            $extras.attr('hidden', 'hidden').prop('hidden', true);
            $btn.attr('aria-expanded', 'false').removeClass('is-expanded');
            $btn.find('i').attr('class', 'fa-solid fa-chevron-down');
            $btn.find('.js-expand-albums-text').text('Ver todos (' + count + ')');
        } else {
            $extras.removeAttr('hidden').prop('hidden', false);
            $btn.attr('aria-expanded', 'true').addClass('is-expanded');
            $btn.find('i').attr('class', 'fa-solid fa-chevron-up');
            $btn.find('.js-expand-albums-text').text('Ver menos (' + initial + ')');
        }
    });

    $(document).on('click', '.js-expand-artists', function (e) {
        e.preventDefault();
        var $btn = $(this);
        var isExp = $btn.attr('aria-expanded') === 'true';
        var count = parseInt($btn.attr('data-count') || '0', 10);
        var initial = parseInt($btn.attr('data-initial') || '12', 10);
        var $extras = $('.artist-card-extra');

        if (isExp) {
            $extras.attr('hidden', 'hidden').prop('hidden', true);
            $btn.attr('aria-expanded', 'false').removeClass('is-expanded');
            $btn.find('i').attr('class', 'fa-solid fa-chevron-down');
            $btn.find('.js-expand-artists-text').text('Ver todos (' + count + ')');
        } else {
            $extras.removeAttr('hidden').prop('hidden', false);
            $btn.attr('aria-expanded', 'true').addClass('is-expanded');
            $btn.find('i').attr('class', 'fa-solid fa-chevron-up');
            $btn.find('.js-expand-artists-text').text('Ver menos (' + initial + ')');
        }
    });

    // Quitar pista de la vista completa de la cola
    $(document).on('click', '.js-current-queue-remove', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var idx = parseInt($(this).attr('data-queue-index'), 10);
        if (Melenudos.player && typeof Melenudos.player.removeFromQueue === 'function') {
            Melenudos.player.removeFromQueue(idx);
            renderPlaylistsCurrentQueue();
        }
    });

    // Reordenar arrastrando en la tabla de la cola actual
    var dragQueueSrcIdx = null;
    var $draggedQueueRow = null;

    $(document).on('dragstart', '#current-queue-table .js-queue-row-reorder', function (e) {
        if ($(e.target).closest('button, input, select, textarea, a').length) {
            e.preventDefault();
            return false;
        }
        $draggedQueueRow = $(this);
        dragQueueSrcIdx = parseInt($(this).attr('data-queue-index'), 10);
        $(this).addClass('is-dragging');
        if (e.originalEvent && e.originalEvent.dataTransfer) {
            e.originalEvent.dataTransfer.effectAllowed = 'move';
            e.originalEvent.dataTransfer.setData('text/plain', String(dragQueueSrcIdx));
        }
    });

    $(document).on('dragover', '#current-queue-table .js-queue-row-reorder', function (e) {
        e.preventDefault();
        if (e.originalEvent && e.originalEvent.dataTransfer) {
            e.originalEvent.dataTransfer.dropEffect = 'move';
        }
        var rect = this.getBoundingClientRect();
        var midY = rect.top + rect.height / 2;
        if (e.clientY < midY) {
            $(this).addClass('drag-over-top').removeClass('drag-over-bottom');
        } else {
            $(this).addClass('drag-over-bottom').removeClass('drag-over-top');
        }
    });

    $(document).on('dragleave', '#current-queue-table .js-queue-row-reorder', function () {
        $(this).removeClass('drag-over-top drag-over-bottom');
    });

    $(document).on('drop', '#current-queue-table .js-queue-row-reorder', function (e) {
        e.preventDefault();
        $(this).removeClass('drag-over-top drag-over-bottom');
        if (!$draggedQueueRow || !$draggedQueueRow.length || $draggedQueueRow[0] === this) {
            return;
        }
        var rect = this.getBoundingClientRect();
        var midY = rect.top + rect.height / 2;
        var isAfter = e.clientY >= midY;
        if (isAfter) {
            $(this).after($draggedQueueRow);
        } else {
            $(this).before($draggedQueueRow);
        }

        var pState = Melenudos.player ? Melenudos.player.getState() : null;
        if (!pState || !Array.isArray(pState.queue)) return;

        var newQueue = [];
        var curTrack = (pState.queueIndex >= 0 && pState.queueIndex < pState.queue.length) ? pState.queue[pState.queueIndex] : null;
        var curTrackId = curTrack ? curTrack.id : null;

        $('#current-queue-table tbody tr.js-queue-row-reorder').each(function () {
            var oldIdx = parseInt($(this).attr('data-queue-index'), 10);
            var t = pState.queue[oldIdx];
            if (t) {
                newQueue.push(t);
            }
        });

        if (Melenudos.player && typeof Melenudos.player.setQueue === 'function') {
            Melenudos.player.setQueue(newQueue, curTrackId);
        } else if (Melenudos.player && typeof Melenudos.player.reorderQueue === 'function') {
            pState.queue = newQueue;
            $(document).trigger('melenudos:queue-changed', [newQueue]);
        }
        renderPlaylistsCurrentQueue();
    });

    $(document).on('dragend', '#current-queue-table .js-queue-row-reorder', function () {
        $('#current-queue-table').find('.js-queue-row-reorder')
            .removeClass('is-dragging drag-over-top drag-over-bottom')
            .removeAttr('draggable');
        dragQueueSrcIdx = null;
        $draggedQueueRow = null;
        isQueueTableHandleDragging = false;
    });

    // ── Edición sobre el texto y reordenación en listas de reproducción personalizadas ─
    $(document).on('melenudos:pageload', function () {
        $('#playlist-inline-editor').prop('hidden', true).hide();
        $('#playlist-display-box').prop('hidden', false).show();
    });

    $(document).on('click', '.js-toggle-inline-edit', function (e) {
        e.preventDefault();
        $('#playlist-display-box').prop('hidden', true).hide();
        $('#playlist-inline-editor').prop('hidden', false).fadeIn(150);
        $('#inline-edit-name').trigger('focus');
    });

    $(document).on('click', '.js-cancel-inline-edit', function (e) {
        e.preventDefault();
        $('#playlist-inline-editor').prop('hidden', true).hide();
        $('#playlist-display-box').prop('hidden', false).fadeIn(150);
    });

    $(document).on('click', '.js-save-inline-edit', function (e) {
        e.preventDefault();
        var $page = $('.page[data-playlist-id]');
        var playlistId = parseInt($page.attr('data-playlist-id') || '0', 10);
        if (!playlistId) return;

        var name = $('#inline-edit-name').val().trim();
        var desc = $('#inline-edit-desc').val().trim();
        if (!name) {
            if (Melenudos.toast) Melenudos.toast('El nombre no puede estar vacío.', 'error');
            return;
        }

        var postData = {
            name: name,
            description: desc,
            _csrf: Melenudos.csrfToken
        };

        $.ajax({
            url: '/listas/' + playlistId + '/editar',
            method: 'POST',
            data: postData,
            dataType: 'json',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            success: function (res) {
                $('#playlist-title-text').text(name);
                $('#playlist-desc-text').text(desc || 'Sin descripción.');
                $('#playlist-inline-editor').prop('hidden', true).hide();
                $('#playlist-display-box').prop('hidden', false).fadeIn(150);
                if (Melenudos.toast) {
                    Melenudos.toast('Lista de reproducción actualizada.', 'success');
                }
            },
            error: function () {
                if (Melenudos.toast) Melenudos.toast('Error al actualizar la lista.', 'error');
            }
        });
    });

    // Reordenar arrastrando en la tabla de la lista de reproducción (exclusivamente desde el tirador)
    var dragTrackSrcRow = null;
    var isTrackHandleDragging = false;

    $(document).on('mousedown', '#playlist-track-table .js-track-drag-handle', function () {
        isTrackHandleDragging = true;
        $(this).closest('tr.js-reorderable-row').attr('draggable', 'true');
    });

    $(document).on('mouseup mouseleave', '#playlist-track-table .js-track-drag-handle', function () {
        if (!dragTrackSrcRow) {
            isTrackHandleDragging = false;
            $(this).closest('tr.js-reorderable-row').removeAttr('draggable');
        }
    });

    $(document).on('dragstart', '#playlist-track-table tr.js-reorderable-row', function (e) {
        if (!isTrackHandleDragging) {
            e.preventDefault();
            return false;
        }
        dragTrackSrcRow = this;
        $(this).addClass('is-dragging');
        if (e.originalEvent && e.originalEvent.dataTransfer) {
            e.originalEvent.dataTransfer.effectAllowed = 'move';
        }
    });

    $(document).on('dragover', '#playlist-track-table tr.js-reorderable-row', function (e) {
        e.preventDefault();
        if (e.originalEvent && e.originalEvent.dataTransfer) {
            e.originalEvent.dataTransfer.dropEffect = 'move';
        }
        var rect = this.getBoundingClientRect();
        var midY = rect.top + rect.height / 2;
        if (e.clientY < midY) {
            $(this).addClass('drag-over-top').removeClass('drag-over-bottom');
        } else {
            $(this).addClass('drag-over-bottom').removeClass('drag-over-top');
        }
    });

    $(document).on('dragleave', '#playlist-track-table tr.js-reorderable-row', function () {
        $(this).removeClass('drag-over-top drag-over-bottom');
    });

    $(document).on('drop', '#playlist-track-table tr.js-reorderable-row', function (e) {
        e.preventDefault();
        $(this).removeClass('drag-over-top drag-over-bottom');
        if (!dragTrackSrcRow || dragTrackSrcRow === this) {
            return;
        }

        var rect = this.getBoundingClientRect();
        var midY = rect.top + rect.height / 2;
        if (e.clientY < midY) {
            $(this).before(dragTrackSrcRow);
        } else {
            $(this).after(dragTrackSrcRow);
        }

        // Renumerar columna de índice
        var $table = $('#playlist-track-table');
        $table.find('tbody tr.js-reorderable-row').each(function (idx) {
            var $val = $(this).find('.queue-num-val');
            if ($val.length) {
                $val.text(idx + 1);
            } else {
                $(this).find('td.mono.muted').text(idx + 1);
            }
        });

        // Recoger nuevo orden de track IDs
        var trackIds = [];
        $table.find('tbody tr.js-reorderable-row').each(function () {
            var tid = parseInt($(this).attr('data-track-id') || '0', 10);
            if (tid > 0) trackIds.push(tid);
        });

        var playlistId = parseInt($('.page[data-playlist-id]').attr('data-playlist-id') || '0', 10);
        if (playlistId > 0 && trackIds.length > 0) {
            var token = typeof Melenudos.csrfToken === 'function' ? Melenudos.csrfToken() : Melenudos.csrfToken;
            $.ajax({
                url: '/listas/' + playlistId + '/reordenar',
                method: 'POST',
                data: {
                    track_ids: trackIds,
                    _csrf: token
                },
                dataType: 'json',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                success: function () {
                    if (Melenudos.toast) {
                        Melenudos.toast('Orden de pistas guardado.', 'success');
                    }
                },
                error: function () {
                    if (Melenudos.toast) {
                        Melenudos.toast('Error al guardar el nuevo orden.', 'error');
                    }
                }
            });
        }
    });

    $(document).on('dragend', '#playlist-track-table tr.js-reorderable-row', function () {
        $('#playlist-track-table').find('tr.js-reorderable-row')
            .removeClass('is-dragging drag-over-top drag-over-bottom')
            .removeAttr('draggable');
        dragTrackSrcRow = null;
        isTrackHandleDragging = false;
    });

    // 16. Reproducción de listas y favoritos
    $(document).on('click', '.js-play-playlist', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var id = parseInt($(this).attr('data-playlist-id') || '0', 10);
        if (id > 0 && Melenudos.player) {
            Melenudos.player.playNow({ playlist_ids: [id] });
        }
    });

    $(document).on('click', '.js-play-next-playlist', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var id = parseInt($(this).attr('data-playlist-id') || '0', 10);
        if (id > 0 && Melenudos.player) {
            Melenudos.player.playNext({ playlist_ids: [id] });
        }
    });

    $(document).on('click', '.js-enqueue-playlist', function (e) {
        e.preventDefault();
        e.stopPropagation();
        var id = parseInt($(this).attr('data-playlist-id') || '0', 10);
        if (id > 0 && Melenudos.player) {
            Melenudos.player.enqueue({ playlist_ids: [id] });
        }
    });

    $(document).on('click', '.js-play-favorites', function (e) {
        e.preventDefault();
        if (Melenudos.player) {
            Melenudos.player.playNow({ favorites: 1 });
        }
    });

    $(document).on('click', '.js-enqueue-favorites', function (e) {
        e.preventDefault();
        if (Melenudos.player) {
            Melenudos.player.enqueue({ favorites: 1 });
        }
    });

    // 17. Copiar enlace de invitación al portapapeles
    $(document).on('click', '.js-copy-invitation', function (e) {
        e.preventDefault();
        var targetSel = $(this).attr('data-copy-target');
        var $input = $(targetSel);
        if (!$input.length) return;
        var val = $input.val();
        var fullUrl = (val.indexOf('http://') === 0 || val.indexOf('https://') === 0) ? val : (window.location.origin + val);
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(fullUrl).then(function () {
                Melenudos.notify('Enlace de invitación copiado al portapapeles: ' + fullUrl, 'info');
            }).catch(function () {
                fallbackCopy($input[0], fullUrl);
            });
        } else {
            fallbackCopy($input[0], fullUrl);
        }
    });

    function fallbackCopy(elem, text) {
        elem.value = text;
        elem.select();
        try {
            document.execCommand('copy');
            Melenudos.notify('Enlace de invitación copiado.', 'info');
        } catch (_err) {
            Melenudos.notify('Copia el enlace manualmente: ' + text, 'info');
        }
    }

    // 18. Ocultar / Mostrar secciones plegables (Inicio, Biblioteca, Listas) con persistencia personal
    function applyHiddenSections() {
        var hidden = {};
        try {
            hidden = JSON.parse(localStorage.getItem('melenudos_hidden_sections') || '{}');
        } catch (_e) {}

        $('.js-toggle-section-visibility').each(function () {
            var $btn = $(this);
            var secId = $btn.attr('data-section-id');
            var $sec = $btn.closest('.collapsable-section');
            var defaultCollapsed = $sec.attr('data-default-collapsed') === 'true' || $sec.hasClass('is-collapsed');
            var isHidden = (typeof hidden[secId] !== 'undefined') ? (hidden[secId] === true) : defaultCollapsed;
            $sec.toggleClass('is-collapsed', isHidden);
            $btn.attr('aria-expanded', isHidden ? 'false' : 'true');
            $btn.find('i').attr('class', isHidden ? 'fa-solid fa-eye' : 'fa-solid fa-eye-slash');
            $btn.find('.toggle-text').text(isHidden ? 'Mostrar' : 'Ocultar');
        });
    }

    $(document).on('click', '.js-toggle-section-visibility', function (e) {
        e.preventDefault();
        var $btn = $(this);
        var secId = $btn.attr('data-section-id');
        var $sec = $btn.closest('.collapsable-section');
        var hidden = {};
        try {
            hidden = JSON.parse(localStorage.getItem('melenudos_hidden_sections') || '{}');
        } catch (_e) {}

        var isNowHidden = !$sec.hasClass('is-collapsed');
        $sec.toggleClass('is-collapsed', isNowHidden);
        $btn.attr('aria-expanded', isNowHidden ? 'false' : 'true');
        $btn.find('i').attr('class', isNowHidden ? 'fa-solid fa-eye' : 'fa-solid fa-eye-slash');
        $btn.find('.toggle-text').text(isNowHidden ? 'Mostrar' : 'Ocultar');

        hidden[secId] = isNowHidden;
        try {
            localStorage.setItem('melenudos_hidden_sections', JSON.stringify(hidden));
        } catch (_e) {}
    });

    $(document).on('melenudos:pageload', function () {
        applyHiddenSections();
        renderPlaylistsCurrentQueue();
    });
    applyHiddenSections();
    $(function () {
        renderPlaylistsCurrentQueue();
    });

})(window, document, window.jQuery);
