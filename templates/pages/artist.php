<?php
/**
 * Ficha de artista (`/artistas/{id}`) con filtrado interactivo multi-álbum sobre la lista de canciones.
 * Variables: $artist (\App\Models\Artist), $albums (list<\App\Models\Album>), $tracks (list<\App\Models\Track>).
 */
$coverUrl = !empty($coversRestricted) ? '' : $artist->imageUrl();
$isArtistFlacRestricted = !empty($flacRestricted) && !empty($artist->isOnlyFlac);
$isPlRestricted = !empty($playlistsRestricted);
?>
<div class="page" id="artist-detail-page" data-artist-id="<?= (int) $artist->id ?>">
    <div class="media-hero card">
        <div class="media-hero-cover is-round">
            <?php if ($coverUrl !== ''): ?>
                <img src="<?= $this->e($coverUrl) ?>" alt="<?= $this->e($artist->name) ?>">
            <?php else: ?>
                <div class="media-card-placeholder">
                    <span><?= $this->e($artist->initials()) ?></span>
                </div>
            <?php endif; ?>
        </div>
        <div class="media-hero-body">
            <span class="badge">ARTISTA</span>
            <h1><?= $this->e($artist->name) ?></h1>
            <p class="media-hero-sub">
                <?= (int) $artist->albumCount ?> <?= $artist->albumCount === 1 ? 'álbum' : 'álbumes' ?> ·
                <?= (int) $artist->trackCount ?> <?= $artist->trackCount === 1 ? 'pista' : 'pistas' ?>
                <?php if ($artist->country !== null): ?> · <?= $this->e($artist->country) ?><?php endif; ?>
            </p>
            <div class="hero-actions">
                <button type="button" class="btn btn-sm js-play-artist <?= $isArtistFlacRestricted ? 'is-disabled' : '' ?>"
                        data-artist-id="<?= (int) $artist->id ?>"
                        <?= $isArtistFlacRestricted ? 'disabled title="El artista solo contiene archivos FLAC (restringido para tu sesión)" aria-disabled="true"' : '' ?>>
                    <i class="fa-solid fa-play" aria-hidden="true"></i>
                    <span>Reproducir artista</span>
                </button>
                <button type="button" class="btn btn-ghost btn-sm js-play-next-artist"
                        data-artist-id="<?= (int) $artist->id ?>"
                        <?= $isPlRestricted ? 'disabled aria-disabled="true"' : '' ?>>
                    <i class="fa-solid fa-forward-step" aria-hidden="true"></i>
                    <span>A continuación</span>
                </button>
                <button type="button" class="btn btn-ghost btn-sm js-enqueue-artist"
                        data-artist-id="<?= (int) $artist->id ?>"
                        <?= $isPlRestricted ? 'disabled aria-disabled="true"' : '' ?>>
                    <i class="fa-solid fa-plus" aria-hidden="true"></i>
                    <span>Añadir a la cola</span>
                </button>
            </div>
        </div>
    </div>

    <?php if (empty($albums) && empty($tracks)): ?>
        <section class="card card-muted empty-state">
            <i class="fa-solid fa-microphone-lines empty-icon" aria-hidden="true"></i>
            <h2>No hay álbumes ni canciones disponibles para este artista</h2>
            <p class="muted">Este artista no tiene pistas activas actualmente en la biblioteca musical o sus archivos han sido retirados.</p>
        </section>
    <?php endif; ?>

    <?php if (!empty($albums)): ?>
        <section class="lib-block">
            <div class="lib-block-head">
                <div class="lib-block-title-row">
                    <h2>Discografía (<?= count($albums) ?>)</h2>
                    <button type="button" class="btn btn-ghost btn-sm" id="artist-clear-album-filter" hidden>
                        <i class="fa-solid fa-filter-circle-xmark" aria-hidden="true"></i>
                        <span>Ver todos (<?= count($tracks) ?> pistas)</span>
                    </button>
                </div>
                <span class="muted">Haz clic en uno o varios álbumes para filtrar sus canciones abajo</span>
            </div>
            <div class="media-grid" id="artist-albums-grid">
                <?php foreach ($albums as $album): ?>
                    <?= $this->partial('components/album-card', ['album' => $album, 'artistFilterMode' => true]) ?>
                <?php endforeach; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if (!empty($tracks)): ?>
        <section class="card" id="artist-tracks-section">
            <div class="card-head">
                <div>
                    <h2 id="artist-tracks-heading">Canciones de <?= $this->e($artist->name) ?></h2>
                    <small class="muted" id="artist-tracks-filter-status">Mostrando todas las <?= count($tracks) ?> pistas del artista</small>
                </div>
                <div class="hero-actions">
                    <button type="button" class="btn btn-sm js-play-visible-tracks" data-container="#artist-tracks-tbody">
                        <i class="fa-solid fa-play" aria-hidden="true"></i>
                        <span>Reproducir lista filtrada</span>
                    </button>
                    <a href="/canciones?artist_id=<?= (int) $artist->id ?>" class="btn btn-ghost btn-sm">
                        Abrir en tabla técnica (Cog)
                    </a>
                </div>
            </div>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th class="is-sortable col-track-num" data-sort-type="num"># <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                            <th class="col-play-actions">Acciones</th>
                            <?php if ($enableFavorites ?? true): ?>
                                <th class="is-sortable" data-sort-type="fav">Fav <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                            <?php endif; ?>
                            <th class="is-sortable" data-sort-type="text">Título <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                            <th class="is-sortable" data-sort-type="text">Álbum <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                            <?php if ($enableRatings ?? true): ?>
                                <th class="is-sortable" data-sort-type="rating">Valoración <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                            <?php endif; ?>
                            <th class="is-sortable" data-sort-type="num">Año <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                            <th class="is-sortable" data-sort-type="text">Señal <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                            <th class="is-sortable" data-sort-type="time">Duración <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                            <th>Info</th>
                        </tr>
                    </thead>
                    <tbody id="artist-tracks-tbody">
                        <?php foreach ($tracks as $track):
                            $isLiked = !empty($likedMap[$track->id]);
                            $userRating = (int) ($userRatingsMap[$track->id] ?? 0);
                        ?>
                            <tr class="selectable-item js-artist-track-row"
                                data-track-id="<?= (int) $track->id ?>"
                                data-album-id="<?= (int) ($track->albumId ?? 0) ?>">
                                <td class="col-track-num mono muted"><span class="queue-num-val"><?= $track->trackNumber !== null ? (int) $track->trackNumber : '—' ?></span></td>
                                <td class="col-play-actions">
                                    <div class="row-play-group">
                                        <button type="button" class="icon-btn icon-btn-sm js-play-track"
                                                data-track-id="<?= (int) $track->id ?>"
                                                title="Reproducir ahora" aria-label="Reproducir <?= $this->e($track->title) ?>">
                                            <i class="fa-solid fa-play" aria-hidden="true"></i>
                                        </button>
                                        <button type="button" class="icon-btn icon-btn-sm js-play-next-track"
                                                data-track-id="<?= (int) $track->id ?>"
                                                title="Reproducir a continuación" aria-label="Reproducir a continuación">
                                            <i class="fa-solid fa-forward-step" aria-hidden="true"></i>
                                        </button>
                                        <button type="button" class="icon-btn icon-btn-sm js-enqueue-track"
                                                data-track-id="<?= (int) $track->id ?>"
                                                title="Añadir a la cola" aria-label="Añadir a la cola">
                                            <i class="fa-solid fa-plus" aria-hidden="true"></i>
                                        </button>
                                        <button type="button" class="icon-btn icon-btn-sm js-add-to-playlist"
                                                data-track-id="<?= (int) $track->id ?>"
                                                title="Añadir a lista" aria-label="Añadir a lista">
                                            <i class="fa-solid fa-folder-plus" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                </td>
                                <?php if ($enableFavorites ?? true): ?>
                                    <td>
                                        <button type="button" class="icon-btn js-toggle-like <?= $isLiked ? 'is-liked' : '' ?>"
                                                data-track-id="<?= (int) $track->id ?>"
                                                title="<?= $isLiked ? 'Quitar de favoritos' : 'Añadir a favoritos' ?>"
                                                aria-label="Favorito">
                                            <i class="<?= $isLiked ? 'fa-solid' : 'fa-regular' ?> fa-heart" aria-hidden="true"></i>
                                        </button>
                                    </td>
                                <?php endif; ?>
                                <td><strong><?= $this->e($track->title) ?></strong></td>
                                <td>
                                    <?php if ($track->albumId !== null): ?>
                                        <a href="/albumes/<?= (int) $track->albumId ?>"><?= $this->e($track->albumTitle) ?></a>
                                    <?php else: ?>
                                        <?= $this->e($track->albumTitle) ?>
                                    <?php endif; ?>
                                </td>
                                <?php if ($enableRatings ?? true): ?>
                                    <td>
                                        <div class="star-rating-widget js-star-rating" data-track-id="<?= (int) $track->id ?>" data-current-rating="<?= $userRating ?>" title="Valorar de 1 a 5 estrellas">
                                            <?php for ($s = 1; $s <= 5; $s++): ?>
                                                <button type="button" class="star-btn js-rate-star <?= $s <= $userRating ? 'is-starred' : '' ?>" data-rating="<?= $s ?>" aria-label="<?= $s ?> estrellas">
                                                    <i class="<?= $s <= $userRating ? 'fa-solid' : 'fa-regular' ?> fa-star" aria-hidden="true"></i>
                                                </button>
                                            <?php endfor; ?>
                                        </div>
                                    </td>
                                <?php endif; ?>
                                <td class="mono"><?= $track->year !== null ? (int) $track->year : '—' ?></td>
                                <td>
                                    <span class="badge <?= $track->isLossless ? 'badge-ok' : '' ?>">
                                        <?= $this->e($track->technicalBadge()) ?>
                                    </span>
                                </td>
                                <td class="mono"><?= $this->e($track->formattedDuration()) ?></td>
                                <td>
                                    <button type="button" class="icon-btn js-track-info"
                                            data-track-id="<?= (int) $track->id ?>"
                                            aria-label="Metadatos técnicos de <?= $this->e($track->title) ?>">
                                        <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>
        <?= $this->partial('components/track-info-modal') ?>
    <?php endif; ?>
</div>
