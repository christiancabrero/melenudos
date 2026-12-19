<?php
/**
 * Listas de reproducción (`/listas`).
 * Variables: $myPlaylists (list<\App\Models\Playlist>), $publicPlaylists (list<\App\Models\Playlist>),
 * $isRestricted (bool), $currentUser (?\App\Models\User), $csrf (Csrf),
 * $enableFavorites (bool), $enableRatings (bool), $coversRestricted (bool).
 */
use App\Helpers\FormatHelper;

$csrfToken = $csrf->token();
?>
<div class="page playlists-page">
    <header class="page-header">
        <div class="page-header-split">
            <div>
                <h1>Listas de reproducción</h1>
                <p class="lead">Crea selecciones musicales personalizadas, guarda tu cola de escucha actual y comparte tus listas públicas.</p>
            </div>
            <?php if ($currentUser !== null && empty($playlistsRestricted)): ?>
                <div>
                    <button type="button" class="btn btn-sm js-open-create-playlist">
                        <i class="fa-solid fa-plus" aria-hidden="true"></i>
                        <span>Nueva lista</span>
                    </button>
                </div>
            <?php endif; ?>
        </div>
    </header>

    <!-- Cola de reproducción actual activa con opción para guardarla como lista -->
    <section class="card collapsable-section is-collapsed" id="current-queue-save-section" data-section-id="playlists_current_queue" data-default-collapsed="true">
        <div class="card-head">
            <div class="card-head-split">
                <div>
                    <h2><i class="fa-solid fa-list-ol accent-text" aria-hidden="true"></i> Cola de reproducción en curso</h2>
                    <p class="muted" id="playlists-queue-subtitle">Pistas que están sonando o esperando en tu reproductor.</p>
                </div>
                <div class="header-action-btns">
                    <form id="save-current-queue-form" class="inline-controls save-current-queue-form">
                        <input type="text" id="save-queue-name" placeholder="Nombre para guardar la cola…" maxlength="140" required class="input-sm">
                        <button type="submit" class="btn btn-sm" id="save-queue-submit-btn">
                            <i class="fa-solid fa-floppy-disk" aria-hidden="true"></i>
                            <span>Guardar cola como lista</span>
                        </button>
                    </form>
                    <button type="button" class="btn btn-ghost btn-sm js-toggle-section-visibility"
                            data-section-id="playlists_current_queue"
                            aria-expanded="false"
                            title="Mostrar u ocultar cola de reproducción">
                        <i class="fa-solid fa-eye" aria-hidden="true"></i>
                        <span class="toggle-text">Mostrar</span>
                    </button>
                </div>
            </div>
        </div>

        <div class="section-collapsible-content">
            <div id="playlists-current-queue-content" class="js-full-queue-container">
                <!-- Rellenado dinámicamente desde el reproductor con sus pistas y botón favorito -->
                <p class="muted field-hint">La cola de reproducción está vacía. Añade canciones, álbumes o listas para reproducir.</p>
            </div>
        </div>
    </section>

    <?php if ($currentUser !== null): ?>
        <section class="card">
            <div class="card-head">
                <h2>Mis listas de reproducción (<?= count($myPlaylists) ?>)</h2>
            </div>

            <?php if ($myPlaylists === []): ?>
                <div class="empty-state empty-state-compact">
                    <i class="fa-solid fa-list-check empty-icon" aria-hidden="true"></i>
                    <h3>Aún no has creado ninguna lista</h3>
                    <p class="muted">Crea una lista vacía o añade canciones desde cualquier álbum, artista o la cola actual.</p>
                    <button type="button" class="btn btn-sm js-open-create-playlist">
                        <i class="fa-solid fa-plus" aria-hidden="true"></i>
                        <span>Crear mi primera lista</span>
                    </button>
                </div>
            <?php else: ?>
                <div class="media-grid">
                    <?php foreach ($myPlaylists as $p):
                        $coverUrl = !empty($coversRestricted) ? '' : $p->coverUrl();
                    ?>
                        <article class="media-card album-card playlist-card selectable-item" data-playlist-id="<?= (int) $p->id ?>" data-track-count="<?= (int) $p->trackCount ?>">
                            <div class="media-card-cover">
                                <a href="/listas/<?= (int) $p->id ?>" class="media-card-cover-link">
                                    <?php if ($coverUrl !== ''): ?>
                                        <img src="<?= $this->e($coverUrl) ?>" alt="Portada de <?= $this->e($p->name) ?>" loading="lazy">
                                    <?php else: ?>
                                        <span class="media-card-placeholder" aria-hidden="true">
                                            <i class="fa-solid fa-compact-disc"></i>
                                        </span>
                                    <?php endif; ?>
                                </a>

                                <div class="card-hover-actions">
                                    <div class="card-actions-top">
                                        <button type="button" class="card-mini-btn js-play-next-playlist"
                                                data-playlist-id="<?= (int) $p->id ?>"
                                                title="Reproducir a continuación" aria-label="Reproducir a continuación">
                                            <i class="fa-solid fa-forward-step" aria-hidden="true"></i>
                                        </button>
                                        <button type="button" class="card-mini-btn js-enqueue-playlist"
                                                data-playlist-id="<?= (int) $p->id ?>"
                                                title="Añadir lista a la cola" aria-label="Añadir lista a la cola">
                                            <i class="fa-solid fa-plus" aria-hidden="true"></i>
                                        </button>
                                        <button type="button" class="card-mini-btn js-playflow-playlist"
                                                data-playlist-id="<?= (int) $p->id ?>"
                                                title="Transmitir lista en Playflow" aria-label="Transmitir en Playflow">
                                            <i class="fa-solid fa-tower-broadcast" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                    <button type="button" class="card-play-btn card-center-play js-play-playlist"
                                            data-playlist-id="<?= (int) $p->id ?>"
                                            title="Reproducir lista" aria-label="Reproducir <?= $this->e($p->name) ?>">
                                        <i class="fa-solid fa-play" aria-hidden="true"></i>
                                    </button>
                                </div>
                            </div>

                            <div class="media-card-body">
                                <a href="/listas/<?= (int) $p->id ?>" class="media-card-title" title="<?= $this->e($p->name) ?>">
                                    <?= $this->e($p->name) ?>
                                </a>
                                <div class="media-card-sub">
                                    <span><?= (int) $p->trackCount ?> <?= $p->trackCount === 1 ? 'pista' : 'pistas' ?></span>
                                    <?php if ($p->totalDuration > 0): ?>
                                        · <span><?= $this->e($p->formattedTotalDuration()) ?></span>
                                    <?php endif; ?>
                                    <?php if ($p->isPublic): ?>
                                        <span class="badge badge-sm badge-ok">Pública</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>

    <section class="card">
        <div class="card-head">
            <h2>Listas públicas de la comunidad (<?= count($publicPlaylists) ?>)</h2>
        </div>

        <?php if ($publicPlaylists === []): ?>
            <p class="muted field-hint">No hay listas públicas disponibles en este momento.</p>
        <?php else: ?>
            <div class="media-grid">
                <?php foreach ($publicPlaylists as $p):
                    $coverUrl = !empty($coversRestricted) ? '' : $p->coverUrl();
                ?>
                    <article class="media-card album-card playlist-card selectable-item" data-playlist-id="<?= (int) $p->id ?>" data-track-count="<?= (int) $p->trackCount ?>">
                        <div class="media-card-cover">
                            <a href="/listas/<?= (int) $p->id ?>" class="media-card-cover-link">
                                <?php if ($coverUrl !== ''): ?>
                                    <img src="<?= $this->e($coverUrl) ?>" alt="Portada de <?= $this->e($p->name) ?>" loading="lazy">
                                <?php else: ?>
                                    <span class="media-card-placeholder" aria-hidden="true">
                                        <i class="fa-solid fa-compact-disc"></i>
                                    </span>
                                <?php endif; ?>
                            </a>

                            <div class="card-hover-actions">
                                <div class="card-actions-top">
                                    <button type="button" class="card-mini-btn js-play-next-playlist"
                                            data-playlist-id="<?= (int) $p->id ?>"
                                            title="Reproducir a continuación" aria-label="Reproducir a continuación">
                                        <i class="fa-solid fa-forward-step" aria-hidden="true"></i>
                                    </button>
                                    <button type="button" class="card-mini-btn js-enqueue-playlist"
                                            data-playlist-id="<?= (int) $p->id ?>"
                                            title="Añadir lista a la cola" aria-label="Añadir lista a la cola">
                                        <i class="fa-solid fa-plus" aria-hidden="true"></i>
                                    </button>
                                    <button type="button" class="card-mini-btn js-playflow-playlist"
                                            data-playlist-id="<?= (int) $p->id ?>"
                                            title="Transmitir lista en Playflow" aria-label="Transmitir en Playflow">
                                        <i class="fa-solid fa-tower-broadcast" aria-hidden="true"></i>
                                    </button>
                                </div>
                                <button type="button" class="card-play-btn card-center-play js-play-playlist"
                                        data-playlist-id="<?= (int) $p->id ?>"
                                        title="Reproducir lista" aria-label="Reproducir <?= $this->e($p->name) ?>">
                                    <i class="fa-solid fa-play" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>

                        <div class="media-card-body">
                            <a href="/listas/<?= (int) $p->id ?>" class="media-card-title" title="<?= $this->e($p->name) ?>">
                                <?= $this->e($p->name) ?>
                            </a>
                            <div class="media-card-sub">
                                <span>Por <?= $this->e($p->ownerName) ?></span>
                                · <span><?= (int) $p->trackCount ?> <?= $p->trackCount === 1 ? 'pista' : 'pistas' ?></span>
                            </div>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <!-- Modal para crear nueva lista -->
    <div class="modal-backdrop" id="create-playlist-modal" hidden>
        <div class="modal card" role="dialog" aria-modal="true" aria-labelledby="create-pl-title">
            <div class="modal-head">
                <h3 id="create-pl-title"><i class="fa-solid fa-folder-plus" aria-hidden="true"></i> Nueva lista de reproducción</h3>
                <button type="button" class="icon-btn js-close-modal" aria-label="Cerrar modal">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
            </div>
            <form method="post" action="/listas/crear" id="create-playlist-dialog-form" class="form-stack">
                <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken) ?>">

                <div class="form-field">
                    <label for="new-pl-name">Nombre de la lista</label>
                    <input type="text" id="new-pl-name" name="name" maxlength="140" required placeholder="p. ej. Rock progresivo de los 70">
                </div>

                <div class="form-field">
                    <label for="new-pl-desc">Descripción (opcional)</label>
                    <textarea id="new-pl-desc" name="description" rows="2" maxlength="500" placeholder="Añade notas o temática de la lista…"></textarea>
                </div>

                <label class="checkbox-row">
                    <input type="checkbox" name="is_public" value="1">
                    <span>Hacer pública esta lista para otros usuarios del servidor.</span>
                </label>

                <div class="form-actions">
                    <button type="button" class="btn btn-ghost js-close-modal">Cancelar</button>
                    <button type="submit" class="btn">Crear lista</button>
                </div>
            </form>
        </div>
    </div>
</div>
