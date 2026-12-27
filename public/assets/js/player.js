/**
 * Reproductor musical persistente HTML5 Audio y colas independientes por usuario/dispositivo
 * (Fase 4 · Módulos 4 y 5).
 *
 * Cumple CSP estricto (script-src 'self'; style-src 'self'): cero estilos en línea.
 */
(function ($, M) {
    'use strict';

    var DEVICE_KEY = 'mel_device_id';
    var LOCAL_STATE_PREFIX = 'mel_player_state_u';

    function getOrCreateDeviceId() {
        try {
            var id = window.localStorage.getItem(DEVICE_KEY);
            if (!id || id.length < 8) {
                id = 'web-' + Math.random().toString(36).substring(2, 10) + '-' + Date.now().toString(36);
                window.localStorage.setItem(DEVICE_KEY, id);
            }
            return id;
        } catch (_e) {
            return 'web-session';
        }
    }

    function formatTime(sec) {
        sec = Math.max(0, Math.floor(Number(sec) || 0));
        var m = Math.floor(sec / 60);
        var s = sec % 60;
        return m + ':' + (s < 10 ? '0' : '') + s;
    }

    $(function () {
        var audio = document.getElementById('player-audio');
        if (!audio) {
            return;
        }

        var $body = $('body');
        var userId = parseInt($body.attr('data-user-id') || '0', 10) || 0;
        var deviceId = getOrCreateDeviceId();
        var localKey = LOCAL_STATE_PREFIX + userId + '_' + deviceId;

        var state = {
            queue: [],
            originalQueue: [],
            queueIndex: 0,
            positionSec: 0,
            isPlaying: false,
            volume: parseInt($body.attr('data-default-volume') || '80', 10),
            isMuted: false,
            shuffle: $body.attr('data-default-shuffle') === '1',
            repeatMode: $body.attr('data-default-repeat') || 'off',
            quality: parseInt($body.attr('data-default-quality') || '0', 10) || 0
        };

        var isSeeking = false;
        var pendingSeekSec = null;
        var reportedTrackPlay = {};
        var syncTimer = null;

        // ── Integración con Media Session API (controles nativos del SO / pantalla de bloqueo) ──
        var mediaSessionSupported = (
            typeof navigator !== 'undefined' &&
            'mediaSession' in navigator &&
            navigator.mediaSession !== null
        );
        var lastMediaSessionKey = null;
        var lastPositionReportAt = 0;

        function isCoversRestricted() {
            return $('body').attr('data-covers-restricted') === '1';
        }

        function toAbsoluteUrl(rawUrl) {
            if (!rawUrl || typeof rawUrl !== 'string') return '';
            try {
                return new window.URL(rawUrl, window.location.origin).href;
            } catch (_e) {
                return rawUrl;
            }
        }

        function inferArtworkMimeType(urlStr) {
            if (!urlStr || typeof urlStr !== 'string') return '';
            var clean = urlStr.split('?')[0].split('#')[0].toLowerCase();
            if (/\.png$/.test(clean)) return 'image/png';
            if (/\.webp$/.test(clean)) return 'image/webp';
            if (/\.gif$/.test(clean)) return 'image/gif';
            if (/\.avif$/.test(clean)) return 'image/avif';
            if (/\.jpe?g$/.test(clean)) return 'image/jpeg';
            if (/\.svg$/.test(clean)) return 'image/svg+xml';
            return '';
        }

        function buildMediaArtwork(track) {
            if (isCoversRestricted()) {
                return [];
            }
            if (track && track.cover_url) {
                var absCover = toAbsoluteUrl(track.cover_url);
                if (absCover) {
                    var entry = { src: absCover };
                    var mime = inferArtworkMimeType(absCover);
                    if (mime) {
                        entry.type = mime;
                    }
                    return [entry];
                }
            }
            var fallback512 = toAbsoluteUrl('/assets/images/android-chrome-512x512.png');
            if (fallback512) {
                return [
                    { src: toAbsoluteUrl('/assets/images/android-chrome-192x192.png'), sizes: '192x192', type: 'image/png' },
                    { src: fallback512, sizes: '512x512', type: 'image/png' }
                ];
            }
            return [];
        }

        function clearMediaSession() {
            if (!mediaSessionSupported) return;
            lastMediaSessionKey = null;
            lastPositionReportAt = 0;
            try {
                navigator.mediaSession.metadata = null;
            } catch (_e) {}
            try {
                navigator.mediaSession.playbackState = 'none';
            } catch (_e) {}
            try {
                if (typeof navigator.mediaSession.setPositionState === 'function') {
                    navigator.mediaSession.setPositionState();
                }
            } catch (_e) {}
        }

        function updateMediaSessionMetadata(track) {
            if (!mediaSessionSupported) return;
            if (!track) {
                clearMediaSession();
                return;
            }
            var title = track.title || 'Sin título';
            var artist = track.artist_name || '';
            var album = track.album_title || '';
            var coverKey = isCoversRestricted() ? '' : (track.cover_url || '');
            var key = String(track.id || '') + '|' + title + '|' + artist + '|' + album + '|' + coverKey;
            if (key === lastMediaSessionKey) {
                return;
            }
            lastMediaSessionKey = key;
            lastPositionReportAt = 0;

            if (typeof window.MediaMetadata === 'function') {
                try {
                    navigator.mediaSession.metadata = new window.MediaMetadata({
                        title: title,
                        artist: artist,
                        album: album,
                        artwork: buildMediaArtwork(track)
                    });
                } catch (_e) {}
            }
        }

        function resolveEffectiveDuration(track) {
            var dur = Number(audio.duration);
            if (!isFinite(dur) || dur <= 0) {
                dur = track ? Number(track.duration) : 0;
            }
            return (isFinite(dur) && dur > 0) ? dur : 0;
        }

        function syncMediaSessionState(forcePosition, explicitPlaybackState) {
            if (!mediaSessionSupported) return;
            var cur = currentTrack();
            if (!cur) {
                clearMediaSession();
                return;
            }

            try {
                if (explicitPlaybackState) {
                    navigator.mediaSession.playbackState = explicitPlaybackState;
                } else if (audio.ended && !state.isPlaying) {
                    navigator.mediaSession.playbackState = 'none';
                } else {
                    navigator.mediaSession.playbackState = (!audio.paused || isCrossfading) ? 'playing' : 'paused';
                }
            } catch (_e) {}

            if (typeof navigator.mediaSession.setPositionState !== 'function') {
                return;
            }

            var now = Date.now();
            if (!forcePosition && (now - lastPositionReportAt) < 1000) {
                return;
            }

            var dur = resolveEffectiveDuration(cur);
            if (dur <= 0) {
                return;
            }

            var rawPos = Number(audio.currentTime);
            if (!isFinite(rawPos) || rawPos < 0) {
                rawPos = Number(state.positionSec) || 0;
            }
            var pos = Math.max(0, Math.min(dur, rawPos));
            var rate = Number(audio.playbackRate);
            if (!isFinite(rate) || rate <= 0) {
                rate = 1;
            }

            lastPositionReportAt = now;
            try {
                navigator.mediaSession.setPositionState({
                    duration: dur,
                    playbackRate: rate,
                    position: pos
                });
            } catch (_e) {}
        }

        function safeSetMediaActionHandler(action, handler) {
            if (!mediaSessionSupported || typeof navigator.mediaSession.setActionHandler !== 'function') {
                return;
            }
            try {
                navigator.mediaSession.setActionHandler(action, handler);
            } catch (_e) {
                // Acción no soportada por este navegador/SO
            }
        }

        function initMediaSessionHandlers() {
            if (!mediaSessionSupported) return;

            safeSetMediaActionHandler('play', function () {
                if (isPlaybackRestricted()) return;
                play();
            });

            safeSetMediaActionHandler('pause', function () {
                pause();
            });

            safeSetMediaActionHandler('stop', function () {
                cancelCrossfade();
                if (audio) {
                    audio.pause();
                    try { audio.currentTime = 0; } catch (_e) {}
                }
                state.isPlaying = false;
                state.positionSec = 0;
                renderControls();
                syncMediaSessionState(true, 'none');
                scheduleServerSync();
            });

            safeSetMediaActionHandler('previoustrack', function () {
                if (isPlaybackRestricted()) return;
                playPrevTrack();
            });

            safeSetMediaActionHandler('nexttrack', function () {
                if (isPlaybackRestricted()) return;
                playNextTrack(false);
            });

            safeSetMediaActionHandler('seekbackward', function (details) {
                var cur = currentTrack();
                if (!cur) return;
                var offset = (details && typeof details.seekOffset === 'number' && isFinite(details.seekOffset) && details.seekOffset > 0)
                    ? details.seekOffset
                    : 10;
                var target = Math.max(0, (audio.currentTime || 0) - offset);
                try {
                    audio.currentTime = target;
                    state.positionSec = target;
                } catch (_e) {}
                syncMediaSessionState(true);
                scheduleServerSync();
            });

            safeSetMediaActionHandler('seekforward', function (details) {
                var cur = currentTrack();
                if (!cur) return;
                var dur = resolveEffectiveDuration(cur);
                if (dur <= 0) return;
                var offset = (details && typeof details.seekOffset === 'number' && isFinite(details.seekOffset) && details.seekOffset > 0)
                    ? details.seekOffset
                    : 10;
                var maxAllowed = (cur.max_seconds && cur.max_seconds > 0) ? Math.min(dur, cur.max_seconds) : dur;
                var target = Math.min(maxAllowed, (audio.currentTime || 0) + offset);
                try {
                    audio.currentTime = target;
                    state.positionSec = target;
                } catch (_e) {}
                syncMediaSessionState(true);
                scheduleServerSync();
            });

            safeSetMediaActionHandler('seekto', function (details) {
                var cur = currentTrack();
                if (!cur || !details || typeof details.seekTime !== 'number' || !isFinite(details.seekTime)) {
                    return;
                }
                var dur = resolveEffectiveDuration(cur);
                var maxAllowed = dur > 0 ? dur : Math.max(0, details.seekTime);
                if (cur.max_seconds && cur.max_seconds > 0) {
                    maxAllowed = Math.min(maxAllowed, cur.max_seconds);
                }
                var target = Math.max(0, Math.min(maxAllowed, details.seekTime));
                try {
                    if (details.fastSeek && typeof audio.fastSeek === 'function') {
                        audio.fastSeek(target);
                    } else {
                        audio.currentTime = target;
                    }
                    state.positionSec = target;
                } catch (_e) {}
                syncMediaSessionState(true);
                scheduleServerSync();
            });
        }

        var $title = $('#player-title');
        var $artist = $('#player-artist');
        var $signalFmt = $('#player-signal-format');
        var $signalSr = $('#player-signal-samplerate');
        var $signalBr = $('#player-signal-bitrate');
        var $playerStarRating = $('#player-star-rating');
        var $coverImg = $('#player-cover-img');
        var $coverIcon = $('#player-cover-icon');
        var $toggleBtn = $('#player-toggle');
        var $toggleIcon = $('#player-toggle-icon');
        var $prevBtn = $('#player-prev');
        var $nextBtn = $('#player-next');
        var $shuffleBtn = $('#player-shuffle');
        var $repeatBtn = $('#player-repeat');
        var $repeatBadge = $('#player-repeat-badge');
        var $seek = $('#player-seek');
        var $timeCur = $('#player-time-current');
        var $timeTot = $('#player-time-total');
        var $quality = $('#player-quality');
        var $queueBtn = $('#player-queue');
        var $queueBadge = $('#player-queue-badge');
        var $queueDrawer = $('#player-queue-drawer');
        var $queueList = $('#queue-drawer-list');
        var $queueCount = $('#queue-drawer-count');

        if (window.ResizeObserver && $queueDrawer.length) {
            try {
                var drawerRo = new ResizeObserver(function (entries) {
                    for (var i = 0; i < entries.length; i++) {
                        var cr = entries[i].contentRect;
                        var isNarrow = (cr.width > 0 && cr.width < 500);
                        $queueDrawer.toggleClass('is-narrow', isNarrow);
                    }
                });
                drawerRo.observe($queueDrawer[0]);
            } catch (_e) {}
        }
        var $muteBtn = $('#player-mute');
        var $muteIcon = $('#player-mute-icon');
        var $volume = $('#player-volume');

        function currentTrack() {
            if (!state.queue.length || state.queueIndex < 0 || state.queueIndex >= state.queue.length) {
                return null;
            }
            return state.queue[state.queueIndex] || null;
        }

        function buildStreamUrl(track) {
            if (!track) return '';
            var base = track.stream_url || ('/stream/' + track.id);
            if (state.quality > 0) {
                return base + '?quality=' + encodeURIComponent(String(state.quality));
            }
            return base;
        }

        function saveLocalState() {
            try {
                var cur = currentTrack();
                var payload = {
                    device_id: deviceId,
                    current_track_id: cur ? cur.id : null,
                    queue: state.queue,
                    originalQueue: state.originalQueue,
                    queueIndex: state.queueIndex,
                    positionSec: audio.currentTime || state.positionSec || 0,
                    isPlaying: !audio.paused,
                    volume: state.volume,
                    isMuted: state.isMuted,
                    shuffle: state.shuffle,
                    repeatMode: state.repeatMode,
                    quality: state.quality
                };
                window.localStorage.setItem(localKey, JSON.stringify(payload));
            } catch (_e) {
                // localStorage lleno o deshabilitado
            }
        }
        var saveState = saveLocalState;

        function scheduleServerSync() {
            saveLocalState();
            if (userId <= 0 || !document.querySelector('meta[name="csrf-token"]')) {
                return;
            }
            if (syncTimer) {
                window.clearTimeout(syncTimer);
            }
            syncTimer = window.setTimeout(function () {
                var cur = currentTrack();
                $.ajax({
                    url: '/api/reproductor/estado',
                    method: 'POST',
                    contentType: 'application/json; charset=utf-8',
                    dataType: 'json',
                    data: JSON.stringify({
                        device_id: deviceId,
                        device_name: navigator.platform || 'Navegador web',
                        current_track_id: cur ? cur.id : null,
                        queue_ids: state.queue.map(function (t) { return t.id; }),
                        original_queue_ids: state.originalQueue.map(function (t) { return t.id; }),
                        queue_index: state.queueIndex,
                        position_sec: audio.currentTime || state.positionSec || 0,
                        is_playing: !audio.paused,
                        volume: state.volume,
                        is_muted: state.isMuted,
                        shuffle_enabled: state.shuffle,
                        repeat_mode: state.repeatMode,
                        stream_quality: state.quality
                    })
                });
            }, 900);
        }

        function updateActiveTrackHighlights() {
            var cur = currentTrack();
            var isPlayingNow = (!audio.paused && state.isPlaying && !!cur);
            $('.is-playing-item').removeClass('is-playing-item');
            if (cur && cur.id) {
                $('[data-track-id="' + cur.id + '"]').addClass('is-playing-item');
            }
            $('.js-play-track').not('.js-queue-play-btn').each(function () {
                var btnTrackId = parseInt($(this).attr('data-track-id') || $(this).closest('[data-track-id]').attr('data-track-id') || '0', 10);
                var $icon = $(this).find('i');
                if (!$icon.length) return;
                if (cur && cur.id && btnTrackId === cur.id) {
                    if (isPlayingNow) {
                        $(this).addClass('is-playing-track');
                        $icon.attr('class', 'fa-solid fa-pause');
                        $(this).attr('title', 'Pausar reproducción').attr('aria-label', 'Pausar');
                    } else {
                        $(this).removeClass('is-playing-track');
                        $icon.attr('class', 'fa-solid fa-play');
                        $(this).attr('title', 'Reanudar reproducción').attr('aria-label', 'Reanudar');
                    }
                } else {
                    $(this).removeClass('is-playing-track');
                    $icon.attr('class', 'fa-solid fa-play');
                    $(this).attr('title', 'Reproducir').attr('aria-label', 'Reproducir');
                }
            });
            updateDetailedQueueActiveRow();
        }

        function updateDetailedQueueActiveRow() {
            var $table = $('#current-queue-table');
            if (!$table.length) return;
            var curIdx = state.queueIndex;
            var isPlayingNow = (!audio.paused && state.isPlaying);

            $table.find('tbody tr.js-queue-row-reorder').each(function () {
                var $row = $(this);
                var rIdx = parseInt($row.attr('data-queue-index'), 10);
                var isThisCurrent = (rIdx === curIdx);

                $row.toggleClass('is-current-row', isThisCurrent);
                $row.toggleClass('is-playing-item', isThisCurrent);

                var $numVal = $row.find('.queue-num-val');
                if ($numVal.length) {
                    if (isThisCurrent && isPlayingNow) {
                        $numVal.html('<i class="fa-solid fa-volume-high accent-text" aria-hidden="true"></i>');
                    } else {
                        $numVal.text(String(rIdx + 1));
                    }
                }

                var $playBtn = $row.find('.js-queue-play-btn');
                var $playIcon = $playBtn.find('i');
                if ($playBtn.length && $playIcon.length) {
                    if (isThisCurrent && isPlayingNow) {
                        $playBtn.addClass('is-playing-track')
                            .attr('title', 'Pausar reproducción')
                            .attr('aria-label', 'Pausar');
                        $playIcon.attr('class', 'fa-solid fa-pause');
                    } else if (isThisCurrent) {
                        $playBtn.removeClass('is-playing-track')
                            .attr('title', 'Reanudar reproducción')
                            .attr('aria-label', 'Reanudar');
                        $playIcon.attr('class', 'fa-solid fa-play');
                    } else {
                        $playBtn.removeClass('is-playing-track')
                            .attr('title', 'Reproducir')
                            .attr('aria-label', 'Reproducir');
                        $playIcon.attr('class', 'fa-solid fa-play');
                    }
                }
            });
        }

        function renderPlayerStars(ratingVal) {
            var $playerStars = $('#player-star-rating');
            if (!$playerStars.length) return;
            var rVal = parseInt(ratingVal || 0, 10);
            $playerStars.attr('data-current-rating', rVal);
            $playerStars.find('.js-rate-star').each(function () {
                var s = parseInt($(this).attr('data-rating') || '0', 10);
                var isStarred = s <= rVal;
                $(this).toggleClass('is-starred', isStarred);
                $(this).find('i').attr('class', isStarred ? 'fa-solid fa-star' : 'fa-regular fa-star');
            });
        }

        function fetchTrackRatingAndStatus(cur) {
            if (!cur || !cur.id || cur._ratingFetched) return;
            cur._ratingFetched = true;
            $.getJSON('/api/canciones/' + encodeURIComponent(cur.id) + '/rating')
                .done(function (res) {
                    if (!res) return;
                    if (typeof res.user_rating !== 'undefined') {
                        cur.rating = parseInt(res.user_rating, 10) || 0;
                        cur.user_rating = cur.rating;
                    }
                    if (typeof res.is_liked !== 'undefined') {
                        cur.is_liked = !!res.is_liked;
                    }
                    var active = currentTrack();
                    if (active && active.id === cur.id) {
                        renderPlayerStars(cur.rating);
                        if (typeof cur.is_liked === 'boolean') {
                            var $pLike = $('#player-like-btn');
                            $pLike.toggleClass('is-liked', cur.is_liked);
                            $('#player-like-icon').attr('class', cur.is_liked ? 'fa-solid fa-heart' : 'fa-regular fa-heart');
                        }
                    }
                });
        }

        function renderControls() {
            var cur = currentTrack();
            if (cur) {
                $title.text(cur.title || 'Sin título');
                if (cur.artist_id) {
                    $artist.empty()
                        .append($('<a>').attr('href', '/artistas/' + cur.artist_id).text(cur.artist_name || 'Artista'))
                        .append(document.createTextNode(' · '))
                        .append(
                            cur.album_id
                                ? $('<a>').attr('href', '/albumes/' + cur.album_id).text(cur.album_title || '')
                                : $('<span>').text(cur.album_title || '')
                        );
                } else {
                    $artist.text((cur.artist_name || '') + (cur.album_title ? ' · ' + cur.album_title : ''));
                }

                var fmtText = (cur.format || '').toUpperCase();
                if (fmtText) {
                    $signalFmt.text(fmtText).prop('hidden', false);
                } else {
                    $signalFmt.prop('hidden', true);
                }

                var srText = cur.sample_rate_formatted || (cur.sample_rate ? (Math.round(cur.sample_rate / 100) / 10 + ' kHz') : '');
                if (srText) {
                    $signalSr.text(srText).prop('hidden', false);
                } else {
                    $signalSr.prop('hidden', true);
                }

                var brText = (state.quality > 0)
                    ? (state.quality + ' kbps')
                    : (cur.bitrate_formatted || (cur.bitrate ? Math.round(cur.bitrate / 1000) + ' kbps' : ''));
                if (brText) {
                    $signalBr.text(brText).prop('hidden', false);
                } else {
                    $signalBr.prop('hidden', true);
                }

                if (cur.cover_url) {
                    $coverImg.off('error').on('error', function () {
                        $(this).prop('hidden', true).removeAttr('src');
                        $coverIcon.prop('hidden', false);
                    }).attr('src', cur.cover_url).prop('hidden', false);
                    $coverIcon.prop('hidden', true);
                } else {
                    $coverImg.off('error').removeAttr('src').prop('hidden', true);
                    $coverIcon.prop('hidden', false);
                }
                $timeTot.text(cur.duration_formatted || formatTime(cur.duration || 0));

                if (userId > 0 && !isPlaybackRestricted()) {
                    var $pLike = $('#player-like-btn');
                    var $pPl = $('#player-playlist-btn');
                    $pLike.attr('data-track-id', cur.id).prop('hidden', false);
                    $pPl.attr('data-track-id', cur.id).prop('hidden', false);

                    // Reflejar estado de favorito si existe en la página o en los metadatos de la pista
                    var $pageFav = $('.js-toggle-like[data-track-id="' + cur.id + '"]');
                    var isFav = (typeof cur.is_liked === 'boolean')
                        ? cur.is_liked
                        : ($pageFav.length ? $pageFav.hasClass('is-liked') : false);
                    $pLike.toggleClass('is-liked', isFav);
                    $('#player-like-icon').attr('class', isFav ? 'fa-solid fa-heart' : 'fa-regular fa-heart');

                    if ($playerStarRating.length) {
                        var curRating = parseInt(cur.rating || cur.user_rating || 0, 10);
                        $playerStarRating.attr('data-track-id', cur.id).attr('data-current-rating', curRating).prop('hidden', false);
                        $playerStarRating.find('.js-rate-star').each(function () {
                            var sVal = parseInt($(this).attr('data-rating'), 10);
                            var isStarred = (sVal <= curRating);
                            $(this).toggleClass('is-starred', isStarred);
                            $(this).find('i').attr('class', (isStarred ? 'fa-solid' : 'fa-regular') + ' fa-star');
                        });
                    }
                } else {
                    if ($playerStarRating.length) {
                        $playerStarRating.prop('hidden', true);
                    }
                }
            } else {
                $title.text('Nada en reproducción');
                $artist.text('Elige una canción para empezar');
                $signalFmt.prop('hidden', true);
                $signalSr.prop('hidden', true);
                $signalBr.prop('hidden', true);
                if ($playerStarRating.length) {
                    $playerStarRating.prop('hidden', true);
                }
                $coverImg.attr('src', '').prop('hidden', true);
                $coverIcon.prop('hidden', false);
                $timeCur.text('0:00');
                $timeTot.text('0:00');
                $seek.val(0);
                $('#player-like-btn').prop('hidden', true);
                $('#player-playlist-btn').prop('hidden', true);
            }

            var playing = !audio.paused && !!cur;
            $toggleIcon.attr('class', playing ? 'fa-solid fa-pause' : 'fa-solid fa-play');
            $toggleBtn.attr('aria-label', playing ? 'Pausar' : 'Reproducir');

            $shuffleBtn.toggleClass('is-active', !!state.shuffle)
                .attr('aria-pressed', state.shuffle ? 'true' : 'false');

            $repeatBtn.toggleClass('is-active', state.repeatMode !== 'off')
                .attr('data-repeat', state.repeatMode);
            if (state.repeatMode === 'one') {
                $repeatBadge.prop('hidden', false);
                $repeatBtn.attr('title', 'Modo de repetición: repetir pista actual');
            } else if (state.repeatMode === 'all') {
                $repeatBadge.prop('hidden', true);
                $repeatBtn.attr('title', 'Modo de repetición: repetir toda la cola');
            } else {
                $repeatBadge.prop('hidden', true);
                $repeatBtn.attr('title', 'Modo de repetición: desactivado');
            }

            $volume.val(state.isMuted ? 0 : state.volume);
            if (state.isMuted || state.volume === 0) {
                $muteIcon.attr('class', 'fa-solid fa-volume-xmark');
            } else if (state.volume < 50) {
                $muteIcon.attr('class', 'fa-solid fa-volume-low');
            } else {
                $muteIcon.attr('class', 'fa-solid fa-volume-high');
            }

            $quality.val(String(state.quality));

            if (state.queue.length > 0) {
                $queueBadge.text(String(state.queue.length)).prop('hidden', false);
            } else {
                $queueBadge.prop('hidden', true);
            }

            var cur = currentTrack();
            var $playerStars = $('#player-star-rating');
            if ($playerStars.length) {
                if (cur && cur.id) {
                    $playerStars.removeAttr('hidden').show().attr('data-track-id', cur.id);
                    var rVal = (typeof cur.rating === 'number' || typeof cur.user_rating === 'number')
                        ? parseInt(cur.rating ?? cur.user_rating, 10)
                        : null;
                    if (rVal === null || rVal === 0) {
                        var $pageStars = $('.js-star-rating[data-track-id="' + cur.id + '"]').not('#player-star-rating').first();
                        if ($pageStars.length && $pageStars.attr('data-current-rating') !== undefined) {
                            rVal = parseInt($pageStars.attr('data-current-rating') || '0', 10);
                            cur.rating = rVal;
                            cur.user_rating = rVal;
                        }
                    }
                    renderPlayerStars(rVal || 0);
                    if (cur._ratingFetched !== true) {
                        fetchTrackRatingAndStatus(cur);
                    }
                } else {
                    $playerStars.attr('hidden', 'hidden').hide();
                }
            }

            updateActiveTrackHighlights();
            renderQueueDrawer();
            updateMediaSessionMetadata(cur);
            syncMediaSessionState(false);
            $(document).trigger('melenudos:playback-state-changed', [{ isPlaying: !audio.paused && state.isPlaying, track: cur }]);
        }

        function renderQueueDrawer() {
            var drawerW = $queueDrawer.outerWidth() || 0;
            if (drawerW > 0) {
                $queueDrawer.toggleClass('is-narrow', drawerW < 500);
            }
            $queueCount.text('(' + state.queue.length + ' ' + (state.queue.length === 1 ? 'pista' : 'pistas') + ')');
            var $bodies = $('.queue-drawer-body');
            $bodies.empty();

            if (!state.queue.length) {
                $bodies.append(
                    $('<div>').addClass('queue-empty muted')
                        .text('La cola está vacía. Pulsa ▶ o ➕ en cualquier canción, álbum, artista o carpeta.')
                );
                return;
            }

            state.queue.forEach(function (track, idx) {
                var isCurrent = (idx === state.queueIndex);
                var $item = $('<div>')
                    .addClass('queue-item js-queue-item-draggable')
                    .toggleClass('is-current', isCurrent)
                    .attr('draggable', 'true')
                    .attr('data-queue-index', idx);

                var $numHandle = $('<div>')
                    .addClass('queue-item-num js-queue-drag-handle')
                    .attr('role', 'button')
                    .attr('title', 'Arrastra para reordenar la cola')
                    .attr('aria-label', 'Reordenar pista')
                    .html(
                        '<span class="queue-num-val">' + (isCurrent ? '<i class="fa-solid fa-volume-high" aria-hidden="true"></i>' : String(idx + 1)) + '</span>' +
                        '<span class="queue-drag-grip"><i class="fa-solid fa-grip-vertical" aria-hidden="true"></i></span>'
                    );

                var $left = $('<button type="button">')
                    .addClass('queue-item-play js-queue-jump')
                    .attr('data-queue-index', idx);

                var $meta = $('<span>').addClass('queue-item-meta')
                    .append($('<strong>').text(track.title || 'Sin título'))
                    .append($('<small>').addClass('muted').text((track.artist_name || '') + ' · ' + (track.album_title || '')));

                $left.append($meta);

                var $right = $('<div>').addClass('queue-item-right')
                    .append(
                        $('<button type="button">')
                            .addClass('icon-btn icon-btn-sm js-add-to-playlist')
                            .attr('data-track-id', track.id)
                            .attr('title', 'Añadir a lista personalizada')
                            .html('<i class="fa-solid fa-folder-plus" aria-hidden="true"></i>')
                    )
                    .append(
                        $('<button type="button">')
                            .addClass('icon-btn icon-btn-sm js-toggle-like' + (track.is_liked ? ' is-liked' : ''))
                            .attr('data-track-id', track.id)
                            .attr('title', track.is_liked ? 'Quitar de favoritos' : 'Añadir a favoritos')
                            .html('<i class="' + (track.is_liked ? 'fa-solid' : 'fa-regular') + ' fa-heart" aria-hidden="true"></i>')
                    )
                    .append(
                        $('<button type="button">')
                            .addClass('icon-btn icon-btn-sm js-playflow-add-track')
                            .attr('data-track-id', track.id)
                            .attr('title', 'Añadir a Playflow')
                            .html('<i class="fa-solid fa-tower-broadcast" aria-hidden="true"></i>')
                    );

                if (userId > 0) {
                    var tRating = parseInt(track.rating || track.user_rating || 0, 10);
                    var $starWidget = $('<div>').addClass('star-rating-widget js-star-rating')
                        .attr('data-track-id', track.id)
                        .attr('data-current-rating', tRating);
                    for (var s = 1; s <= 5; s++) {
                        var isStarred = (s <= tRating);
                        $starWidget.append(
                            $('<button type="button">')
                                .addClass('star-btn js-rate-star' + (isStarred ? ' is-starred' : ''))
                                .attr('data-rating', s)
                                .attr('aria-label', s + ' estrellas')
                                .html('<i class="' + (isStarred ? 'fa-solid' : 'fa-regular') + ' fa-star" aria-hidden="true"></i>')
                        );
                    }
                    $right.append($starWidget);
                }

                $right.append($('<span>').addClass('mono muted').text(track.duration_formatted || formatTime(track.duration)))
                    .append(
                        $('<button type="button">')
                            .addClass('icon-btn icon-btn-sm js-queue-remove')
                            .attr('data-queue-index', idx)
                            .attr('title', 'Quitar de la cola')
                            .html('<i class="fa-solid fa-xmark" aria-hidden="true"></i>')
                    );

                $item.append($numHandle).append($left).append($right);
                $bodies.append($item);
            });
        }

        function reorderQueue(fromIdx, toIdx) {
            if (fromIdx < 0 || fromIdx >= state.queue.length || toIdx < 0 || toIdx >= state.queue.length) {
                return;
            }
            var moved = state.queue.splice(fromIdx, 1)[0];
            state.queue.splice(toIdx, 0, moved);

            if (state.queueIndex === fromIdx) {
                state.queueIndex = toIdx;
            } else if (state.queueIndex > fromIdx && state.queueIndex <= toIdx) {
                state.queueIndex--;
            } else if (state.queueIndex < fromIdx && state.queueIndex >= toIdx) {
                state.queueIndex++;
            }

            saveState();
            renderControls();
            renderQueueDrawer();
            scheduleServerSync();
            $(document).trigger('melenudos:queue-changed', [state.queue]);
        }

        function jumpToQueueIndex(idx) {
            idx = parseInt(idx, 10);
            if (isNaN(idx) || idx < 0 || idx >= state.queue.length) return;
            cancelCrossfade();
            state.queueIndex = idx;
            saveLocalState();
            loadCurrentTrack(true, 0);
            renderControls();
            renderQueueDrawer();
            updateDetailedQueueActiveRow();
            broadcastActivePlayback();
        }

        var dragSrcQueueIdx = null;
        var $draggedQueueItem = null;
        var isQueueHandleDragging = false;

        $(document).on('dragstart', '.queue-drawer-body .js-queue-item-draggable', function (e) {
            if ($(e.target).closest('button, input, select, textarea, a').length) {
                e.preventDefault();
                return false;
            }
            $draggedQueueItem = $(this);
            dragSrcQueueIdx = parseInt($(this).attr('data-queue-index'), 10);
            $(this).addClass('is-dragging');
            if (e.originalEvent && e.originalEvent.dataTransfer) {
                e.originalEvent.dataTransfer.effectAllowed = 'move';
                e.originalEvent.dataTransfer.setData('text/plain', String(dragSrcQueueIdx));
            }
        });

        $(document).on('dragover', '.queue-drawer-body .js-queue-item-draggable', function (e) {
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

        $(document).on('dragleave', '.queue-drawer-body .js-queue-item-draggable', function () {
            $(this).removeClass('drag-over-top drag-over-bottom');
        });

        $(document).on('drop', '.queue-drawer-body .js-queue-item-draggable', function (e) {
            e.preventDefault();
            $(this).removeClass('drag-over-top drag-over-bottom');
            if (!$draggedQueueItem || !$draggedQueueItem.length || $draggedQueueItem[0] === this) {
                return;
            }
            var rect = this.getBoundingClientRect();
            var midY = rect.top + rect.height / 2;
            var isAfter = e.clientY >= midY;
            if (isAfter) {
                $(this).after($draggedQueueItem);
            } else {
                $(this).before($draggedQueueItem);
            }

            var newQueue = [];
            var curTrack = currentTrack();
            var newQueueIndex = state.queueIndex;
            var $body = $(this).closest('.queue-drawer-body');
            $body.find('.js-queue-item-draggable').each(function () {
                var oldIdx = parseInt($(this).attr('data-queue-index'), 10);
                var t = state.queue[oldIdx];
                if (t) {
                    if (curTrack && t.id === curTrack.id) {
                        newQueueIndex = newQueue.length;
                    }
                    newQueue.push(t);
                }
            });

            state.queue = newQueue;
            state.queueIndex = newQueueIndex;
            saveState();
            renderControls();
            renderQueueDrawer();
            scheduleServerSync();
            $(document).trigger('melenudos:queue-changed', [state.queue]);
        });

        $(document).on('dragend', '.queue-drawer-body .js-queue-item-draggable', function () {
            $('.queue-drawer-body').find('.js-queue-item-draggable')
                .removeClass('is-dragging drag-over-top drag-over-bottom')
                .removeAttr('draggable');
            dragSrcQueueIdx = null;
            $draggedQueueItem = null;
            isQueueHandleDragging = false;
        });

        function applyAudioVolume() {
            audio.muted = !!state.isMuted;
            audio.volume = Math.max(0, Math.min(1, (state.volume || 0) / 100));
        }

        function loadCurrentTrack(autoPlay, startSec) {
            var cur = currentTrack();
            if (!cur) {
                audio.pause();
                audio.removeAttribute('src');
                renderControls();
                return;
            }

            var url = buildStreamUrl(cur);
            pendingSeekSec = (typeof startSec === 'number' && startSec > 0) ? startSec : null;

            if (audio.getAttribute('src') !== url) {
                audio.setAttribute('src', url);
                audio.load();
            } else if (pendingSeekSec !== null) {
                try {
                    audio.currentTime = pendingSeekSec;
                    pendingSeekSec = null;
                } catch (_e) {}
            }

            applyAudioVolume();
            if (autoPlay) {
                state.isPlaying = true;
            }
            saveLocalState();
            renderControls();

            if (autoPlay) {
                var playPromise = audio.play();
                if (playPromise && typeof playPromise.catch === 'function') {
                    playPromise.catch(function () {
                        state.isPlaying = false;
                        renderControls();
                    });
                }
            }
            scheduleServerSync();
        }

        function resolveTracksFromPayload(payload) {
            return $.ajax({
                url: '/api/reproductor/resolver-cola',
                method: 'GET',
                dataType: 'json',
                data: {
                    track_ids: payload.track_ids ? payload.track_ids.join(',') : '',
                    album_ids: payload.album_ids ? payload.album_ids.join(',') : '',
                    artist_ids: payload.artist_ids ? payload.artist_ids.join(',') : '',
                    playlist_ids: payload.playlist_ids ? payload.playlist_ids.join(',') : '',
                    favorites: payload.favorites ? '1' : '',
                    dir_paths: payload.dir_paths ? JSON.stringify(payload.dir_paths) : ''
                }
            });
        }

        function isPlaybackRestricted() {
            return $('body').attr('data-playback-restricted') === '1';
        }

        function shuffleArrayKeepCurrent(arr, currentIdx) {
            if (arr.length <= 1) return arr.slice();
            var current = arr[currentIdx] || arr[0];
            var rest = arr.filter(function (_item, idx) { return idx !== currentIdx; });
            for (var i = rest.length - 1; i > 0; i--) {
                var j = Math.floor(Math.random() * (i + 1));
                var tmp = rest[i];
                rest[i] = rest[j];
                rest[j] = tmp;
            }
            rest.unshift(current);
            return rest;
        }

        function playNow(payload, startTrackId) {
            if (isPlaybackRestricted()) {
                M.toast('La reproducción de audio está restringida a usuarios registrados.', 'warn');
                return;
            }
            resolveTracksFromPayload(payload).done(function (res) {
                var tracks = (res && Array.isArray(res.tracks)) ? res.tracks : [];
                if (!tracks.length) {
                    M.toast('No se encontraron pistas para reproducir.', 'error');
                    return;
                }
                state.originalQueue = tracks.slice();
                var startIndex = 0;
                if (startTrackId) {
                    var foundIdx = tracks.findIndex(function (t) { return Number(t.id) === Number(startTrackId); });
                    if (foundIdx >= 0) startIndex = foundIdx;
                }
                if (state.shuffle && tracks.length > 1) {
                    state.queue = shuffleArrayKeepCurrent(tracks, startIndex);
                    state.queueIndex = 0;
                } else {
                    state.queue = tracks.slice();
                    state.queueIndex = startIndex;
                }
                state.positionSec = 0;
                loadCurrentTrack(true, 0);
                renderQueueDrawer();
                $(document).trigger('melenudos:queue-changed', [state.queue]);
                broadcastActivePlayback();
            }).fail(function (xhr) {
                if (xhr && xhr.status === 401) {
                    M.toast('La reproducción de audio está restringida.', 'warn');
                }
            });
        }

        function playNext(payload) {
            if (isPlaybackRestricted()) {
                M.toast('La reproducción de audio está restringida a usuarios registrados.', 'warn');
                return;
            }
            resolveTracksFromPayload(payload).done(function (res) {
                var tracks = (res && Array.isArray(res.tracks)) ? res.tracks : [];
                if (!tracks.length) return;

                if (!state.queue.length) {
                    state.originalQueue = tracks.slice();
                    state.queue = tracks.slice();
                    state.queueIndex = 0;
                    loadCurrentTrack(true, 0);
                    renderQueueDrawer();
                    $(document).trigger('melenudos:queue-changed', [state.queue]);
                    broadcastActivePlayback();
                    M.toast('Reproduciendo ' + tracks.length + (tracks.length === 1 ? ' pista' : ' pistas') + '.', 'info');
                    return;
                }

                var insertAt = state.queueIndex + 1;
                var args = [insertAt, 0].concat(tracks);
                Array.prototype.splice.apply(state.queue, args);
                state.originalQueue = state.originalQueue.concat(tracks);
                renderControls();
                renderQueueDrawer();
                scheduleServerSync();
                $(document).trigger('melenudos:queue-changed', [state.queue]);
                broadcastActivePlayback();
                M.toast(
                    tracks.length === 1
                        ? '«' + tracks[0].title + '» se reproducirá a continuación.'
                        : tracks.length + ' pistas añadidas para reproducir a continuación.',
                    'info'
                );
            });
        }

        function enqueue(payload) {
            if (isPlaybackRestricted()) {
                M.toast('La reproducción de audio está restringida a usuarios registrados.', 'warn');
                return;
            }
            resolveTracksFromPayload(payload).done(function (res) {
                var tracks = (res && Array.isArray(res.tracks)) ? res.tracks : [];
                if (!tracks.length) return;

                var wasEmpty = (state.queue.length === 0);
                state.queue = state.queue.concat(tracks);
                state.originalQueue = state.originalQueue.concat(tracks);

                if (wasEmpty) {
                    state.queueIndex = 0;
                    loadCurrentTrack(false, 0);
                } else {
                    renderControls();
                    scheduleServerSync();
                }
                renderQueueDrawer();
                $(document).trigger('melenudos:queue-changed', [state.queue]);
                broadcastActivePlayback();

                M.toast(
                    tracks.length === 1
                        ? '«' + tracks[0].title + '» añadida a la cola.'
                        : tracks.length + ' pistas añadidas a la cola.',
                    'info'
                );
            });
        }

        // ── Eventos del elemento <audio> ────────────────────────────
        $(audio).on('loadedmetadata', function () {
            if (pendingSeekSec !== null && pendingSeekSec > 0) {
                try {
                    if (pendingSeekSec < (audio.duration || Infinity)) {
                        audio.currentTime = pendingSeekSec;
                    }
                } catch (_e) {}
                pendingSeekSec = null;
            }
            if (audio.duration && isFinite(audio.duration)) {
                $timeTot.text(formatTime(audio.duration));
            }
            syncMediaSessionState(true);
        });

        $(audio).on('durationchange ratechange seeked', function () {
            syncMediaSessionState(true);
        });

        // ── Sincronización de reproducción entre pestañas ────────────
        var tabInstanceId = 'tab_' + Math.random().toString(36).substring(2, 10);
        var playbackChannel = null;
        if (typeof window.BroadcastChannel !== 'undefined') {
            try {
                playbackChannel = new window.BroadcastChannel('melenudos_playback');
                playbackChannel.onmessage = function (ev) {
                    if (!ev || !ev.data) return;
                    if (ev.data.sender !== tabInstanceId && ev.data.action === 'play') {
                        if (audio && !audio.paused) {
                            audio.pause();
                        }
                        cancelCrossfade();
                    }
                    if (ev.data.sender !== tabInstanceId && ev.data.action === 'queue-sync' && Array.isArray(ev.data.queue)) {
                        state.queue = ev.data.queue;
                        hydrateQueueUserData();
                        if (typeof ev.data.queueIndex === 'number') {
                            state.queueIndex = Math.max(0, Math.min(state.queue.length - 1, ev.data.queueIndex));
                        }
                        renderControls();
                        renderQueueDrawer();
                        $(document).trigger('melenudos:queue-changed', [state.queue]);
                    }
                };
            } catch (_e) {}
        }

        window.addEventListener('storage', function (e) {
            if (e.key === 'melenudos_active_playback' && e.newValue) {
                try {
                    var parsed = JSON.parse(e.newValue);
                    if (parsed && parsed.tabId !== tabInstanceId && parsed.action === 'play') {
                        if (audio && !audio.paused) {
                            audio.pause();
                        }
                        cancelCrossfade();
                    }
                } catch (_err) {}
            }
            if (e.key === localKey && e.newValue) {
                try {
                    var parsedState = JSON.parse(e.newValue);
                    if (parsedState && Array.isArray(parsedState.queue)) {
                        state.queue = parsedState.queue;
                        hydrateQueueUserData();
                        state.queueIndex = Math.max(0, Math.min(state.queue.length - 1, parseInt(parsedState.queueIndex, 10) || 0));
                        renderControls();
                        renderQueueDrawer();
                        $(document).trigger('melenudos:queue-changed', [state.queue]);
                    }
                } catch (_err) {}
            }
        });

        function broadcastActivePlayback() {
            if (playbackChannel) {
                try {
                    playbackChannel.postMessage({
                        sender: tabInstanceId,
                        action: 'play',
                        timestamp: Date.now(),
                        queue: state.queue,
                        queueIndex: state.queueIndex
                    });
                } catch (_e) {}
            }
            try {
                window.localStorage.setItem('melenudos_active_playback', JSON.stringify({
                    tabId: tabInstanceId,
                    action: 'play',
                    timestamp: Date.now()
                }));
            } catch (_e) {}
        }

        // ── Fundido de canciones (crossfade) ────────────────────────
        var crossfadeAudio = new Audio();
        var isCrossfading = false;
        var crossfadeInterval = null;

        function getCrossfadeSec() {
            var s = parseInt($('body').attr('data-default-crossfade') || '0', 10);
            return (!isNaN(s) && s >= 1 && s <= 12) ? s : 0;
        }

        function cancelCrossfade() {
            if (crossfadeInterval) {
                clearInterval(crossfadeInterval);
                crossfadeInterval = null;
            }
            if (crossfadeAudio) {
                try {
                    crossfadeAudio.pause();
                    crossfadeAudio.removeAttribute('src');
                } catch (_e) {}
            }
            isCrossfading = false;
        }

        function playNextTrack(withCrossfade) {
            if (!state.queue.length) return;
            var nextIndex = -1;
            if (state.queueIndex + 1 < state.queue.length) {
                nextIndex = state.queueIndex + 1;
            } else if (state.repeatMode === 'all') {
                nextIndex = 0;
            }

            if (nextIndex < 0) {
                state.isPlaying = false;
                renderControls();
                syncMediaSessionState(true, 'none');
                scheduleServerSync();
                return;
            }

            var xfadeSec = withCrossfade ? getCrossfadeSec() : 0;
            if (xfadeSec > 0 && !audio.paused && (audio.currentTime || 0) > 0) {
                startCrossfadeTransition(nextIndex, xfadeSec);
            } else {
                cancelCrossfade();
                state.queueIndex = nextIndex;
                loadCurrentTrack(true, 0);
            }
        }

        function startCrossfadeTransition(nextIndex, durationSec) {
            if (isCrossfading) {
                cancelCrossfade();
                state.queueIndex = nextIndex;
                loadCurrentTrack(true, 0);
                return;
            }

            var nextTrackObj = state.queue[nextIndex];
            if (!nextTrackObj) {
                state.queueIndex = nextIndex;
                loadCurrentTrack(true, 0);
                return;
            }

            isCrossfading = true;
            var targetVol = Math.max(0, Math.min(1, (state.volume || 0) / 100));
            if (state.isMuted) targetVol = 0;

            var nextUrl = buildStreamUrl(nextTrackObj);
            crossfadeAudio.src = nextUrl;
            crossfadeAudio.volume = 0;
            crossfadeAudio.muted = !!state.isMuted;

            var playProm = crossfadeAudio.play();
            if (playProm && typeof playProm.catch === 'function') {
                playProm.catch(function () {
                    cancelCrossfade();
                    state.queueIndex = nextIndex;
                    loadCurrentTrack(true, 0);
                });
            }

            state.queueIndex = nextIndex;
            renderControls();
            renderQueueDrawer();

            var steps = Math.max(10, durationSec * 15);
            var stepMs = (durationSec * 1000) / steps;
            var curStep = 0;

            if (crossfadeInterval) clearInterval(crossfadeInterval);
            crossfadeInterval = setInterval(function () {
                curStep++;
                var factor = Math.min(1, curStep / steps);
                try {
                    audio.volume = Math.max(0, targetVol * (1 - factor));
                    crossfadeAudio.volume = Math.min(targetVol, targetVol * factor);
                } catch (_e) {}

                if (curStep >= steps) {
                    clearInterval(crossfadeInterval);
                    crossfadeInterval = null;

                    audio.pause();
                    audio.src = crossfadeAudio.src;
                    audio.currentTime = crossfadeAudio.currentTime;
                    crossfadeAudio.pause();
                    crossfadeAudio.removeAttribute('src');

                    applyAudioVolume();
                    audio.play().catch(function () {});
                    isCrossfading = false;
                    syncMediaSessionState(true, 'playing');
                    scheduleServerSync();
                }
            }, stepMs);
        }

        $(audio).on('play playing', function () {
            state.isPlaying = true;
            broadcastActivePlayback();
            renderControls();
            syncMediaSessionState(true, 'playing');
            scheduleServerSync();
        });

        $(audio).on('pause', function () {
            state.isPlaying = false;
            renderControls();
            syncMediaSessionState(true, 'paused');
            scheduleServerSync();
        });

        $(audio).on('timeupdate', function () {
            if (isSeeking) return;
            var curTime = audio.currentTime || 0;
            var dur = audio.duration || (currentTrack() ? currentTrack().duration : 0) || 0;
            state.positionSec = curTime;
            $timeCur.text(formatTime(curTime));
            if (dur > 0) {
                $seek.val(Math.min(1000, Math.round((curTime / dur) * 1000)));
            }
            syncMediaSessionState(false);

            // Límite de tiempo por pista según rol
            var cur = currentTrack();
            if (cur && cur.max_seconds && curTime >= cur.max_seconds) {
                M.toast('Límite de tiempo por pista alcanzado (' + cur.max_seconds + ' s).', 'info');
                playNextTrack(true);
                return;
            }

            // Detección de fundido automático antes de terminar la pista
            if (!isCrossfading && !audio.paused && dur > 0) {
                var xfade = getCrossfadeSec();
                if (xfade > 0 && dur > (xfade * 2) && (dur - curTime) <= xfade) {
                    if (state.queueIndex + 1 < state.queue.length || state.repeatMode === 'all') {
                        playNextTrack(true);
                    }
                }
            }

            // Registrar estadística de escucha al superar 15s o la mitad de la canción
            var cur = currentTrack();
            if (cur && !reportedTrackPlay[cur.id] && curTime >= Math.min(15, Math.max(3, dur * 0.5))) {
                reportedTrackPlay[cur.id] = true;
                if (document.querySelector('meta[name="csrf-token"]')) {
                    $.ajax({
                        url: '/api/reproductor/evento',
                        method: 'POST',
                        contentType: 'application/json; charset=utf-8',
                        dataType: 'json',
                        data: JSON.stringify({
                            track_id: cur.id,
                            device_id: deviceId,
                            played_seconds: Math.round(curTime),
                            completed: true
                        })
                    });
                }
            }
        });

        $(audio).on('ended', function () {
            var cur = currentTrack();
            if (cur) {
                delete reportedTrackPlay[cur.id];
            }
            if (isCrossfading) {
                return;
            }
            if (state.repeatMode === 'one') {
                audio.currentTime = 0;
                state.positionSec = 0;
                var repPromise = audio.play();
                if (repPromise && typeof repPromise.catch === 'function') {
                    repPromise.catch(function () {});
                }
                syncMediaSessionState(true, 'playing');
                return;
            }
            playNextTrack(false);
        });

        function pause() {
            cancelCrossfade();
            if (audio) {
                audio.pause();
            }
            state.isPlaying = false;
            renderControls();
            syncMediaSessionState(true, 'paused');
        }

        function play() {
            if (isPlaybackRestricted()) return;
            var cur = currentTrack();
            if (!cur) return;
            if (audio.paused) {
                var playPromise = audio.play();
                if (playPromise && typeof playPromise.catch === 'function') {
                    playPromise.catch(function () {
                        state.isPlaying = false;
                        renderControls();
                        syncMediaSessionState(true, 'paused');
                    });
                }
            }
            state.isPlaying = true;
            renderControls();
            syncMediaSessionState(true, 'playing');
        }

        function playPrevTrack() {
            cancelCrossfade();
            if (!state.queue.length) return;
            if ((audio.currentTime || 0) > 3.5) {
                try { audio.currentTime = 0; } catch (_e) {}
                state.positionSec = 0;
                syncMediaSessionState(true);
                scheduleServerSync();
                return;
            }
            if (state.queueIndex > 0) {
                state.queueIndex--;
                loadCurrentTrack(true, 0);
            } else if (state.repeatMode === 'all') {
                state.queueIndex = state.queue.length - 1;
                loadCurrentTrack(true, 0);
            } else {
                try { audio.currentTime = 0; } catch (_e) {}
                state.positionSec = 0;
                syncMediaSessionState(true);
                scheduleServerSync();
            }
        }

        function togglePlay() {
            var cur = currentTrack();
            if (!cur) {
                // Si no hay cola pero hay pistas visibles en pantalla, carga la primera
                var $firstTrack = $('[data-track-id]').first();
                if ($firstTrack.length) {
                    $firstTrack.find('.js-play-track').first().trigger('click');
                }
                return;
            }
            if (audio.paused) {
                play();
            } else {
                pause();
            }
        }

        // ── Controles de la barra del reproductor ───────────────────
        $toggleBtn.on('click', function () {
            togglePlay();
        });

        $prevBtn.on('click', function () {
            playPrevTrack();
        });

        $nextBtn.on('click', function () {
            playNextTrack(true);
        });

        $shuffleBtn.on('click', function () {
            if (!state.queue.length) return;
            state.shuffle = true;
            if (!state.originalQueue.length) {
                state.originalQueue = state.queue.slice();
            }
            // Reordenar toda la lista en cada clic
            var pool = state.originalQueue.slice();
            for (var i = pool.length - 1; i > 0; i--) {
                var j = Math.floor(Math.random() * (i + 1));
                var tmp = pool[i];
                pool[i] = pool[j];
                pool[j] = tmp;
            }
            cancelCrossfade();
            state.queue = pool;
            state.queueIndex = 0;
            renderControls();
            renderQueueDrawer();
            scheduleServerSync();
            // Inicia la reproducción de la primera canción reordenada inmediatamente
            loadCurrentTrack(true, 0);
        });

        $repeatBtn.on('click', function () {
            state.repeatMode = state.repeatMode === 'off'
                ? 'all'
                : (state.repeatMode === 'all' ? 'one' : 'off');
            renderControls();
            scheduleServerSync();
        });

        $seek.on('input', function () {
            isSeeking = true;
            var dur = audio.duration || (currentTrack() ? currentTrack().duration : 0) || 0;
            var val = parseInt($(this).val(), 10) || 0;
            if (dur > 0) {
                $timeCur.text(formatTime((val / 1000) * dur));
            }
        });

        $seek.on('change', function () {
            var dur = audio.duration || (currentTrack() ? currentTrack().duration : 0) || 0;
            var val = parseInt($(this).val(), 10) || 0;
            if (dur > 0) {
                var target = (val / 1000) * dur;
                audio.currentTime = target;
                state.positionSec = target;
            }
            isSeeking = false;
            syncMediaSessionState(true);
            scheduleServerSync();
        });

        $volume.on('input change', function () {
            state.volume = Math.max(0, Math.min(100, parseInt($(this).val(), 10) || 0));
            if (state.volume > 0 && state.isMuted) {
                state.isMuted = false;
            }
            applyAudioVolume();
            saveLocalState();
            renderControls();
            scheduleServerSync();
        });

        $muteBtn.on('click', function () {
            state.isMuted = !state.isMuted;
            applyAudioVolume();
            saveLocalState();
            renderControls();
            scheduleServerSync();
        });

        $('#player-like-btn').on('click', function () {
            var cur = currentTrack();
            if (!cur || !cur.id) return;
            var $pageBtn = $('.js-toggle-like[data-track-id="' + cur.id + '"]').first();
            if ($pageBtn.length) {
                $pageBtn.trigger('click');
            } else {
                var token = $('meta[name="csrf-token"]').attr('content') || '';
                $.ajax({
                    url: '/api/canciones/' + encodeURIComponent(cur.id) + '/favorito',
                    method: 'POST',
                    dataType: 'json',
                    headers: token ? { 'X-CSRF-Token': token } : {}
                }).done(function (res) {
                    if (!res || res.status !== 'ok') return;
                    var isLiked = !!res.is_liked;
                    $('#player-like-btn').toggleClass('is-liked', isLiked);
                    $('#player-like-icon').attr('class', isLiked ? 'fa-solid fa-heart' : 'fa-regular fa-heart');
                    M.toast(isLiked ? 'Canción añadida a favoritos.' : 'Canción eliminada de favoritos.', 'info');
                });
            }
        });

        $('#player-playlist-btn').on('click', function () {
            var cur = currentTrack();
            if (!cur || !cur.id) return;
            if (typeof M.openAddToPlaylistModal === 'function') {
                M.openAddToPlaylistModal([cur.id]);
            }
        });

        $quality.on('change', function () {
            state.quality = parseInt($(this).val(), 10) || 0;
            var cur = currentTrack();
            if (cur) {
                var wasPlaying = !audio.paused;
                var pos = audio.currentTime || 0;
                loadCurrentTrack(wasPlaying, pos);
                M.toast(
                    state.quality === 0
                        ? 'Streaming cambiado a formato original.'
                        : 'Streaming transcodificado a ' + state.quality + ' kbps.',
                    'info'
                );
            } else {
                scheduleServerSync();
            }
        });

        window.addEventListener('storage', function (e) {
            if (e.key === localKey && e.newValue) {
                try {
                    var parsed = JSON.parse(e.newValue);
                    if (parsed && Array.isArray(parsed.queue)) {
                        state.queue = parsed.queue;
                        state.originalQueue = Array.isArray(parsed.originalQueue) ? parsed.originalQueue : parsed.queue.slice();
                        state.queueIndex = typeof parsed.queueIndex === 'number' ? parsed.queueIndex : 0;
                        renderControls();
                        renderQueueDrawer();
                        $(document).trigger('melenudos:queue-changed', [state.queue]);
                    }
                } catch (_e) {}
            }
        });
        $queueBtn.on('click', function () {
            var isHidden = $queueDrawer.prop('hidden');
            $queueDrawer.prop('hidden', !isHidden);
            $queueBtn.attr('aria-expanded', isHidden ? 'true' : 'false').toggleClass('is-active', isHidden);
        });

        $('#player-playflow').on('click', function () {
            if (window.__PLAYFLOW_TOKEN__) {
                if (window.location.pathname.indexOf('/playflow/' + window.__PLAYFLOW_TOKEN__) === -1) {
                    window.location.href = '/playflow/' + window.__PLAYFLOW_TOKEN__;
                }
                return;
            }
            $.getJSON('/playflow/mi-sala')
                .done(function (res) {
                    if (res && res.active && res.token) {
                        window.location.href = '/playflow/' + res.token;
                    } else {
                        window.location.href = '/playflow';
                    }
                })
                .fail(function () {
                    window.location.href = '/playflow';
                });
        });

        $('#queue-expand-btn').on('click', function () {
            var isMax = $queueDrawer.hasClass('is-maximized');
            $queueDrawer.toggleClass('is-maximized', !isMax);
            $('#queue-expand-icon').attr('class', isMax ? 'fa-solid fa-up-right-and-down-left-from-center' : 'fa-solid fa-down-left-and-up-right-to-center');
        });

        $('#queue-detach-btn').on('click', function () {
            $queueDrawer.prop('hidden', true);
            $queueBtn.attr('aria-expanded', 'false').removeClass('is-active');
            window.open('/cola', 'MelenudosQueue', 'width=520,height=720,menubar=no,toolbar=no,location=no,status=no');
        });

        // Arrastrar y posicionar el modal de la cola
        var isDraggingQueue = false;
        var queueDragStart = { x: 0, y: 0 };
        var queueInitOffset = { left: 0, top: 0 };

        $('#queue-drawer-drag-handle').on('mousedown', function (e) {
            if ($(e.target).closest('button, .icon-btn').length || $queueDrawer.hasClass('is-maximized')) {
                return;
            }
            isDraggingQueue = true;
            queueDragStart.x = e.clientX;
            queueDragStart.y = e.clientY;
            var rect = $queueDrawer[0].getBoundingClientRect();
            queueInitOffset.left = rect.left;
            queueInitOffset.top = rect.top;

            // Cambiar a posicionamiento absoluto por coordenadas left/top
            $queueDrawer.css({
                left: rect.left + 'px',
                top: rect.top + 'px',
                right: 'auto',
                bottom: 'auto'
            });

            e.preventDefault();
        });

        $(document).on('mousemove', function (e) {
            if (!isDraggingQueue) return;
            var dx = e.clientX - queueDragStart.x;
            var dy = e.clientY - queueDragStart.y;
            var newLeft = Math.max(10, Math.min(window.innerWidth - 120, queueInitOffset.left + dx));
            var newTop = Math.max(10, Math.min(window.innerHeight - 100, queueInitOffset.top + dy));
            $queueDrawer.css({
                left: newLeft + 'px',
                top: newTop + 'px'
            });
        });

        $(document).on('mouseup', function () {
            isDraggingQueue = false;
        });

        $('#queue-close-btn').on('click', function () {
            $queueDrawer.prop('hidden', true);
            $queueBtn.attr('aria-expanded', 'false').removeClass('is-active');
        });

        $(document).on('click', '#queue-clear-btn', function () {
            state.queue = [];
            state.originalQueue = [];
            state.queueIndex = 0;
            state.positionSec = 0;
            saveState();
            loadCurrentTrack(false, 0);
            renderQueueDrawer();
            $(document).trigger('melenudos:queue-changed', [state.queue]);
            broadcastActivePlayback();
            M.toast('Cola de reproducción vaciada.', 'info');
        });

        $(document).on('click', '#queue-save-playlist-btn, .js-save-queue-as-playlist', function () {
            if (!state.queue.length) {
                M.toast('La cola de reproducción está vacía.', 'warn');
                return;
            }
            if (typeof M.openAddToPlaylistModal === 'function') {
                M.openAddToPlaylistModal(state.queue.map(function (t) { return t.id; }));
            }
        });

        $(document).on('click', '.js-queue-jump', function () {
            var idx = parseInt($(this).attr('data-queue-index') || '0', 10);
            if (idx >= 0 && idx < state.queue.length) {
                jumpToQueueIndex(idx);
            }
        });

        $(document).on('click', '.js-queue-play-btn', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var qIdx = parseInt($(this).attr('data-queue-index'), 10);
            if (isNaN(qIdx) || qIdx < 0 || qIdx >= state.queue.length) return;
            if (qIdx === state.queueIndex) {
                togglePlay();
            } else {
                jumpToQueueIndex(qIdx);
            }
        });

        $(document).on('click', '.js-queue-remove', function (e) {
            e.stopPropagation();
            var idx = parseInt($(this).attr('data-queue-index') || '-1', 10);
            if (idx < 0 || idx >= state.queue.length) return;
            var removingCurrent = (idx === state.queueIndex);
            state.queue.splice(idx, 1);
            if (idx < state.queueIndex) {
                state.queueIndex--;
            } else if (state.queueIndex >= state.queue.length) {
                state.queueIndex = Math.max(0, state.queue.length - 1);
            }
            saveState();
            if (removingCurrent) {
                loadCurrentTrack(!audio.paused, 0);
            } else {
                renderControls();
                scheduleServerSync();
            }
            renderQueueDrawer();
            updateDetailedQueueActiveRow();
            $(document).trigger('melenudos:queue-changed', [state.queue]);
            broadcastActivePlayback();
        });

        // ── Botones de reproducción en vistas (pista, álbum, artista, directorio) ─
        $(document).on('click', '.js-play-track', function (e) {
            if ($(this).hasClass('js-queue-play-btn')) return;
            e.preventDefault();
            e.stopPropagation();
            var trackId = parseInt($(this).attr('data-track-id') || $(this).closest('[data-track-id]').attr('data-track-id') || '0', 10);
            if (!trackId) return;

            var cur = currentTrack();
            if (cur && Number(cur.id) === trackId) {
                if (!audio.paused && state.isPlaying) {
                    pause();
                } else {
                    play();
                }
                return;
            }

            // Si la pista está dentro de una tabla o grid, cargamos las pistas hermanas visibles en la cola
            var $container = $(this).closest('tbody, .media-grid');
            var siblingIds = [];
            if ($container.length) {
                $container.find('[data-track-id]').each(function () {
                    if (this.hidden || $(this).closest('[hidden]').length) return;
                    var id = parseInt($(this).attr('data-track-id') || '0', 10);
                    if (id > 0 && siblingIds.indexOf(id) === -1) {
                        siblingIds.push(id);
                    }
                });
            }
            if (siblingIds.length > 1 && siblingIds.indexOf(trackId) !== -1) {
                playNow({ track_ids: siblingIds.slice(0, 250) }, trackId);
            } else {
                playNow({ track_ids: [trackId] }, trackId);
            }
        });

        $(document).on('dblclick', 'tr[data-track-id]', function (e) {
            if ($(e.target).is('a, button, input, .icon-btn')) return;
            var trackId = parseInt($(this).attr('data-track-id') || '0', 10);
            if (trackId > 0) {
                $(this).find('.js-play-track').first().trigger('click');
            }
        });

        $(document).on('click', '.js-play-next-track', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var id = parseInt($(this).attr('data-track-id') || '0', 10);
            if (id > 0) playNext({ track_ids: [id] });
        });

        $(document).on('click', '.js-enqueue-track', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var id = parseInt($(this).attr('data-track-id') || '0', 10);
            if (id > 0) enqueue({ track_ids: [id] });
        });

        $(document).on('click', '.js-play-album', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var id = parseInt($(this).attr('data-album-id') || '0', 10);
            if (id > 0) playNow({ album_ids: [id] });
        });

        $(document).on('click', '.js-play-next-album', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var id = parseInt($(this).attr('data-album-id') || '0', 10);
            if (id > 0) playNext({ album_ids: [id] });
        });

        $(document).on('click', '.js-enqueue-album', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var id = parseInt($(this).attr('data-album-id') || '0', 10);
            if (id > 0) enqueue({ album_ids: [id] });
        });

        $(document).on('click', '.js-play-artist', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var id = parseInt($(this).attr('data-artist-id') || '0', 10);
            if (id > 0) playNow({ artist_ids: [id] });
        });

        $(document).on('click', '.js-play-next-artist', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var id = parseInt($(this).attr('data-artist-id') || '0', 10);
            if (id > 0) playNext({ artist_ids: [id] });
        });

        $(document).on('click', '.js-enqueue-artist', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var id = parseInt($(this).attr('data-artist-id') || '0', 10);
            if (id > 0) enqueue({ artist_ids: [id] });
        });

        $(document).on('click', '.js-play-dir', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var path = $(this).attr('data-dir-path') || '';
            if (path) playNow({ dir_paths: [path] });
        });

        $(document).on('click', '.js-play-next-dir', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var path = $(this).attr('data-dir-path') || '';
            if (path) playNext({ dir_paths: [path] });
        });

        $(document).on('click', '.js-enqueue-dir', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var path = $(this).attr('data-dir-path') || '';
            if (path) enqueue({ dir_paths: [path] });
        });

        $(document).on('click', '.js-play-visible-tracks', function (e) {
            e.preventDefault();
            var sel = $(this).attr('data-container') || 'tbody';
            var ids = [];
            $(sel).find('tr[data-track-id]').each(function () {
                if (!this.hidden) {
                    var id = parseInt($(this).attr('data-track-id') || '0', 10);
                    if (id > 0) ids.push(id);
                }
            });
            if (ids.length) {
                playNow({ track_ids: ids });
            }
        });

        // Atajo de teclado Espacio para reproducir/pausar
        $(document).on('keydown', function (e) {
            if (e.code === 'Space' && !$(e.target).is('input, textarea, select, button, a, [contenteditable]')) {
                if (currentTrack()) {
                    e.preventDefault();
                    $toggleBtn.trigger('click');
                }
            }
        });

        $(document).on('melenudos:pageload', function () {
            updateActiveTrackHighlights();
        });

        function hydrateQueueUserData() {
            var likesRaw = $('body').attr('data-user-likes');
            var ratingsRaw = $('body').attr('data-user-ratings');
            var likesArr = [];
            var ratingsObj = {};
            try { if (likesRaw) likesArr = JSON.parse(likesRaw); } catch (_e) {}
            try { if (ratingsRaw) ratingsObj = JSON.parse(ratingsRaw); } catch (_e) {}
            var likesSet = {};
            if (Array.isArray(likesArr)) {
                likesArr.forEach(function (id) { likesSet[id] = true; });
            }
            if (Array.isArray(state.queue)) {
                state.queue.forEach(function (t) {
                    if (likesSet[t.id]) {
                        t.is_liked = true;
                    }
                    if (typeof ratingsObj[t.id] !== 'undefined') {
                        t.rating = parseInt(ratingsObj[t.id], 10);
                        t.user_rating = t.rating;
                    }
                });
            }
        }

        function setTrackLikedInQueue(trackId, isLiked) {
            var idNum = Number(trackId);
            var changed = false;
            if (Array.isArray(state.queue)) {
                state.queue.forEach(function (t) {
                    if (Number(t.id) === idNum) {
                        t.is_liked = isLiked;
                        changed = true;
                    }
                });
            }
            var cur = currentTrack();
            if (cur && Number(cur.id) === idNum) {
                cur.is_liked = isLiked;
                var $pLike = $('#player-like-btn');
                $pLike.toggleClass('is-liked', isLiked);
                $('#player-like-icon').attr('class', isLiked ? 'fa-solid fa-heart' : 'fa-regular fa-heart');
            }
            if (changed) {
                saveState();
                renderQueueDrawer();
                $(document).trigger('melenudos:queue-changed', [state.queue]);
            }
        }

        function setTrackRatingInQueue(trackId, rating) {
            var idNum = Number(trackId);
            var changed = false;
            if (Array.isArray(state.queue)) {
                state.queue.forEach(function (t) {
                    if (Number(t.id) === idNum) {
                        t.rating = rating;
                        t.user_rating = rating;
                        changed = true;
                    }
                });
            }
            var cur = currentTrack();
            if (cur && Number(cur.id) === idNum) {
                cur.rating = rating;
                cur.user_rating = rating;
                if ($playerStarRating.length) {
                    $playerStarRating.attr('data-current-rating', rating);
                    $playerStarRating.find('.js-rate-star').each(function () {
                        var s = parseInt($(this).attr('data-rating'), 10);
                        var isStarred = (s <= rating);
                        $(this).toggleClass('is-starred', isStarred);
                        $(this).find('i').attr('class', (isStarred ? 'fa-solid' : 'fa-regular') + ' fa-star');
                    });
                }
            }
            if (changed) {
                saveState();
                renderQueueDrawer();
                $(document).trigger('melenudos:queue-changed', [state.queue]);
            }
        }

        $(document).on('melenudos:track-liked', function (_e, data) {
            if (data && data.trackId) {
                setTrackLikedInQueue(data.trackId, !!data.isLiked);
            }
        });

        $(document).on('melenudos:track-rated', function (_e, data) {
            if (data && data.trackId) {
                setTrackRatingInQueue(data.trackId, parseInt(data.rating, 10));
            }
        });

        $(document).on('click', '.js-pause-track', function (e) {
            e.preventDefault();
            e.stopPropagation();
            togglePlay();
        });

        // ── Restauración inicial del estado (localStorage + servidor por device_id) ──
        function restoreState() {
            var restoredFromLocal = false;
            try {
                var raw = window.localStorage.getItem(localKey);
                if (raw) {
                    var parsed = JSON.parse(raw);
                    if (parsed && Array.isArray(parsed.queue) && parsed.queue.length > 0) {
                        state.queue = parsed.queue;
                        hydrateQueueUserData();
                        state.originalQueue = Array.isArray(parsed.originalQueue) && parsed.originalQueue.length
                            ? parsed.originalQueue
                            : parsed.queue.slice();
                        state.queueIndex = Math.max(0, Math.min(state.queue.length - 1, parseInt(parsed.queueIndex, 10) || 0));
                        state.positionSec = parseFloat(parsed.positionSec) || 0;
                        state.volume = typeof parsed.volume === 'number' ? parsed.volume : state.volume;
                        state.isMuted = !!parsed.isMuted;
                        state.shuffle = !!parsed.shuffle;
                        state.repeatMode = parsed.repeatMode || state.repeatMode;
                        state.quality = typeof parsed.quality === 'number' ? parsed.quality : state.quality;
                        restoredFromLocal = true;
                        loadCurrentTrack(false, state.positionSec);
                        renderQueueDrawer();
                        $(document).trigger('melenudos:queue-changed', [state.queue]);
                    }
                }
            } catch (_e) {}

            if (!restoredFromLocal && userId > 0) {
                $.getJSON('/api/reproductor/estado', { device_id: deviceId }, function (res) {
                    if (res && res.state && Array.isArray(res.state.queue) && res.state.queue.length > 0) {
                        state.queue = res.state.queue;
                        hydrateQueueUserData();
                        state.originalQueue = res.state.queue.slice();
                        state.queueIndex = Math.max(0, Math.min(state.queue.length - 1, parseInt(res.state.queue_index, 10) || 0));
                        state.positionSec = parseFloat(res.state.position_sec) || 0;
                        state.volume = typeof res.state.volume === 'number' ? res.state.volume : state.volume;
                        state.isMuted = !!res.state.is_muted;
                        state.shuffle = !!res.state.shuffle_enabled;
                        state.repeatMode = res.state.repeat_mode || 'off';
                        state.quality = typeof res.state.stream_quality === 'number' ? res.state.stream_quality : state.quality;
                        loadCurrentTrack(false, state.positionSec);
                        renderQueueDrawer();
                        $(document).trigger('melenudos:queue-changed', [state.queue]);
                    } else {
                        renderControls();
                        renderQueueDrawer();
                        $(document).trigger('melenudos:queue-changed', [state.queue]);
                    }
                });
            } else if (!restoredFromLocal) {
                renderControls();
                renderQueueDrawer();
                $(document).trigger('melenudos:queue-changed', [state.queue]);
            }
            updateDetailedQueueActiveRow();
        }

        function clearQueue() {
            state.queue = [];
            state.originalQueue = [];
            state.queueIndex = 0;
            state.positionSec = 0;
            saveLocalState();
            loadCurrentTrack(false, 0);
            renderControls();
            renderQueueDrawer();
            scheduleServerSync();
            $(document).trigger('melenudos:queue-changed', [state.queue]);
            broadcastActivePlayback();
        }

        M.player = {
            playNow: playNow,
            playNext: playNext,
            enqueue: enqueue,
            togglePlay: togglePlay,
            pause: pause,
            play: play,
            jumpToQueueIndex: jumpToQueueIndex,
            reorderQueue: reorderQueue,
            updateDetailedQueueActiveRow: updateDetailedQueueActiveRow,
            updateTrackLike: setTrackLikedInQueue,
            updateTrackRating: setTrackRatingInQueue,
            clearQueue: clearQueue,
            setQueue: function (newQueue, currentTrackId) {
                if (!Array.isArray(newQueue)) return;
                state.queue = newQueue;
                if (typeof currentTrackId !== 'undefined' && currentTrackId !== null) {
                    var foundIdx = -1;
                    for (var i = 0; i < state.queue.length; i++) {
                        if (Number(state.queue[i].id) === Number(currentTrackId)) {
                            foundIdx = i;
                            break;
                        }
                    }
                    if (foundIdx >= 0) {
                        state.queueIndex = foundIdx;
                    }
                }
                state.queueIndex = Math.max(0, Math.min(Math.max(0, state.queue.length - 1), state.queueIndex));
                saveLocalState();
                renderControls();
                renderQueueDrawer();
                scheduleServerSync();
                $(document).trigger('melenudos:queue-changed', [state.queue]);
            },
            removeFromQueue: function (idx) {
                if (idx >= 0 && idx < state.queue.length) {
                    var removingCurrent = (idx === state.queueIndex);
                    state.queue.splice(idx, 1);
                    if (idx < state.queueIndex) {
                        state.queueIndex--;
                    } else if (state.queueIndex >= state.queue.length) {
                        state.queueIndex = Math.max(0, state.queue.length - 1);
                    }
                    saveLocalState();
                    if (removingCurrent) {
                        loadCurrentTrack(!audio.paused, 0);
                    } else {
                        renderControls();
                        renderQueueDrawer();
                        scheduleServerSync();
                    }
                    $(document).trigger('melenudos:queue-changed', [state.queue]);
                }
            },
            getState: function () { return state; }
        };

        initMediaSessionHandlers();
        restoreState();
    });
})(window.jQuery, window.Melenudos);
