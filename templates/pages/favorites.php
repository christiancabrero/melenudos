<?php
/**
 * Favoritos, valoraciones y canciones más populares (`/favoritos`).
 * Variables: $tracks (list<\App\Models\Track>), $topRated (list<\App\Models\Track>),
 * $mostPlayed (list<\App\Models\Track>), $viewMode (string), $visibleColumns (list<string>),
 * $currentUser (?\App\Models\User), $likedMap (array<int,bool>),
 * $userRatingsMap (array<int,int>), $csrf (Csrf), $enableFavorites (bool),
 * $enableRatings (bool), $coversRestricted (bool).
 */
use App\Helpers\FormatHelper;

$likes = $likedMap ?? [];
$ratings = $userRatingsMap ?? [];
$showFav = $enableFavorites ?? true;
$showRate = $enableRatings ?? true;
$totalDuration = array_sum(array_map(static fn ($t) => (float) $t->duration, $tracks));
?>
<div class="page favorites-page">
    <header class="page-header">
        <div class="page-header-split">
            <div>
                <h1>Canciones favoritas y valoraciones</h1>
                <p class="lead">Tus canciones marcadas con corazón, los temas mejor valorados y las pistas más escuchadas del servidor.</p>
            </div>
            <?php if ($tracks !== []): ?>
                <div class="header-action-btns">
                    <button type="button" class="btn btn-sm js-play-favorites">
                        <i class="fa-solid fa-play" aria-hidden="true"></i>
                        <span>Reproducir favoritas</span>
                    </button>
                    <button type="button" class="btn btn-ghost btn-sm js-enqueue-favorites">
                        <i class="fa-solid fa-plus" aria-hidden="true"></i>
                        <span>Añadir a la cola</span>
                    </button>
                </div>
            <?php endif; ?>
        </div>
    </header>

    <!-- Conmutador de vista y conteo -->
    <div class="card tech-toolbar">
        <div class="tech-toolbar-top">
            <span class="mono muted">
                <strong><?= count($tracks) ?></strong> canciones favoritas
                <?php if ($totalDuration > 0): ?>
                    · <?= $this->e(FormatHelper::humanDuration($totalDuration)) ?>
                <?php endif; ?>
            </span>
            <div class="view-switch-group">
                <a href="/favoritos?view=visual"
                   class="btn btn-sm <?= $viewMode === 'visual' ? 'btn-active' : 'btn-ghost' ?>"
                   title="Vista visual con portadas y tarjetas">
                    <i class="fa-solid fa-table-cells-large" aria-hidden="true"></i>
                    <span>Visual</span>
                </a>
                <a href="/favoritos?view=technical"
                   class="btn btn-sm <?= $viewMode === 'technical' ? 'btn-active' : 'btn-ghost' ?>"
                   title="Vista técnica de favoritas (tabla estilo Cog)">
                    <i class="fa-solid fa-table-list" aria-hidden="true"></i>
                    <span>Técnica</span>
                </a>
            </div>
        </div>
    </div>

    <!-- Pistas favoritas del usuario -->
    <section class="card" id="favorites-main-section">
        <div class="card-head">
            <h2><i class="fa-solid fa-heart accent-text" aria-hidden="true"></i> Mis canciones favoritas (<?= count($tracks) ?>)</h2>
        </div>

        <?php if ($tracks === []): ?>
            <div class="empty-state empty-state-compact">
                <i class="fa-regular fa-heart empty-icon" aria-hidden="true"></i>
                <h3>Aún no has marcado canciones como favoritas</h3>
                <p class="muted">Haz clic en el icono del corazón en cualquier canción, disco o desde la barra inferior del reproductor.</p>
            </div>
        <?php elseif ($viewMode === 'visual'): ?>
            <!-- Vista visual: cuadrícula con portadas de álbum/canción -->
            <div class="media-grid">
                <?php foreach ($tracks as $t):
                    $isLiked = !empty($likes[$t->id]);
                    $userRating = (int) ($ratings[$t->id] ?? 0);
                    $coverUrl = !empty($coversRestricted) ? '' : $t->coverUrl();
                ?>
                    <article class="media-card album-card selectable-item" data-track-id="<?= (int) $t->id ?>" tabindex="0">
                        <div class="media-card-cover">
                            <a href="/canciones?q=<?= rawurlencode($t->title) ?>" class="media-card-cover-link">
                                <?php if ($coverUrl !== ''): ?>
                                    <img src="<?= $this->e($coverUrl) ?>" alt="Portada de <?= $this->e($t->title) ?>" loading="lazy">
                                <?php else: ?>
                                    <span class="media-card-placeholder" aria-hidden="true">
                                        <i class="fa-solid fa-compact-disc"></i>
                                    </span>
                                <?php endif; ?>
                            </a>

                            <div class="card-hover-actions">
                                <div class="card-actions-top">
                                    <button type="button" class="card-mini-btn js-play-next-track"
                                            data-track-id="<?= (int) $t->id ?>"
                                            title="Reproducir a continuación" aria-label="Reproducir a continuación">
                                        <i class="fa-solid fa-forward-step" aria-hidden="true"></i>
                                    </button>
                                    <button type="button" class="card-mini-btn js-enqueue-track"
                                            data-track-id="<?= (int) $t->id ?>"
                                            title="Añadir a la cola" aria-label="Añadir a la cola">
                                        <i class="fa-solid fa-plus" aria-hidden="true"></i>
                                    </button>
                                    <button type="button" class="card-mini-btn js-add-to-playlist"
                                            data-track-id="<?= (int) $t->id ?>"
                                            title="Añadir a lista de reproducción" aria-label="Añadir a lista">
                                        <i class="fa-solid fa-folder-plus" aria-hidden="true"></i>
                                    </button>
                                    <?php if ($showFav): ?>
                                        <button type="button" class="card-mini-btn js-toggle-like <?= $isLiked ? 'is-liked' : '' ?>"
                                                data-track-id="<?= (int) $t->id ?>"
                                                title="Quitar de favoritos" aria-label="Favorito">
                                            <i class="fa-solid fa-heart" aria-hidden="true"></i>
                                        </button>
                                    <?php endif; ?>
                                </div>
                                <button type="button" class="card-play-btn card-center-play js-play-track"
                                        data-track-id="<?= (int) $t->id ?>"
                                        title="Reproducir canción" aria-label="Reproducir <?= $this->e($t->title) ?>">
                                    <i class="fa-solid fa-play" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>

                        <div class="media-card-body">
                            <div class="media-card-title" title="<?= $this->e($t->title) ?>">
                                <strong><?= $this->e($t->title) ?></strong>
                            </div>
                            <div class="media-card-sub muted">
                                <?php if ($t->artistId !== null): ?>
                                    <a href="/artistas/<?= (int) $t->artistId ?>"><?= $this->e($t->artistName) ?></a>
                                <?php else: ?>
                                    <span><?= $this->e($t->artistName) ?></span>
                                <?php endif; ?>
                                <?php if ($t->albumTitle): ?>
                                    <span>· <?= $this->e($t->albumTitle) ?></span>
                                <?php endif; ?>
                            </div>
                            <?php if ($showRate): ?>
                                <div class="star-rating-widget js-star-rating" data-track-id="<?= (int) $t->id ?>" data-current-rating="<?= $userRating ?>" title="Valorar de 1 a 5 estrellas">
                                    <?php for ($s = 1; $s <= 5; $s++): ?>
                                        <button type="button" class="star-btn js-rate-star <?= $s <= $userRating ? 'is-starred' : '' ?>" data-rating="<?= $s ?>" aria-label="<?= $s ?> estrellas">
                                            <i class="<?= $s <= $userRating ? 'fa-solid' : 'fa-regular' ?> fa-star" aria-hidden="true"></i>
                                        </button>
                                    <?php endfor; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <!-- Vista técnica: tabla de datos -->
            <div class="table-wrap">
                <table class="data-table" id="favorites-track-table">
                    <thead>
                        <tr>
                            <th class="is-sortable col-track-num" data-sort-type="num"># <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                            <th class="col-play-actions">Acciones</th>
                            <?php if ($showFav): ?>
                                <th class="is-sortable" data-sort-type="fav">Fav <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                            <?php endif; ?>
                            <th class="is-sortable" data-sort-type="text">Título <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                            <th class="is-sortable" data-sort-type="text">Artista <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                            <th class="is-sortable" data-sort-type="text">Álbum <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                            <?php if ($showRate): ?>
                                <th class="is-sortable" data-sort-type="rating">Tu valoración <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                            <?php endif; ?>
                            <th class="is-sortable" data-sort-type="text">Señal / Codec <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                            <th class="is-sortable" data-sort-type="time">Duración <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                            <th>Info</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tracks as $idx => $t):
                            $isLiked = !empty($likes[$t->id]);
                            $userRating = (int) ($ratings[$t->id] ?? 0);
                        ?>
                            <tr class="selectable-item" data-track-id="<?= (int) $t->id ?>" tabindex="0">
                                <td class="col-track-num mono muted"><span class="queue-num-val"><?= $idx + 1 ?></span></td>
                                <td class="col-play-actions">
                                    <div class="row-play-group">
                                        <button type="button" class="icon-btn icon-btn-sm js-play-track" data-track-id="<?= (int) $t->id ?>" title="Reproducir ahora">
                                            <i class="fa-solid fa-play" aria-hidden="true"></i>
                                        </button>
                                        <button type="button" class="icon-btn icon-btn-sm js-play-next-track" data-track-id="<?= (int) $t->id ?>" title="Reproducir a continuación">
                                            <i class="fa-solid fa-forward-step" aria-hidden="true"></i>
                                        </button>
                                        <button type="button" class="icon-btn icon-btn-sm js-enqueue-track" data-track-id="<?= (int) $t->id ?>" title="Añadir a la cola">
                                            <i class="fa-solid fa-plus" aria-hidden="true"></i>
                                        </button>
                                        <button type="button" class="icon-btn icon-btn-sm js-add-to-playlist" data-track-id="<?= (int) $t->id ?>" title="Añadir a una lista">
                                            <i class="fa-solid fa-folder-plus" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                </td>
                                <?php if ($showFav): ?>
                                    <td>
                                        <button type="button" class="icon-btn js-toggle-like <?= $isLiked ? 'is-liked' : '' ?>"
                                                data-track-id="<?= (int) $t->id ?>"
                                                title="<?= $isLiked ? 'Quitar de favoritos' : 'Añadir a favoritos' ?>"
                                                aria-label="Favorito">
                                            <i class="<?= $isLiked ? 'fa-solid' : 'fa-regular' ?> fa-heart" aria-hidden="true"></i>
                                        </button>
                                    </td>
                                <?php endif; ?>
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
                                <?php if ($showRate): ?>
                                    <td>
                                        <div class="star-rating-widget js-star-rating" data-track-id="<?= (int) $t->id ?>" data-current-rating="<?= $userRating ?>" title="Valorar de 1 a 5 estrellas">
                                            <?php for ($s = 1; $s <= 5; $s++): ?>
                                                <button type="button" class="star-btn js-rate-star <?= $s <= $userRating ? 'is-starred' : '' ?>" data-rating="<?= $s ?>" aria-label="<?= $s ?> estrellas">
                                                    <i class="<?= $s <= $userRating ? 'fa-solid' : 'fa-regular' ?> fa-star" aria-hidden="true"></i>
                                                </button>
                                            <?php endfor; ?>
                                        </div>
                                    </td>
                                <?php endif; ?>
                                <td>
                                    <span class="badge badge-sm"><?= $this->e($t->technicalBadge()) ?></span>
                                </td>
                                <td class="mono"><?= $this->e($t->formattedDuration()) ?></td>
                                <td>
                                    <button type="button" class="icon-btn js-track-info" data-track-id="<?= (int) $t->id ?>" title="Ficha técnica de la pista">
                                        <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
                                    </button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <!-- Bloques destacados: Más escuchadas y Mejor valoradas con enlaces clicables al artista -->
    <div class="grid-2">
        <section class="card">
            <div class="card-head">
                <h2><i class="fa-solid fa-fire accent-text" aria-hidden="true"></i> Más escuchadas</h2>
            </div>
            <?php if ($mostPlayed === []): ?>
                <p class="muted field-hint">Aún no hay reproducciones registradas.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th class="col-play-actions">Play</th>
                                <th>Título</th>
                                <th>Artista</th>
                                <th class="mono">Reprod.</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($mostPlayed as $t): ?>
                                <tr class="selectable-item" data-track-id="<?= (int) $t->id ?>">
                                    <td class="col-play-actions">
                                        <button type="button" class="icon-btn icon-btn-sm js-play-track" data-track-id="<?= (int) $t->id ?>" title="Reproducir">
                                            <i class="fa-solid fa-play" aria-hidden="true"></i>
                                        </button>
                                    </td>
                                    <td><strong><?= $this->e($t->title) ?></strong></td>
                                    <td>
                                        <?php if ($t->artistId !== null): ?>
                                            <a href="/artistas/<?= (int) $t->artistId ?>"><?= $this->e($t->artistName) ?></a>
                                        <?php else: ?>
                                            <span class="muted"><?= $this->e($t->artistName) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="mono muted"><?= (int) $t->playCount ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>

        <section class="card">
            <div class="card-head">
                <h2><i class="fa-solid fa-star accent-text" aria-hidden="true"></i> Mejor valoradas</h2>
            </div>
            <?php if ($topRated === []): ?>
                <p class="muted field-hint">Aún no hay canciones valoradas.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th class="col-play-actions">Play</th>
                                <th>Título</th>
                                <th>Artista</th>
                                <th>Media</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($topRated as $t): ?>
                                <tr class="selectable-item" data-track-id="<?= (int) $t->id ?>">
                                    <td class="col-play-actions">
                                        <button type="button" class="icon-btn icon-btn-sm js-play-track" data-track-id="<?= (int) $t->id ?>" title="Reproducir">
                                            <i class="fa-solid fa-play" aria-hidden="true"></i>
                                        </button>
                                    </td>
                                    <td><strong><?= $this->e($t->title) ?></strong></td>
                                    <td>
                                        <?php if ($t->artistId !== null): ?>
                                            <a href="/artistas/<?= (int) $t->artistId ?>"><?= $this->e($t->artistName) ?></a>
                                        <?php else: ?>
                                            <span class="muted"><?= $this->e($t->artistName) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="badge badge-sm badge-ok">
                                            <i class="fa-solid fa-star" aria-hidden="true"></i> <?= number_format($t->avgRating, 1) ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>
</div>
