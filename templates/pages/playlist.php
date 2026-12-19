<?php
/**
 * Ficha de lista de reproducción (`/listas/{id}`).
 * Variables: $playlist (\App\Models\Playlist), $tracks (list<\App\Models\Track>),
 * $isOwner (bool), $viewMode (string), $visibleColumns (list<string>),
 * $currentUser (?\App\Models\User), $likedMap (array<int,bool>),
 * $userRatingsMap (array<int,int>), $csrf (Csrf).
 */
use App\Helpers\FormatHelper;

$csrfToken = $csrf->token();
$coverUrl = !empty($coversRestricted) ? '' : $playlist->coverUrl();
$likes = $likedMap ?? [];
$ratings = $userRatingsMap ?? [];
?>
<div class="page" data-playlist-id="<?= (int) $playlist->id ?>">
    <div class="media-hero card">
        <div class="media-hero-cover">
            <?php if ($coverUrl !== ''): ?>
                <img src="<?= $this->e($coverUrl) ?>" alt="Portada de <?= $this->e($playlist->name) ?>">
            <?php else: ?>
                <div class="media-card-placeholder media-card-placeholder-playlist">
                    <i class="fa-solid fa-list-music" aria-hidden="true"></i>
                </div>
            <?php endif; ?>
        </div>
        <div class="media-hero-body">
            <div class="hero-tag-row">
                <span class="badge">LISTA DE REPRODUCCIÓN</span>
                <?php if ($playlist->isPublic): ?>
                    <span class="badge badge-ok">Pública</span>
                <?php else: ?>
                    <span class="badge">Privada</span>
                <?php endif; ?>
            </div>
            <div class="playlist-display-box" id="playlist-display-box">
                <div class="playlist-title-row">
                    <h1 id="playlist-title-text"><?= $this->e($playlist->name) ?></h1>
                    <?php if ($isOwner): ?>
                        <button type="button" class="icon-btn js-toggle-inline-edit" title="Editar nombre y descripción directamente sobre el texto">
                            <i class="fa-solid fa-pen" aria-hidden="true"></i>
                        </button>
                    <?php endif; ?>
                </div>
                <p class="muted hero-description" id="playlist-desc-text"><?= $this->e($playlist->description ?? 'Sin descripción.') ?></p>
            </div>
            <?php if ($isOwner): ?>
                <div class="playlist-inline-editor" id="playlist-inline-editor" hidden>
                    <input type="text" id="inline-edit-name" class="inline-edit-title-input" value="<?= $this->e($playlist->name) ?>" maxlength="140" required placeholder="Nombre de la lista">
                    <textarea id="inline-edit-desc" class="inline-edit-desc-input" rows="2" maxlength="500" placeholder="Descripción de la lista..."><?= $this->e($playlist->description ?? '') ?></textarea>
                    <div class="inline-edit-actions">
                        <button type="button" class="btn btn-sm btn-primary js-save-inline-edit">
                            <i class="fa-solid fa-check"></i> Guardar
                        </button>
                        <button type="button" class="btn btn-sm btn-ghost js-cancel-inline-edit">
                            <i class="fa-solid fa-xmark"></i> Cancelar
                        </button>
                    </div>
                </div>
            <?php endif; ?>
            <p class="media-hero-sub">
                <span>Creada por <strong><?= $this->e($playlist->ownerName) ?></strong></span>
                · <span><?= (int) $playlist->trackCount ?> <?= $playlist->trackCount === 1 ? 'pista' : 'pistas' ?></span>
                · <span><?= $this->e(FormatHelper::humanDuration($playlist->totalDuration)) ?></span>
            </p>
            <div class="hero-actions">
                <button type="button" class="btn btn-sm js-play-playlist" data-playlist-id="<?= (int) $playlist->id ?>" <?= $tracks === [] ? 'disabled' : '' ?>>
                    <i class="fa-solid fa-play" aria-hidden="true"></i>
                    <span>Reproducir lista</span>
                </button>
                <button type="button" class="btn btn-ghost btn-sm js-play-next-playlist" data-playlist-id="<?= (int) $playlist->id ?>" <?= $tracks === [] ? 'disabled' : '' ?>>
                    <i class="fa-solid fa-forward-step" aria-hidden="true"></i>
                    <span>A continuación</span>
                </button>
                <button type="button" class="btn btn-ghost btn-sm js-enqueue-playlist" data-playlist-id="<?= (int) $playlist->id ?>" <?= $tracks === [] ? 'disabled' : '' ?>>
                    <i class="fa-solid fa-plus" aria-hidden="true"></i>
                    <span>Añadir a la cola</span>
                </button>
                <button type="button" class="btn btn-ghost btn-sm js-playflow-playlist" data-playlist-id="<?= (int) $playlist->id ?>" title="Transmitir lista en Playflow" <?= $tracks === [] ? 'disabled' : '' ?>>
                    <i class="fa-solid fa-tower-broadcast" aria-hidden="true"></i>
                    <span>Playflow</span>
                </button>
                <?php if ($isOwner): ?>
                    <form method="post" action="/listas/<?= (int) $playlist->id ?>/eliminar" class="inline-form"
                          data-confirm="¿Seguro que deseas eliminar esta lista de reproducción?">
                        <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken) ?>">
                        <button type="submit" class="btn btn-ghost btn-sm btn-danger-ghost">
                            <i class="fa-solid fa-trash" aria-hidden="true"></i>
                            <span>Eliminar</span>
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Barra de herramientas con conmutador de vista -->
    <div class="card tech-toolbar">
        <div class="tech-toolbar-top">
            <span class="mono muted"><?= count($tracks) ?> pistas registradas</span>
            <div class="view-switch-group">
                <a href="/listas/<?= (int) $playlist->id ?>?view=visual"
                   class="btn btn-sm <?= $viewMode === 'visual' ? 'btn-active' : 'btn-ghost' ?>"
                   title="Vista visual con portadas">
                    <i class="fa-solid fa-table-cells-large" aria-hidden="true"></i>
                    <span>Visual</span>
                </a>
                <a href="/listas/<?= (int) $playlist->id ?>?view=technical"
                   class="btn btn-sm <?= $viewMode === 'technical' ? 'btn-active' : 'btn-ghost' ?>"
                   title="Vista técnica de lista de reproducción">
                    <i class="fa-solid fa-table-list" aria-hidden="true"></i>
                    <span>Técnica</span>
                </a>
            </div>
        </div>
    </div>

    <?php if ($tracks === []): ?>
        <section class="card card-muted empty-state">
            <i class="fa-solid fa-music empty-icon" aria-hidden="true"></i>
            <h2>Esta lista no tiene canciones</h2>
            <p class="muted">Añade canciones pulsando el icono «Añadir a lista» en cualquier canción, disco o desde la cola de reproducción.</p>
        </section>
    <?php else: ?>
        <section class="card">
            <div class="table-wrap">
                <table class="data-table" id="playlist-track-table">
                    <thead>
                        <tr>
                            <th class="is-sortable col-track-num" data-sort-type="num"># <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                            <th class="col-play-actions">Acciones</th>
                            <th>Fav</th>
                            <th class="is-sortable" data-sort-type="text">Título <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                            <th class="is-sortable" data-sort-type="text">Artista <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                            <th class="is-sortable" data-sort-type="text">Álbum <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                            <th>Valoración</th>
                            <th class="is-sortable" data-sort-type="text">Señal / Codec <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                            <th class="is-sortable" data-sort-type="time">Duración <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                            <th>Info</th>
                            <?php if ($isOwner): ?>
                                <th>Quitar</th>
                            <?php endif; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tracks as $idx => $t):
                            $isLiked = !empty($likes[$t->id]);
                            $userRating = (int) ($ratings[$t->id] ?? 0);
                        ?>
                            <tr class="selectable-item js-reorderable-row" data-track-id="<?= (int) $t->id ?>" tabindex="0">
                                <td class="col-track-num mono muted <?= $isOwner ? 'js-track-drag-handle' : '' ?>" title="<?= $isOwner ? 'Arrastra para reordenar pistas' : '' ?>">
                                    <span class="queue-num-val"><?= $idx + 1 ?></span>
                                    <?php if ($isOwner): ?>
                                        <span class="queue-drag-grip"><i class="fa-solid fa-grip-vertical"></i></span>
                                    <?php endif; ?>
                                </td>
                                <td class="col-play-actions">
                                    <div class="inline-controls">
                                        <button type="button" class="icon-btn js-play-track" data-track-id="<?= (int) $t->id ?>" title="Reproducir ahora">
                                            <i class="fa-solid fa-play" aria-hidden="true"></i>
                                        </button>
                                        <button type="button" class="icon-btn js-play-next-track" data-track-id="<?= (int) $t->id ?>" title="Reproducir a continuación">
                                            <i class="fa-solid fa-forward-step" aria-hidden="true"></i>
                                        </button>
                                        <button type="button" class="icon-btn js-enqueue-track" data-track-id="<?= (int) $t->id ?>" title="Añadir a la cola">
                                            <i class="fa-solid fa-plus" aria-hidden="true"></i>
                                        </button>
                                        <button type="button" class="icon-btn js-add-to-playlist" data-track-id="<?= (int) $t->id ?>" title="Añadir a otra lista">
                                            <i class="fa-solid fa-folder-plus" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                </td>
                                <td>
                                    <button type="button" class="icon-btn js-toggle-like <?= $isLiked ? 'is-liked' : '' ?>"
                                            data-track-id="<?= (int) $t->id ?>"
                                            title="<?= $isLiked ? 'Quitar de favoritos' : 'Añadir a favoritos' ?>"
                                            aria-label="Favorito">
                                        <i class="<?= $isLiked ? 'fa-solid' : 'fa-regular' ?> fa-heart" aria-hidden="true"></i>
                                    </button>
                                </td>
                                <td>
                                    <strong><?= $this->e($t->title) ?></strong>
                                </td>
                                <td>
                                    <?php if ($t->artistId !== null): ?>
                                        <a href="/artistas/<?= (int) $t->artistId ?>"><?= $this->e($t->artistName) ?></a>
                                    <?php else: ?>
                                        <span class="muted"><?= $this->e($t->artistName) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($t->albumId !== null): ?>
                                        <a href="/albumes/<?= (int) $t->albumId ?>"><?= $this->e($t->albumTitle) ?></a>
                                    <?php else: ?>
                                        <span class="muted"><?= $this->e($t->albumTitle) ?></span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <div class="star-rating-widget js-star-rating" data-track-id="<?= (int) $t->id ?>" data-current-rating="<?= $userRating ?>" title="Valorar de 1 a 5 estrellas">
                                        <?php for ($s = 1; $s <= 5; $s++): ?>
                                            <button type="button" class="star-btn js-rate-star <?= $s <= $userRating ? 'is-starred' : '' ?>" data-rating="<?= $s ?>" aria-label="<?= $s ?> estrellas">
                                                <i class="<?= $s <= $userRating ? 'fa-solid' : 'fa-regular' ?> fa-star" aria-hidden="true"></i>
                                            </button>
                                        <?php endfor; ?>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge badge-sm"><?= $this->e($t->technicalBadge()) ?></span>
                                </td>
                                <td class="mono"><?= $this->e($t->formattedDuration()) ?></td>
                                <td>
                                    <button type="button" class="icon-btn js-track-info" data-track-id="<?= (int) $t->id ?>" title="Ficha técnica de la pista">
                                        <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
                                    </button>
                                </td>
                                <?php if ($isOwner): ?>
                                    <td>
                                        <form method="post" action="/listas/<?= (int) $playlist->id ?>/pistas/<?= (int) $t->id ?>/eliminar" class="inline-form">
                                            <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken) ?>">
                                            <button type="submit" class="icon-btn btn-danger-ghost" title="Quitar de esta lista">
                                                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                                            </button>
                                        </form>
                                    </td>
                                <?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($isOwner): ?>
        <!-- Modal para editar lista -->
        <div class="modal-backdrop" id="edit-playlist-modal" hidden>
            <div class="modal card" role="dialog" aria-modal="true" aria-labelledby="edit-pl-title">
                <div class="modal-head">
                    <h3 id="edit-pl-title"><i class="fa-solid fa-pen-to-square" aria-hidden="true"></i> Editar lista de reproducción</h3>
                    <button type="button" class="icon-btn js-close-modal" aria-label="Cerrar modal">
                        <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                    </button>
                </div>
                <form method="post" action="/listas/<?= (int) $playlist->id ?>/editar" class="form-stack">
                    <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken) ?>">

                    <div class="form-field">
                        <label for="edit-pl-name">Nombre de la lista</label>
                        <input type="text" id="edit-pl-name" name="name" maxlength="140" required value="<?= $this->e($playlist->name) ?>">
                    </div>

                    <div class="form-field">
                        <label for="edit-pl-desc">Descripción (opcional)</label>
                        <textarea id="edit-pl-desc" name="description" rows="2" maxlength="500"><?= $this->e($playlist->description ?? '') ?></textarea>
                    </div>

                    <label class="checkbox-row">
                        <input type="checkbox" name="is_public" value="1" <?= $playlist->isPublic ? 'checked' : '' ?>>
                        <span>Hacer pública esta lista para otros usuarios del servidor.</span>
                    </label>

                    <div class="form-actions">
                        <button type="button" class="btn btn-ghost js-close-modal">Cancelar</button>
                        <button type="submit" class="btn">Guardar cambios</button>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>
</div>
