<?php
/**
 * Tarjeta visual de álbum (estilo Spotify).
 * Variables: $album (App\Models\Album), $artistFilterMode (bool opcional para filtrar en /artistas/{id}).
 */
$coverUrl = !empty($coversRestricted) ? '' : $album->coverUrl();
$filterMode = !empty($artistFilterMode);
$albumHref = '/albumes/' . (int) $album->id;
$isFormatRestricted = !empty($flacRestricted) && ($album->formatBadge === 'FLAC');
$isPlRestricted = !empty($playlistsRestricted);
$cardExtraClass = !empty($extraClass) ? (string) $extraClass : '';
$isCardHidden = !empty($hidden);
?>
<article class="media-card album-card selectable-item <?= $this->e($cardExtraClass) ?> <?= $filterMode ? 'js-artist-album-filter' : '' ?> <?= $isFormatRestricted ? 'is-format-restricted' : '' ?>"
         data-album-id="<?= (int) $album->id ?>"
         data-album-title="<?= $this->e($album->title) ?>"
         <?= $isFormatRestricted ? 'aria-disabled="true"' : '' ?>
         <?= $isCardHidden ? 'hidden' : '' ?>>
    <div class="media-card-cover">
        <a href="<?= $this->e($albumHref) ?>"
           class="media-card-cover-link <?= $filterMode ? 'js-album-filter-trigger' : '' ?>"
           data-album-id="<?= (int) $album->id ?>">
            <?php if ($coverUrl !== ''): ?>
                <img src="<?= $this->e($coverUrl) ?>" alt="Portada de <?= $this->e($album->title) ?>" loading="lazy">
            <?php else: ?>
                <span class="media-card-placeholder" aria-hidden="true">
                    <i class="fa-solid fa-compact-disc"></i>
                </span>
            <?php endif; ?>
        </a>

        <?php if ($album->formatBadge !== null): ?>
            <span class="album-format-badge format-<?= $this->e(strtolower($album->formatBadge)) ?>"
                  title="Formato de audio completo: <?= $this->e($album->formatBadge) ?>">
                <?= $this->e($album->formatBadge) ?>
            </span>
        <?php endif; ?>

        <?php if (!$isFormatRestricted): ?>
            <div class="card-hover-actions">
                <div class="card-actions-top">
                    <button type="button" class="card-mini-btn js-play-next-album"
                            data-album-id="<?= (int) $album->id ?>"
                            <?= $isPlRestricted ? 'disabled aria-disabled="true"' : '' ?>
                            title="Reproducir a continuación" aria-label="Reproducir álbum a continuación">
                        <i class="fa-solid fa-forward-step" aria-hidden="true"></i>
                    </button>
                    <button type="button" class="card-mini-btn js-enqueue-album"
                            data-album-id="<?= (int) $album->id ?>"
                            <?= $isPlRestricted ? 'disabled aria-disabled="true"' : '' ?>
                            title="Añadir álbum a la cola" aria-label="Añadir álbum a la cola">
                        <i class="fa-solid fa-plus" aria-hidden="true"></i>
                    </button>
                    <button type="button" class="card-mini-btn js-add-to-playlist"
                            data-album-id="<?= (int) $album->id ?>"
                            <?= $isPlRestricted ? 'disabled aria-disabled="true"' : '' ?>
                            title="Añadir álbum a lista de reproducción" aria-label="Añadir álbum a lista">
                        <i class="fa-solid fa-folder-plus" aria-hidden="true"></i>
                    </button>
                    <button type="button" class="card-mini-btn js-toggle-like-album"
                            data-album-id="<?= (int) $album->id ?>"
                            title="Añadir álbum a favoritos" aria-label="Añadir álbum a favoritos">
                        <i class="fa-regular fa-heart" aria-hidden="true"></i>
                    </button>
                </div>
                <button type="button" class="card-play-btn card-center-play js-play-album"
                        data-album-id="<?= (int) $album->id ?>"
                        title="Reproducir álbum" aria-label="Reproducir <?= $this->e($album->title) ?>">
                    <i class="fa-solid fa-play" aria-hidden="true"></i>
                </button>
            </div>
        <?php endif; ?>
    </div>
    <div class="media-card-body">
        <a href="<?= $this->e($albumHref) ?>"
           class="media-card-title <?= $filterMode ? 'js-album-filter-trigger' : '' ?>"
           data-album-id="<?= (int) $album->id ?>"
           title="<?= $this->e($album->title) ?>">
            <?= $this->e($album->title) ?>
        </a>
        <div class="media-card-sub">
            <?php if ($album->artistId !== null && !$filterMode): ?>
                <a href="/artistas/<?= (int) $album->artistId ?>" class="muted"><?= $this->e($album->artistName) ?></a>
            <?php else: ?>
                <span class="muted"><?= $this->e($album->artistName) ?></span>
            <?php endif; ?>
        </div>
        <div class="media-card-meta">
            <?php if ($album->year !== null): ?>
                <span><?= (int) $album->year ?></span>
            <?php endif; ?>
            <?php if ($album->country !== null): ?>
                <span><?= $this->e($album->country) ?></span>
            <?php endif; ?>
            <span><?= (int) $album->trackCount ?> pistas</span>
        </div>
    </div>
</article>
