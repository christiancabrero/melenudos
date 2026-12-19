<?php
/**
 * Sala en vivo de Playflow (Fase 6).
 * Variables: $session, $currentTrack, $queueTracks, $members, $isHost, $serverNowMs, $currentExpectedPosMs, $currentUser, $csrfToken, $chatEnabled, $messages.
 */
$isGuest = ($currentUser === null);
$canManage = ($isHost || (!$isGuest && $currentUser->isAdmin()));
?>
<div class="page-container playflow-room-container"
     id="playflow-room-app"
     data-token="<?= $this->e($session->token) ?>"
     data-is-host="<?= $isHost ? '1' : '0' ?>"
     data-is-guest="<?= $isGuest ? '1' : '0' ?>"
     data-session-name="<?= $this->e($session->name) ?>"
     data-is-playing="<?= $session->isPlaying ? '1' : '0' ?>"
     data-track-id="<?= $session->currentTrackId ?? 0 ?>"
     data-expected-pos-ms="<?= $currentExpectedPosMs ?>"
     data-server-time-ms="<?= $serverNowMs ?>">

    <?php if ($isGuest): ?>
        <div class="alert alert-info playflow-guest-banner">
            <i class="fa-solid fa-circle-info"></i>
            <span>Estás en <strong>modo consulta</strong>. Puedes ver la sala, participantes, cola y chat. Para escuchar en vivo y sincronizado o interactuar, <a href="/acceso?redirect=/playflow/<?= $this->e($session->token) ?>">inicia sesión</a>.</span>
        </div>
    <?php endif; ?>

    <!-- Cabecera de la sala -->
    <div class="playflow-room-header">
        <div class="room-title-block">
            <a href="/playflow" class="back-link" title="Volver a salas"><i class="fa-solid fa-arrow-left"></i> Salas</a>
            <h1 class="room-title"><?= $this->e($session->name) ?></h1>
            <div class="room-meta">
                <span class="room-status-badge status-syncing" id="playflow-status-beacon">
                    <span class="beacon-dot"></span> <span id="playflow-status-text">Conectando SSE...</span>
                </span>
                <?php if ($isHost): ?>
                    <span class="badge badge-accent"><i class="fa-solid fa-crown"></i> Eres el DJ Anfitrión</span>
                <?php elseif ($isGuest): ?>
                    <span class="badge badge-subtle"><i class="fa-solid fa-eye"></i> Modo Consulta</span>
                <?php else: ?>
                    <span class="badge badge-subtle"><i class="fa-solid fa-headphones"></i> Modo Oyente Sincronizado</span>
                <?php endif; ?>
            </div>
        </div>
        <div class="room-actions">
            <button type="button" class="btn btn-secondary" id="playflow-share-btn" title="Copiar enlace de la sala">
                <i class="fa-solid fa-share-nodes"></i> Compartir sala
            </button>
            <?php if ($canManage): ?>
                <form action="/playflow/<?= $this->e($session->token) ?>/cerrar" method="POST" class="d-inline inline-form" id="close-room-form">
                    <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken ?? '') ?>">
                    <button type="submit" class="btn btn-outline-secondary" id="close-room-btn" title="Finalizar sesión">
                        <i class="fa-solid fa-power-off"></i> Finalizar sala
                    </button>
                </form>
                <form action="/playflow/<?= $this->e($session->token) ?>/eliminar" method="POST" class="d-inline inline-form js-delete-playflow-form" data-confirm="¿Seguro que deseas eliminar definitivamente esta sala?">
                    <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken ?? '') ?>">
                    <button type="submit" class="btn btn-outline-danger" title="Eliminar sala definitivamente">
                        <i class="fa-solid fa-trash"></i> Eliminar sala
                    </button>
                </form>
            <?php elseif (!$isGuest): ?>
                <button type="button" class="btn btn-outline-secondary" id="playflow-leave-btn">
                    <i class="fa-solid fa-arrow-right-from-bracket"></i> Salir
                </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Contenido principal: dos columnas -->
    <div class="playflow-room-grid">
        <!-- Columna izquierda: Pista actual y Cola compartida completa -->
        <div class="playflow-main-column">
            <div class="card playflow-now-playing-card">
                <div class="now-playing-cover-box">
                    <?php
                    $currentCoverUrl = ($currentTrack !== null && empty($coversRestricted)) ? $currentTrack->coverUrl() : '';
                    ?>
                    <?php if ($currentCoverUrl !== ''): ?>
                        <img src="<?= $this->e($currentCoverUrl) ?>"
                             alt="<?= $this->e($currentTrack->title) ?>"
                             class="now-playing-img"
                             id="playflow-track-cover">
                    <?php else: ?>
                        <div class="now-playing-placeholder" id="playflow-track-cover-placeholder">
                            <i class="fa-solid fa-compact-disc"></i>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="now-playing-details">
                    <div class="now-playing-label text-muted">
                        <i class="fa-solid fa-tower-broadcast text-accent"></i> EMITIENDO EN TIEMPO REAL
                    </div>
                    <h2 class="now-playing-track-title" id="playflow-track-title">
                        <?= $currentTrack !== null ? $this->e($currentTrack->title) : 'En espera de reproducción' ?>
                    </h2>
                    <p class="now-playing-track-artist text-muted" id="playflow-track-artist">
                        <?= $currentTrack !== null ? $this->e($currentTrack->artistName ?? 'Artista desconocido') : 'El DJ no ha iniciado una canción' ?>
                    </p>
                    <p class="now-playing-track-album text-muted small" id="playflow-track-album">
                        <?= $currentTrack !== null ? $this->e($currentTrack->albumTitle ?? '') : '' ?>
                    </p>

                    <!-- Barra de progreso sincronizada -->
                    <div class="playflow-progress-wrapper">
                        <span class="time-label" id="playflow-time-current">0:00</span>
                        <div class="progress-bar-container" id="playflow-progress-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0">
                            <div class="progress-fill" id="playflow-progress-fill"></div>
                            <div class="progress-head" id="playflow-progress-head"></div>
                        </div>
                        <span class="time-label" id="playflow-time-duration">
                            <?= $currentTrack !== null ? $this->e($currentTrack->formattedDuration()) : '0:00' ?>
                        </span>
                    </div>

                    <!-- Controles según si es host, listener o guest -->
                    <div class="playflow-controls-row">
                        <?php if ($isHost): ?>
                            <div class="dj-controls-group">
                                <button type="button" class="btn btn-secondary icon-btn-lg" id="playflow-dj-prev" title="Pista anterior">
                                    <i class="fa-solid fa-backward-step"></i>
                                </button>
                                <button type="button" class="btn btn-primary btn-play-large" id="playflow-dj-playpause" title="Reproducir / Pausar para todos">
                                    <i class="fa-solid <?= $session->isPlaying ? 'fa-pause' : 'fa-play' ?>" id="playflow-play-icon"></i>
                                </button>
                                <button type="button" class="btn btn-secondary icon-btn-lg" id="playflow-dj-next" title="Pista siguiente">
                                    <i class="fa-solid fa-forward-step"></i>
                                </button>
                            </div>
                        <?php elseif (!$isGuest): ?>
                            <div class="listener-controls-group">
                                <button type="button" class="btn btn-primary btn-sync-now" id="playflow-listener-sync-btn">
                                    <i class="fa-solid fa-rotate"></i> Forzar sincronización con el DJ
                                </button>
                                <span class="drift-indicator text-muted small" id="playflow-drift-info">
                                    Deriva: <strong id="playflow-drift-ms">0 ms</strong>
                                </span>
                            </div>
                        <?php else: ?>
                            <div class="listener-controls-group">
                                <a href="/acceso?redirect=/playflow/<?= $this->e($session->token) ?>" class="btn btn-primary btn-sync-now">
                                    <i class="fa-solid fa-right-to-bracket"></i> Inicia sesión para escuchar en vivo
                                </a>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Cola de reproducción compartida completa -->
            <div class="card playflow-queue-card">
                <div class="card-header flex-header">
                    <h3 class="card-title"><i class="fa-solid fa-list-ol"></i> Cola compartida de la sala</h3>
                    <span class="badge badge-subtle" id="playflow-queue-count"><?= count($queueTracks) ?> <?= count($queueTracks) === 1 ? 'pista' : 'pistas' ?></span>
                </div>
                <div class="card-body p-0">
                    <div class="table-wrap">
                        <table class="data-table" id="playflow-queue-table">
                            <thead>
                                <tr>
                                    <th class="col-track-num">#</th>
                                    <th class="col-cover">Cover</th>
                                    <th class="col-play-actions">Play</th>
                                    <th>Título</th>
                                    <th>Artista</th>
                                    <th>Álbum</th>
                                    <th>Formato</th>
                                    <th>kHz</th>
                                    <th>Bitrate</th>
                                    <th>Duración</th>
                                    <?php if ($isHost): ?>
                                        <th class="col-actions">Acciones</th>
                                    <?php endif; ?>
                                </tr>
                            </thead>
                            <tbody id="playflow-queue-tbody">
                                <?php if ($queueTracks === []): ?>
                                    <tr id="playflow-queue-empty-row">
                                        <td colspan="<?= $isHost ? 11 : 10 ?>" class="text-center muted p-4">
                                            No hay pistas en la cola compartida. Puedes añadir canciones desde tu biblioteca, listas o cola.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($queueTracks as $idx => $t):
                                        $isCurrentTrack = ($currentTrack !== null && $currentTrack->id === $t->id);
                                        $coverUrl = empty($coversRestricted) ? $t->coverUrl() : '';
                                    ?>
                                        <tr class="selectable-item js-playflow-row-reorder <?= $isCurrentTrack ? 'is-current-row is-playing-item' : '' ?>"
                                            <?= $isHost ? 'draggable="true"' : '' ?>
                                            data-queue-index="<?= $idx ?>"
                                            data-track-id="<?= (int) $t->id ?>">
                                            <td class="col-track-num mono muted <?= $isHost ? 'js-playflow-drag-handle' : '' ?>" <?= $isHost ? 'role="button" title="Arrastra para reordenar la cola compartida"' : '' ?>>
                                                <span class="queue-num-val"><?= $isCurrentTrack ? '<i class="fa-solid fa-volume-high accent-text" aria-hidden="true"></i>' : ($idx + 1) ?></span>
                                                <?php if ($isHost): ?>
                                                    <span class="queue-drag-grip"><i class="fa-solid fa-grip-vertical"></i></span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="col-cover">
                                                <span class="table-cover-thumb">
                                                    <?php if ($coverUrl !== ''): ?>
                                                        <img src="<?= $this->e($coverUrl) ?>" alt="Portada" loading="lazy">
                                                    <?php else: ?>
                                                        <span class="table-cover-thumb-fallback"><i class="fa-solid fa-music"></i></span>
                                                    <?php endif; ?>
                                                </span>
                                            </td>
                                            <td class="col-play-actions">
                                                <?php if ($isHost): ?>
                                                    <button type="button" class="icon-btn icon-btn-sm js-playflow-track-play <?= $isCurrentTrack ? 'is-playing-track' : '' ?>"
                                                            data-track-id="<?= (int) $t->id ?>"
                                                            data-queue-index="<?= $idx ?>"
                                                            title="<?= $isCurrentTrack && $session->isPlaying ? 'Pausar' : 'Transmitir esta canción a la sala' ?>">
                                                        <i class="fa-solid <?= $isCurrentTrack && $session->isPlaying ? 'fa-pause' : 'fa-play' ?>"></i>
                                                    </button>
                                                <?php else: ?>
                                                    <span class="icon-btn icon-btn-sm text-muted">
                                                        <i class="fa-solid <?= $isCurrentTrack ? 'fa-volume-high' : 'fa-music' ?>"></i>
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="col-title"><strong><?= $this->e($t->title) ?></strong></td>
                                            <td class="muted"><?= $this->e($t->artistName ?? 'Desconocido') ?></td>
                                            <td class="muted"><?= $this->e($t->albumTitle ?? 'Desconocido') ?></td>
                                            <td><span class="badge badge-subtle"><?= $this->e(strtoupper($t->format ?? 'MP3')) ?></span></td>
                                            <td class="mono muted"><?= $this->e($t->formattedSampleRate()) ?></td>
                                            <td class="mono muted"><?= $this->e($t->formattedBitrate()) ?></td>
                                            <td class="mono muted"><?= $this->e($t->formattedDuration()) ?></td>
                                            <?php if ($isHost): ?>
                                                <td class="col-actions">
                                                    <button type="button" class="icon-btn icon-btn-sm btn-danger-ghost js-playflow-track-remove"
                                                            data-queue-index="<?= $idx ?>"
                                                            data-track-id="<?= (int) $t->id ?>"
                                                            title="Quitar de la cola compartida">
                                                        <i class="fa-solid fa-xmark"></i>
                                                    </button>
                                                </td>
                                            <?php endif; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Columna derecha: Participantes conectados, Cómo funciona y Chat -->
        <div class="playflow-side-column">
            <!-- Oyentes en sala -->
            <div class="card playflow-members-card">
                <div class="card-header flex-header">
                    <h3 class="card-title"><i class="fa-solid fa-users"></i> Oyentes en sala</h3>
                    <span class="badge badge-accent" id="playflow-members-count"><?= count($members) ?></span>
                </div>
                <div class="card-body">
                    <div class="members-list" id="playflow-members-list">
                        <?php foreach ($members as $m): ?>
                            <div class="member-item <?= $m->isHost ? 'is-host' : '' ?>" data-member-id="<?= $m->id ?>">
                                <div class="member-avatar">
                                    <?php if (!empty($m->avatarUrl)): ?>
                                        <img src="<?= $this->e($m->avatarUrl) ?>" alt="<?= $this->e($m->displayName) ?>">
                                    <?php else: ?>
                                        <div class="avatar-fallback"><?= mb_strtoupper(mb_substr($m->displayName, 0, 2)) ?></div>
                                    <?php endif; ?>
                                    <span class="member-beacon <?= $m->isSynced ? 'beacon-green' : 'beacon-yellow' ?>" title="<?= $m->isSynced ? 'Sincronizado' : 'Ajustando' ?>"></span>
                                </div>
                                <div class="member-details">
                                    <span class="member-name">
                                        <?= $this->e($m->displayName) ?>
                                        <?php if ($m->isHost): ?>
                                            <span class="badge badge-accent badge-xs"><i class="fa-solid fa-crown"></i> DJ</span>
                                        <?php endif; ?>
                                    </span>
                                    <span class="member-state text-muted small">
                                        <?= $m->isSynced ? 'En perfecta sincronía' : 'Ajustando latencia...' ?>
                                    </span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- Ayuda y atajos: Cómo funciona -->
            <div class="card playflow-help-card">
                <div class="card-body">
                    <h4 class="help-title"><i class="fa-solid fa-circle-info text-accent"></i> ¿Cómo funciona?</h4>
                    <p class="help-desc text-muted small">
                        El servidor calcula la posición compartida en milisegundos mediante marcas de tiempo continuas.
                        Si tu audio se desfasa por retardo de red o buffering, Playflow realiza un micro-ajuste automático
                        de velocidad invisible para volver al compás exacto del DJ.
                    </p>
                </div>
            </div>

            <!-- Chat en vivo de usuarios debajo de Cómo funciona -->
            <?php if (!empty($chatEnabled)): ?>
                <div class="card playflow-chat-card" id="playflow-chat-card">
                    <div class="card-header flex-header">
                        <h4 class="help-title mb-0"><i class="fa-solid fa-comments text-accent"></i> Chat de la sala</h4>
                    </div>
                    <div class="card-body playflow-chat-body">
                        <div class="playflow-chat-messages" id="playflow-chat-messages">
                            <?php if (empty($messages)): ?>
                                <div class="chat-empty-hint muted small" id="playflow-chat-empty">No hay mensajes aún. ¡Di hola a la sala!</div>
                            <?php else: ?>
                                <?php foreach ($messages as $msg):
                                    $isOwn = ($currentUser !== null && $currentUser->id === (int) ($msg['user_id'] ?? 0));
                                ?>
                                    <div class="chat-message <?= $isOwn ? 'is-own' : '' ?>">
                                        <div class="chat-meta">
                                            <strong><?= $this->e($msg['display_name']) ?></strong>
                                            <span class="chat-time muted"><?= $this->e($msg['time'] ?? '') ?></span>
                                        </div>
                                        <div class="chat-text"><?= $this->e($msg['message']) ?></div>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>

                        <?php if ($currentUser !== null): ?>
                            <form id="playflow-chat-form" class="playflow-chat-form">
                                <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken ?? '') ?>">
                                <input type="text" id="playflow-chat-input" class="form-control input-sm" placeholder="Escribe un mensaje en la sala…" maxlength="500" required autocomplete="off">
                                <button type="submit" class="btn btn-sm btn-primary" id="playflow-chat-send-btn" title="Enviar mensaje">
                                    <i class="fa-solid fa-paper-plane"></i>
                                </button>
                            </form>
                        <?php else: ?>
                            <div class="chat-guest-notice muted small">
                                <a href="/acceso?redirect=/playflow/<?= $this->e($session->token) ?>">Inicia sesión</a> para enviar mensajes al chat.
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>
