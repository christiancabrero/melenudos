<?php
/**
 * Ficha de álbum (`/albumes/{id}`).
 * Variables: $album (\App\Models\Album), $tracks (list<\App\Models\Track>), $discs (array<int,list<\App\Models\Track>>).
 */
use App\Helpers\FormatHelper;
$coverUrl = !empty($coversRestricted) ? '' : $album->coverUrl();
?>
<div class="page">
    <div class="media-hero card">
        <div class="media-hero-cover">
            <?php if ($coverUrl !== ''): ?>
                <img src="<?= $this->e($coverUrl) ?>" alt="Portada de <?= $this->e($album->title) ?>">
            <?php else: ?>
                <div class="media-card-placeholder">
                    <i class="fa-solid fa-record-vinyl" aria-hidden="true"></i>
                </div>
            <?php endif; ?>
        </div>
        <div class="media-hero-body">
            <span class="badge">ÁLBUM</span>
            <h1><?= $this->e($album->title) ?></h1>
            <p class="media-hero-sub">
                <?php if ($album->artistId !== null): ?>
                    <a href="/artistas/<?= (int) $album->artistId ?>"><strong><?= $this->e($album->artistName) ?></strong></a>
                <?php else: ?>
                    <strong><?= $this->e($album->artistName) ?></strong>
                <?php endif; ?>
                <?php if ($album->year !== null): ?> · <?= (int) $album->year ?><?php endif; ?>
                <?php if ($album->country !== null): ?> · <?= $this->e($album->country) ?><?php endif; ?>
                · <?= (int) $album->trackCount ?> pistas
                · <?= $this->e(FormatHelper::humanDuration($album->totalDuration)) ?>
            </p>
            <div class="hero-actions">
                <button type="button" class="btn btn-sm js-play-album" data-album-id="<?= (int) $album->id ?>">
                    <i class="fa-solid fa-play" aria-hidden="true"></i>
                    <span>Reproducir álbum</span>
                </button>
                <button type="button" class="btn btn-ghost btn-sm js-play-next-album" data-album-id="<?= (int) $album->id ?>">
                    <i class="fa-solid fa-forward-step" aria-hidden="true"></i>
                    <span>A continuación</span>
                </button>
                <button type="button" class="btn btn-ghost btn-sm js-enqueue-album" data-album-id="<?= (int) $album->id ?>">
                    <i class="fa-solid fa-plus" aria-hidden="true"></i>
                    <span>Añadir a la cola</span>
                </button>
            </div>
        </div>
    </div>

    <?php if (empty($tracks) || empty($discs)): ?>
        <section class="card card-muted empty-state">
            <i class="fa-solid fa-record-vinyl empty-icon" aria-hidden="true"></i>
            <h2>No hay canciones disponibles en este álbum</h2>
            <p class="muted">Este álbum no tiene pistas disponibles actualmente en la biblioteca musical o sus archivos han sido retirados.</p>
        </section>
    <?php else: ?>
        <?php foreach ($discs as $discNumber => $discTracks): ?>
        <section class="card">
            <?php if (count($discs) > 1): ?>
                <div class="card-head">
                    <h2>Disco <?= (int) $discNumber ?></h2>
                </div>
            <?php endif; ?>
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
                            <th class="is-sortable" data-sort-type="text">Artista <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                            <?php if ($enableRatings ?? true): ?>
                                <th class="is-sortable" data-sort-type="rating">Valoración <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                            <?php endif; ?>
                            <th class="is-sortable" data-sort-type="text">Señal / Codec <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                            <th class="is-sortable" data-sort-type="time">Duración <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                            <th>Info</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($discTracks as $track):
                            $isLiked = !empty($likedMap[$track->id]);
                            $userRating = (int) ($userRatingsMap[$track->id] ?? 0);
                        ?>
                            <tr class="selectable-item" data-track-id="<?= (int) $track->id ?>">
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
                                <td class="muted"><?= $this->e($track->artistName) ?></td>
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
    <?php endforeach; ?>
    <?php endif; ?>
</div>

<?= $this->partial('components/track-info-modal') ?>
