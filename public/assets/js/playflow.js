/**
 * Melenudos Playflow · Sincronización de audio en tiempo real mediante SSE (Fase 6).
 */
(function ($) {
    'use strict';

    window.Melenudos = window.Melenudos || {};

    const Playflow = {
        eventSource: null,
        sessionToken: null,
        isHost: false,
        isGuest: false,
        clockOffsetMs: 0,
        deviceToken: null,
        heartbeatTimer: null,
        syncCheckTimer: null,
        currentTrackId: null,
        referencePosMs: 0,
        referenceTsMs: 0,
        isPlaying: false,
        playbackRate: 1.0,

        init: function () {
            this.bindGlobalEvents();
            this.checkRoomContext();
        },

        getDeviceToken: function () {
            let token = localStorage.getItem('melenudos_playflow_device_token');
            if (!token) {
                token = 'dev_' + Math.random().toString(36).substring(2, 15) + Date.now().toString(36);
                localStorage.setItem('melenudos_playflow_device_token', token);
            }
            return token;
        },

        bindGlobalEvents: function () {
            const self = this;

            // Modal de crear sala en /playflow
            $(document).on('click', '#open-create-playflow-modal, #open-create-playflow-modal-2, #empty-create-playflow-btn', function (e) {
                e.preventDefault();
                $('#create-playflow-modal').prop('hidden', false);
                $('#playflow-name-input').trigger('focus');
            });

            $(document).on('click', '#close-playflow-modal-btn, #cancel-playflow-modal-btn', function () {
                $('#create-playflow-modal').prop('hidden', true);
            });

            // Enviar formulario de creación por AJAX para no cortar audio
            $(document).on('submit', '#create-playflow-form', function (e) {
                e.preventDefault();
                const $form = $(this);
                const name = $('#playflow-name-input').val();
                const importQueue = $('#playflow-import-queue').is(':checked');

                let queueTracks = [];
                let currentTrackId = null;
                if (importQueue && window.Melenudos.player) {
                    const state = window.Melenudos.player.getState ? window.Melenudos.player.getState() : {};
                    if (state.currentTrack) {
                        currentTrackId = state.currentTrack.id;
                    }
                    if (Array.isArray(state.queue)) {
                        queueTracks = state.queue.map(t => t.id);
                    }
                }

                const postData = {
                    name: name,
                    device_token: self.getDeviceToken(),
                    track_id: currentTrackId,
                    queue: queueTracks,
                    _csrf: $form.find('input[name="_csrf"]').val() || Melenudos.csrfToken
                };

                $.ajax({
                    url: '/playflow/crear',
                    method: 'POST',
                    data: postData,
                    dataType: 'json',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    success: function (res) {
                        $('#create-playflow-modal').fadeOut(100);
                        if (res && res.token) {
                            if (window.Melenudos.router && typeof window.Melenudos.router.navigate === 'function') {
                                window.Melenudos.router.navigate('/playflow/' + res.token);
                            } else {
                                window.location.href = '/playflow/' + res.token;
                            }
                        }
                    },
                    error: function (xhr) {
                        const msg = xhr.responseJSON && xhr.responseJSON.error ? xhr.responseJSON.error : 'Error al crear la sala.';
                        if (window.Melenudos.toast) {
                            window.Melenudos.toast(msg, 'error');
                        } else {
                            alert(msg);
                        }
                    }
                });
            });

            // Eliminar sala con confirmación
            $(document).on('submit', '.js-delete-playflow-form', function (e) {
                const confirmMsg = $(this).data('confirm') || '¿Seguro que deseas eliminar definitivamente esta sala?';
                if (!window.confirm(confirmMsg)) {
                    e.preventDefault();
                    return false;
                }
            });

            // Finalizar sala con confirmación
            $(document).on('submit', '.js-close-playflow-form', function (e) {
                if (!window.confirm('¿Deseas finalizar la sesión compartida de esta sala?')) {
                    e.preventDefault();
                    return false;
                }
            });

            // Añadir pista individual a Playflow
            $(document).on('click', '.js-playflow-add-track', function (e) {
                e.preventDefault();
                e.stopPropagation();
                const trackId = parseInt($(this).data('track-id'), 10);
                if (trackId > 0) {
                    self.addTracksToActiveRoom([trackId]);
                }
            });

            // Añadir toda la cola actual a Playflow
            $(document).on('click', '.js-playflow-add-queue', function (e) {
                e.preventDefault();
                e.stopPropagation();
                let trackIds = [];
                if (window.Melenudos.player && typeof window.Melenudos.player.getState === 'function') {
                    const pState = window.Melenudos.player.getState();
                    if (pState && Array.isArray(pState.queue)) {
                        trackIds = pState.queue.map(function (t) { return t.id; }).filter(Boolean);
                    }
                }
                if (!trackIds.length) {
                    if (window.Melenudos.toast) {
                        window.Melenudos.toast('La cola de reproducción está vacía.', 'info');
                    }
                    return;
                }
                self.addTracksToActiveRoom(trackIds);
            });

            // Añadir lista de reproducción completa a Playflow
            $(document).on('click', '.js-playflow-playlist', function (e) {
                e.preventDefault();
                e.stopPropagation();
                const playlistId = parseInt($(this).data('playlist-id'), 10);
                if (playlistId <= 0) return;

                $.ajax({
                    url: '/api/listas/' + playlistId,
                    method: 'GET',
                    dataType: 'json',
                    headers: { 'Accept': 'application/json' },
                    success: function (res) {
                        if (res && Array.isArray(res.track_ids) && res.track_ids.length > 0) {
                            self.addTracksToActiveRoom(res.track_ids);
                        } else {
                            if (window.Melenudos.toast) {
                                window.Melenudos.toast('La lista no contiene canciones para añadir.', 'info');
                            }
                        }
                    },
                    error: function () {
                        if (window.Melenudos.toast) {
                            window.Melenudos.toast('No se pudieron obtener las canciones de la lista.', 'error');
                        }
                    }
                });
            });

            // Re-ejecutar cuando PJAX/Router carga una nueva página
            $(document).on('melenudos:page-loaded melenudos:pageload', function () {
                self.checkRoomContext();
            });
        },

        addTracksToActiveRoom: function (trackIds) {
            const self = this;
            if (!Array.isArray(trackIds) || !trackIds.length) return;

            const targetToken = self.sessionToken || window.__PLAYFLOW_TOKEN__;
            if (targetToken) {
                self.sendTracksToSession(targetToken, trackIds);
                return;
            }

            // Consultar si el usuario tiene una sala activa
            $.getJSON('/playflow/mi-sala')
                .done(function (res) {
                    if (res && res.active && res.token) {
                        self.sendTracksToSession(res.token, trackIds, res.name);
                    } else {
                        if (window.confirm('No tienes ninguna sala activa en Playflow. ¿Deseas ir a Playflow para iniciar una sesión compartida?')) {
                            window.location.href = '/playflow';
                        }
                    }
                })
                .fail(function () {
                    if (window.confirm('No tienes ninguna sala activa en Playflow. ¿Deseas ir a Playflow para iniciar una sala?')) {
                        window.location.href = '/playflow';
                    }
                });
        },

        sendTracksToSession: function (token, trackIds, roomName) {
            const csrf = Melenudos.csrfToken || $('input[name="_csrf"]').first().val();
            $.ajax({
                url: '/playflow/' + encodeURIComponent(token) + '/cola/anadir',
                method: 'POST',
                data: {
                    track_ids: trackIds,
                    _csrf: csrf
                },
                dataType: 'json',
                success: function (res) {
                    const count = trackIds.length;
                    const suffix = roomName ? ' a la sala "' + roomName + '"' : ' a la sala de Playflow';
                    const msg = count === 1 ? 'Pista añadida' + suffix + '.' : (count + ' pistas añadidas' + suffix + '.');
                    if (window.Melenudos.toast) {
                        window.Melenudos.toast(msg, 'success');
                    }
                },
                error: function (xhr) {
                    const err = xhr.responseJSON && xhr.responseJSON.error ? xhr.responseJSON.error : 'Error al añadir canciones a la sala.';
                    if (window.Melenudos.toast) {
                        window.Melenudos.toast(err, 'error');
                    }
                }
            });
        },

        checkRoomContext: function () {
            const $roomApp = $('#playflow-room-app');
            if ($roomApp.length === 0) {
                this.teardown();
                return;
            }

            this.sessionToken = $roomApp.data('token');
            this.isHost = $roomApp.data('is-host') === 1 || $roomApp.data('is-host') === '1';
            this.isGuest = $roomApp.data('is-guest') === 1 || $roomApp.data('is-guest') === '1';
            this.currentTrackId = parseInt($roomApp.data('track-id'), 10) || null;
            this.referencePosMs = parseInt($roomApp.data('expected-pos-ms'), 10) || 0;
            this.isPlaying = $roomApp.data('is-playing') === 1 || $roomApp.data('is-playing') === '1';
            this.referenceTsMs = parseInt($roomApp.data('server-time-ms'), 10) || Date.now();

            window.__PLAYFLOW_TOKEN__ = this.sessionToken;
            $('#player-playflow')
                .addClass('is-active')
                .attr('title', 'Playflow activo: ' + (this.isHost ? 'Transmitiendo en vivo' : (this.isGuest ? 'Modo consulta' : 'Escuchando en vivo')));

            this.calibrateClock(() => {
                this.connectSSE();
                this.bindRoomControls();
                if (!this.isGuest) {
                    this.startHeartbeat();
                }
            });
        },

        calibrateClock: function (callback) {
            const self = this;
            const t0 = Date.now();
            $.ajax({
                url: '/api/time',
                method: 'GET',
                cache: false,
                success: function (res) {
                    if (res && res.server_time_ms) {
                        const t1 = Date.now();
                        const rtt = t1 - t0;
                        self.clockOffsetMs = res.server_time_ms + Math.round(rtt / 2) - t1;
                    }
                    if (typeof callback === 'function') {
                        callback();
                    }
                },
                error: function () {
                    if (typeof callback === 'function') {
                        callback();
                    }
                }
            });
        },

        getServerNowMs: function () {
            return Date.now() + this.clockOffsetMs;
        },

        getExpectedPositionMs: function () {
            if (!this.isPlaying) {
                return this.referencePosMs;
            }
            const elapsed = Math.max(0, this.getServerNowMs() - this.referenceTsMs);
            return this.referencePosMs + Math.round(elapsed * this.playbackRate);
        },

        connectSSE: function () {
            if (this.eventSource) {
                this.eventSource.close();
            }

            const self = this;
            const sseUrl = '/playflow/' + encodeURIComponent(this.sessionToken) + '/sse';
            const es = new EventSource(sseUrl);
            this.eventSource = es;

            es.onopen = function () {
                $('#playflow-status-beacon')
                    .removeClass('status-disconnected')
                    .addClass('status-synced');
                $('#playflow-status-text').text('Sincronizado');
            };

            es.onerror = function () {
                $('#playflow-status-beacon')
                    .removeClass('status-synced')
                    .addClass('status-disconnected');
                $('#playflow-status-text').text('Reconectando...');
            };

            es.addEventListener('play', function (e) {
                const data = JSON.parse(e.data);
                self.applySyncEvent('play', data);
            });

            es.addEventListener('pause', function (e) {
                const data = JSON.parse(e.data);
                self.applySyncEvent('pause', data);
            });

            es.addEventListener('seek', function (e) {
                const data = JSON.parse(e.data);
                self.applySyncEvent('seek', data);
            });

            es.addEventListener('track_change', function (e) {
                const data = JSON.parse(e.data);
                self.applySyncEvent('track_change', data);
            });

            es.addEventListener('queue_change', function (e) {
                const data = JSON.parse(e.data);
                if (data && Array.isArray(data.queue)) {
                    $('#playflow-queue-count').text(data.queue.length + (data.queue.length === 1 ? ' pista' : ' pistas'));
                }
            });

            es.addEventListener('chat_message', function (e) {
                const data = JSON.parse(e.data);
                self.appendChatMessage(data);
            });

            es.addEventListener('session_closed', function (e) {
                let isDeleted = false;
                try {
                    const data = JSON.parse(e.data);
                    isDeleted = !!data.deleted;
                } catch (_e) {}

                const msg = isDeleted ? 'La sala ha sido eliminada por el anfitrión.' : 'El DJ anfitrión ha finalizado la sala.';
                if (window.Melenudos.toast) {
                    window.Melenudos.toast(msg, 'info');
                }
                setTimeout(function () {
                    if (window.Melenudos.router) {
                        window.Melenudos.router.navigate('/playflow');
                    } else {
                        window.location.href = '/playflow';
                    }
                }, 1500);
            });

            es.addEventListener('member_joined', function (e) {
                const data = JSON.parse(e.data);
                if (window.Melenudos.toast) {
                    window.Melenudos.toast((data.display_name || 'Un oyente') + ' se ha unido a la sala.', 'info');
                }
            });

            es.addEventListener('member_left', function () {
                // Actualización pasiva de presencia
            });
        },

        appendChatMessage: function (data) {
            if (!data || !data.message) return;
            const $container = $('#playflow-chat-messages');
            if (!$container.length) return;

            $('#playflow-chat-empty').remove();
            const currentUid = (window.Melenudos && window.Melenudos.userId) ? parseInt(window.Melenudos.userId, 10) : 0;
            const isOwn = (currentUid > 0 && currentUid === parseInt(data.user_id, 10));

            const $msg = $('<div>').addClass('chat-message' + (isOwn ? ' is-own' : ''))
                .append(
                    $('<div>').addClass('chat-meta')
                        .append($('<strong>').text(data.display_name || 'Usuario'))
                        .append($('<span>').addClass('chat-time muted').text(data.time || ''))
                )
                .append($('<div>').addClass('chat-text').text(data.message));

            $container.append($msg);
            $container.scrollTop($container.prop('scrollHeight'));
        },

        applySyncEvent: function (action, data) {
            this.referencePosMs = data.position_ms !== undefined ? data.position_ms : this.referencePosMs;
            this.referenceTsMs = data.server_time_ms || this.getServerNowMs();
            this.isPlaying = !!data.is_playing;
            this.playbackRate = data.playback_rate || 1.0;

            const newTrackId = data.track_id ? parseInt(data.track_id, 10) : null;
            const trackChanged = newTrackId && newTrackId !== this.currentTrackId;
            if (newTrackId) {
                this.currentTrackId = newTrackId;
            }

            // Actualizar icono DJ Play/Pause
            const $djIcon = $('#playflow-play-icon');
            if (this.isPlaying) {
                $djIcon.removeClass('fa-play').addClass('fa-pause');
            } else {
                $djIcon.removeClass('fa-pause').addClass('fa-play');
            }

            // Actualizar fila activa en la tabla de cola compartida
            if (newTrackId) {
                $('#playflow-queue-tbody tr').each(function () {
                    const rowId = parseInt($(this).data('track-id'), 10);
                    const isRowMatch = (rowId === newTrackId);
                    $(this).toggleClass('is-current-row is-playing-item', isRowMatch);
                    const $playBtn = $(this).find('.js-playflow-track-play');
                    if ($playBtn.length) {
                        $playBtn.toggleClass('is-playing-track', isRowMatch);
                        $playBtn.find('i').attr('class', 'fa-solid ' + (isRowMatch && data.is_playing ? 'fa-pause' : 'fa-play'));
                    }
                });
            }

            // En modo consulta (invitado sin login) no manipulamos el reproductor de audio
            if (this.isGuest) {
                return;
            }

            if (this.isHost) {
                return;
            }

            // Modo oyente (seguidor): sincronizar audio nativo con el reproductor Melenudos
            if (window.Melenudos.player) {
                const player = window.Melenudos.player;
                const audio = player.getAudioElement ? player.getAudioElement() : null;

                if (trackChanged && newTrackId) {
                    player.playTrack(newTrackId, () => {
                        const targetSec = this.getExpectedPositionMs() / 1000;
                        if (audio) {
                            audio.currentTime = targetSec;
                            if (this.isPlaying) {
                                audio.play().catch(() => {});
                            } else {
                                audio.pause();
                            }
                        }
                    });
                    return;
                }

                if (audio) {
                    if (this.isPlaying && audio.paused) {
                        audio.play().catch(() => {});
                    } else if (!this.isPlaying && !audio.paused) {
                        audio.pause();
                    }

                    this.adjustDrift(audio);
                }
            }
        },

        adjustDrift: function (audio) {
            if (!audio || !this.isPlaying) {
                return;
            }

            const currentPosMs = Math.round(audio.currentTime * 1000);
            const expectedPosMs = this.getExpectedPositionMs();
            const driftMs = currentPosMs - expectedPosMs;

            $('#playflow-drift-ms').text(driftMs + ' ms');

            if (Math.abs(driftMs) > 500) {
                audio.currentTime = expectedPosMs / 1000;
                audio.playbackRate = 1.0;
            } else if (Math.abs(driftMs) > 80) {
                audio.playbackRate = driftMs > 0 ? 0.97 : 1.03;
            } else {
                audio.playbackRate = 1.0;
            }
        },

        bindRoomControls: function () {
            const self = this;

            // Compartir enlace
            $('#playflow-share-btn').off('click').on('click', function () {
                const roomUrl = window.location.origin + '/playflow/' + encodeURIComponent(self.sessionToken);
                navigator.clipboard.writeText(roomUrl).then(function () {
                    if (window.Melenudos.toast) {
                        window.Melenudos.toast('Enlace copiado al portapapeles.', 'success');
                    } else {
                        alert('Enlace copiado: ' + roomUrl);
                    }
                }).catch(function () {
                    prompt('Copia el enlace de la sala:', roomUrl);
                });
            });

            // Botón oyente para forzar sync manual
            $('#playflow-listener-sync-btn').off('click').on('click', function () {
                if (window.Melenudos.player) {
                    const audio = window.Melenudos.player.getAudioElement ? window.Melenudos.player.getAudioElement() : null;
                    if (audio) {
                        const targetSec = self.getExpectedPositionMs() / 1000;
                        audio.currentTime = targetSec;
                        if (self.isPlaying) {
                            audio.play().catch(() => {});
                        }
                    }
                }
                if (window.Melenudos.toast) {
                    window.Melenudos.toast('Sincronizado con el compás del DJ.', 'success');
                }
            });

            // Chat de la sala: envío de mensajes
            $('#playflow-chat-form').off('submit').on('submit', function (e) {
                e.preventDefault();
                const $input = $('#playflow-chat-input');
                const text = $.trim($input.val());
                if (!text || !self.sessionToken) return;

                const csrf = Melenudos.csrfToken || $(this).find('input[name="_csrf"]').val();
                $.ajax({
                    url: '/playflow/' + encodeURIComponent(self.sessionToken) + '/chat',
                    method: 'POST',
                    data: {
                        message: text,
                        _csrf: csrf
                    },
                    dataType: 'json',
                    success: function () {
                        $input.val('').focus();
                    },
                    error: function (xhr) {
                        const err = xhr.responseJSON && xhr.responseJSON.error ? xhr.responseJSON.error : 'No se pudo enviar el mensaje.';
                        if (window.Melenudos.toast) {
                            window.Melenudos.toast(err, 'error');
                        }
                    }
                });
            });

            // Controles del DJ anfitrión
            if (this.isHost) {
                $('#playflow-dj-playpause').off('click').on('click', function () {
                    self.isPlaying = !self.isPlaying;
                    const $icon = $('#playflow-play-icon');
                    if (self.isPlaying) {
                        $icon.removeClass('fa-play').addClass('fa-pause');
                    } else {
                        $icon.removeClass('fa-pause').addClass('fa-play');
                    }

                    let curPosMs = 0;
                    if (window.Melenudos.player) {
                        const audio = window.Melenudos.player.getAudioElement ? window.Melenudos.player.getAudioElement() : null;
                        if (audio) {
                            if (self.isPlaying) {
                                audio.play().catch(() => {});
                            } else {
                                audio.pause();
                            }
                            curPosMs = Math.round(audio.currentTime * 1000);
                        }
                    }

                    self.broadcastAction(self.isPlaying ? 'play' : 'pause', {
                        position_ms: curPosMs,
                        is_playing: self.isPlaying ? 1 : 0
                    });
                });

                $('#playflow-dj-next').off('click').on('click', function () {
                    if (window.Melenudos.player && typeof window.Melenudos.player.playNext === 'function') {
                        window.Melenudos.player.playNext();
                    }
                });

                $('#playflow-dj-prev').off('click').on('click', function () {
                    if (window.Melenudos.player && typeof window.Melenudos.player.playPrevious === 'function') {
                        window.Melenudos.player.playPrevious();
                    }
                });

                // Reproducir pista individual desde la cola compartida
                $(document).off('click', '.js-playflow-track-play').on('click', '.js-playflow-track-play', function (e) {
                    e.preventDefault();
                    const trackId = parseInt($(this).data('track-id'), 10);
                    if (!trackId) return;

                    if (self.currentTrackId === trackId) {
                        // Alternar pausa / play
                        $('#playflow-dj-playpause').trigger('click');
                        return;
                    }

                    if (window.Melenudos.player && typeof window.Melenudos.player.playTrack === 'function') {
                        window.Melenudos.player.playTrack(trackId);
                    }

                    self.currentTrackId = trackId;
                    self.isPlaying = true;
                    self.referencePosMs = 0;
                    self.referenceTsMs = self.getServerNowMs();

                    self.broadcastAction('track_change', {
                        track_id: trackId,
                        position_ms: 0,
                        is_playing: 1
                    });
                });

                // Quitar pista de la cola compartida
                $(document).off('click', '.js-playflow-track-remove').on('click', '.js-playflow-track-remove', function (e) {
                    e.preventDefault();
                    const $row = $(this).closest('tr');
                    $row.remove();

                    const newQueue = [];
                    $('#playflow-queue-tbody tr').each(function () {
                        const tid = parseInt($(this).data('track-id'), 10);
                        if (tid > 0) newQueue.push(tid);
                    });

                    // Actualizar numeración
                    $('#playflow-queue-tbody tr').each(function (idx) {
                        $(this).find('.queue-num-val').text(idx + 1);
                        $(this).attr('data-queue-index', idx);
                    });
                    $('#playflow-queue-count').text(newQueue.length + (newQueue.length === 1 ? ' pista' : ' pistas'));

                    self.broadcastAction('queue_change', {
                        queue: newQueue
                    });
                });

                // Drag & Drop reorder en la cola compartida
                let draggedRow = null;
                $(document).off('dragstart', '#playflow-queue-table .js-playflow-row-reorder').on('dragstart', '#playflow-queue-table .js-playflow-row-reorder', function (e) {
                    draggedRow = this;
                    $(this).addClass('is-dragging');
                    if (e.originalEvent && e.originalEvent.dataTransfer) {
                        e.originalEvent.dataTransfer.effectAllowed = 'move';
                        e.originalEvent.dataTransfer.setData('text/plain', $(this).data('track-id'));
                    }
                });

                $(document).off('dragover', '#playflow-queue-table .js-playflow-row-reorder').on('dragover', '#playflow-queue-table .js-playflow-row-reorder', function (e) {
                    e.preventDefault();
                    if (!draggedRow || draggedRow === this) return;
                    const rect = this.getBoundingClientRect();
                    const next = (e.originalEvent.clientY - rect.top) / (rect.bottom - rect.top) > 0.5;
                    const $tbody = $('#playflow-queue-tbody');
                    $tbody[0].insertBefore(draggedRow, next ? this.nextSibling : this);
                });

                $(document).off('dragend', '#playflow-queue-table .js-playflow-row-reorder').on('dragend', '#playflow-queue-table .js-playflow-row-reorder', function () {
                    $(this).removeClass('is-dragging');
                    draggedRow = null;

                    const newQueue = [];
                    $('#playflow-queue-tbody tr').each(function (idx) {
                        const tid = parseInt($(this).data('track-id'), 10);
                        if (tid > 0) newQueue.push(tid);
                        $(this).find('.queue-num-val').text(idx + 1);
                        $(this).attr('data-queue-index', idx);
                    });

                    self.broadcastAction('queue_change', {
                        queue: newQueue
                    });
                });
            }

            // Barra de progreso visual periódica
            if (this.syncCheckTimer) {
                clearInterval(this.syncCheckTimer);
            }
            this.syncCheckTimer = setInterval(function () {
                self.updateRoomProgressUI();
            }, 500);
        },

        updateRoomProgressUI: function () {
            const expectedMs = this.getExpectedPositionMs();
            const totalSec = Math.floor(expectedMs / 1000);
            const m = Math.floor(totalSec / 60);
            const s = totalSec % 60;
            $('#playflow-time-current').text(m + ':' + (s < 10 ? '0' : '') + s);

            if (window.Melenudos.player) {
                const audio = window.Melenudos.player.getAudioElement ? window.Melenudos.player.getAudioElement() : null;
                if (audio && audio.duration && !isNaN(audio.duration) && audio.duration > 0) {
                    const pct = Math.min(100, Math.max(0, (audio.currentTime / audio.duration) * 100));
                    $('#playflow-progress-fill').css('width', pct + '%');
                    $('#playflow-progress-head').css('left', pct + '%');
                }
            }
        },

        broadcastAction: function (action, extraData) {
            if (!this.sessionToken || !this.isHost) {
                return;
            }

            const postData = Object.assign({
                action: action,
                track_id: this.currentTrackId,
                position_ms: this.referencePosMs,
                is_playing: this.isPlaying ? 1 : 0,
                playback_rate: this.playbackRate,
                _csrf: Melenudos.csrfToken
            }, extraData || {});

            $.ajax({
                url: '/playflow/' + encodeURIComponent(this.sessionToken) + '/sync',
                method: 'POST',
                data: postData,
                dataType: 'json',
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
        },

        startHeartbeat: function () {
            const self = this;
            if (this.heartbeatTimer) {
                clearInterval(this.heartbeatTimer);
            }

            this.heartbeatTimer = setInterval(function () {
                if (!self.sessionToken || self.isGuest) {
                    return;
                }

                $.ajax({
                    url: '/playflow/' + encodeURIComponent(self.sessionToken) + '/heartbeat',
                    method: 'POST',
                    data: {
                        device_token: self.getDeviceToken(),
                        is_synced: 1,
                        _csrf: Melenudos.csrfToken
                    },
                    dataType: 'json'
                });
            }, 15000);
        },

        teardown: function () {
            if (this.eventSource) {
                this.eventSource.close();
                this.eventSource = null;
            }
            if (this.heartbeatTimer) {
                clearInterval(this.heartbeatTimer);
                this.heartbeatTimer = null;
            }
            if (this.syncCheckTimer) {
                clearInterval(this.syncCheckTimer);
                this.syncCheckTimer = null;
            }
            this.sessionToken = null;
            this.isHost = false;
            this.isGuest = false;
            window.__PLAYFLOW_TOKEN__ = null;
            $('#player-playflow').removeClass('is-active').attr('title', 'Playflow: Escucha compartida en vivo');
        }
    };

    $(document).ready(function () {
        Playflow.init();
    });

    window.Melenudos.playflow = Playflow;

})(jQuery);
