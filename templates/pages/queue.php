<?php
/**
 * Vista de cola de reproducción independiente y desde el menú lateral (`/cola`).
 * Sincronizada con el reproductor en tiempo real mediante Melenudos.player y localStorage.
 * Variables opcionales: $queueTracks (list<array>), $currentIndex (int).
 */
use App\Helpers\FormatHelper;

$tracks = $queueTracks ?? [];
$curIdx = (int) ($currentIndex ?? 0);
?>
<div class="page queue-window-page">
    <div class="card" id="current-queue-save-section">
        <div class="card-head">
            <div class="card-head-split">
                <div>
                    <h1><i class="fa-solid fa-list-ol accent-text" aria-hidden="true"></i> Cola de reproducción</h1>
                    <p class="muted" id="playlists-queue-subtitle">
                        <span id="queue-count-label"><?= count($tracks) ?> <?= count($tracks) === 1 ? 'pista en cola' : 'pistas en cola' ?></span> actualmente.
                    </p>
                </div>
                <div class="header-action-btns">
                    <form id="save-current-queue-form" class="inline-controls save-current-queue-form">
                        <input type="text" id="save-queue-name" placeholder="Nombre para guardar la cola…" maxlength="140" required class="input-sm">
                        <button type="submit" class="btn btn-sm" id="save-queue-submit-btn" <?= empty($tracks) ? 'disabled' : '' ?>>
                            <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>
                            <span>Guardar como lista</span>
                        </button>
                    </form>
                    <button type="button" class="btn btn-ghost btn-sm js-playflow-add-queue" title="Añadir toda la cola actual a Playflow" <?= empty($tracks) ? 'disabled' : '' ?>>
                        <i class="fa-solid fa-tower-broadcast" aria-hidden="true"></i>
                        <span>Añadir a Playflow</span>
                    </button>
                    <button type="button" class="btn btn-ghost btn-sm" id="queue-clear-btn" title="Vaciar toda la cola">
                        <i class="fa-solid fa-trash-can" aria-hidden="true"></i>
                        <span>Vaciar cola</span>
                    </button>
                </div>
            </div>
        </div>

        <div class="queue-window-body">
            <div id="full-queue-content" class="js-full-queue-container">
                <?php if (empty($tracks)): ?>
                    <p class="muted field-hint">La cola de reproducción está vacía. Añade canciones, álbumes o listas para reproducir.</p>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="data-table" id="current-queue-table">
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
                                    <th>Fav</th>
                                    <th>Valoración</th>
                                    <th>Playflow</th>
                                    <th>Duración</th>
                                    <th class="col-actions">Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($tracks as $i => $t):
                                    $isCur = ($i === $curIdx);
                                    $ratingVal = (int) ($t['rating'] ?? $t['user_rating'] ?? 0);
                                    $isLiked = !empty($t['is_liked']);
                                ?>
                                    <tr class="selectable-item js-queue-row-reorder <?= $isCur ? 'is-current-row is-playing-item' : '' ?>" draggable="true" data-queue-index="<?= $i ?>" data-track-id="<?= (int) $t['id'] ?>">
                                        <td class="col-track-num mono muted js-queue-drag-handle" role="button" title="Arrastra para reordenar la cola">
                                            <span class="queue-num-val"><?= $isCur ? '<i class="fa-solid fa-volume-high accent-text" aria-hidden="true"></i>' : ($i + 1) ?></span>
                                            <span class="queue-drag-grip"><i class="fa-solid fa-grip-vertical"></i></span>
                                        </td>
                                        <td class="col-cover">
                                            <?php if (!empty($t['album_id'])): ?>
                                                <a href="/albumes/<?= (int) $t['album_id'] ?>" class="table-cover-thumb" title="Ver álbum">
                                                    <?php if (!empty($t['cover_url'])): ?>
                                                        <img src="<?= $this->e($t['cover_url']) ?>" alt="Portada" loading="lazy">
                                                    <?php else: ?>
                                                        <span class="table-cover-thumb-fallback"><i class="fa-solid fa-music"></i></span>
                                                    <?php endif; ?>
                                                </a>
                                            <?php else: ?>
                                                <span class="table-cover-thumb">
                                                    <?php if (!empty($t['cover_url'])): ?>
                                                        <img src="<?= $this->e($t['cover_url']) ?>" alt="Portada" loading="lazy">
                                                    <?php else: ?>
                                                        <span class="table-cover-thumb-fallback"><i class="fa-solid fa-music"></i></span>
                                                    <?php endif; ?>
                                                </span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="col-play-actions">
                                            <button type="button" class="icon-btn icon-btn-sm js-queue-play-btn <?= $isCur ? 'is-playing-track' : '' ?>" data-queue-index="<?= $i ?>" data-track-id="<?= (int) $t['id'] ?>" title="<?= $isCur ? 'Pausar reproducción' : 'Reproducir' ?>" aria-label="<?= $isCur ? 'Pausar' : 'Reproducir' ?>">
                                                <i class="fa-solid <?= $isCur ? 'fa-pause' : 'fa-play' ?>"></i>
                                            </button>
                                        </td>
                                        <td class="col-title"><strong><?= $this->e($t['title'] ?? 'Sin título') ?></strong></td>
                                        <td class="muted">
                                            <?php if (!empty($t['artist_id'])): ?>
                                                <a href="/artistas/<?= (int) $t['artist_id'] ?>" class="table-link"><?= $this->e($t['artist_name'] ?? 'Desconocido') ?></a>
                                            <?php else: ?>
                                                <?= $this->e($t['artist_name'] ?? 'Desconocido') ?>
                                            <?php endif; ?>
                                        </td>
                                        <td class="muted">
                                            <?php if (!empty($t['album_id'])): ?>
                                                <a href="/albumes/<?= (int) $t['album_id'] ?>" class="table-link"><?= $this->e($t['album_title'] ?? 'Desconocido') ?></a>
                                            <?php else: ?>
                                                <?= $this->e($t['album_title'] ?? 'Desconocido') ?>
                                            <?php endif; ?>
                                        </td>
                                        <td><span class="badge badge-subtle"><?= $this->e(strtoupper($t['format'] ?? 'MP3')) ?></span></td>
                                        <td class="mono muted"><?= $this->e($t['sample_rate_formatted'] ?? '—') ?></td>
                                        <td class="mono muted"><?= $this->e($t['bitrate_formatted'] ?? '—') ?></td>
                                        <td>
                                            <button type="button" class="icon-btn icon-btn-sm js-toggle-like <?= $isLiked ? 'is-liked' : '' ?>" data-track-id="<?= (int) $t['id'] ?>" title="Favorito">
                                                <i class="<?= $isLiked ? 'fa-solid' : 'fa-regular' ?> fa-heart"></i>
                                            </button>
                                        </td>
                                        <td>
                                            <div class="star-rating-widget js-star-rating" data-track-id="<?= (int) $t['id'] ?>" data-current-rating="<?= $ratingVal ?>" title="Valorar de 1 a 5 estrellas">
                                                <?php for ($s = 1; $s <= 5; $s++): $isStarred = ($s <= $ratingVal); ?>
                                                    <button type="button" class="star-btn js-rate-star <?= $isStarred ? 'is-starred' : '' ?>" data-rating="<?= $s ?>" aria-label="<?= $s ?> estrellas">
                                                        <i class="<?= $isStarred ? 'fa-solid' : 'fa-regular' ?> fa-star"></i>
                                                    </button>
                                                <?php endfor; ?>
                                            </div>
                                        </td>
                                        <td>
                                            <button type="button" class="icon-btn icon-btn-sm js-playflow-add-track" data-track-id="<?= (int) $t['id'] ?>" title="Añadir a Playflow">
                                                <i class="fa-solid fa-tower-broadcast"></i>
                                            </button>
                                        </td>
                                        <td class="mono muted"><?= $this->e($t['duration_formatted'] ?? '') ?></td>
                                        <td class="col-actions">
                                            <div class="inline-controls">
                                                <button type="button" class="icon-btn icon-btn-sm js-add-to-playlist" data-track-id="<?= (int) $t['id'] ?>" title="Añadir a lista personalizada">
                                                    <i class="fa-solid fa-folder-plus"></i>
                                                </button>
                                                <button type="button" class="icon-btn icon-btn-sm btn-danger-ghost js-current-queue-remove" data-queue-index="<?= $i ?>" title="Quitar de la cola">
                                                    <i class="fa-solid fa-xmark"></i>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
