<?php
/**
 * Tarjeta visual de artista.
 * Variables: $artist (App\Models\Artist).
 */
$imgUrl = !empty($coversRestricted) ? '' : $artist->imageUrl();
$isArtistFlacRestricted = !empty($flacRestricted) && !empty($artist->isOnlyFlac);
$isPlRestricted = !empty($playlistsRestricted);
$cardExtraClass = !empty($extraClass) ? (string) $extraClass : '';
$isCardHidden = !empty($hidden);
?>
<article class="media-card artist-card selectable-item <?= $this->e($cardExtraClass) ?> <?= $isArtistFlacRestricted ? 'is-format-restricted' : '' ?>"
         data-artist-id="<?= (int) $artist->id ?>"
         <?= $isArtistFlacRestricted ? 'aria-disabled="true"' : '' ?>
         <?= $isCardHidden ? 'hidden' : '' ?>>
    <div class="media-card-cover is-round">
        <a href="/artistas/<?= (int) $artist->id ?>" class="media-card-cover-link is-round">
            <?php if ($imgUrl !== ''): ?>
                <img src="<?= $this->e($imgUrl) ?>" alt="<?= $this->e($artist->name) ?>" loading="lazy">
            <?php else: ?>
                <span class="media-card-placeholder artist-initials" aria-hidden="true">
                    <?= $this->e($artist->initials()) ?>
                </span>
            <?php endif; ?>
        </a>
        <div class="card-hover-actions">
            <div class="card-actions-top">
                <button type="button" class="card-mini-btn js-play-next-artist"
                        data-artist-id="<?= (int) $artist->id ?>"
                        <?= $isPlRestricted ? 'disabled aria-disabled="true"' : '' ?>
                        title="Reproducir a continuación" aria-label="Reproducir artista a continuación">
                    <i class="fa-solid fa-forward-step" aria-hidden="true"></i>
                </button>
                <button type="button" class="card-mini-btn js-enqueue-artist"
                        data-artist-id="<?= (int) $artist->id ?>"
                        <?= $isPlRestricted ? 'disabled aria-disabled="true"' : '' ?>
                        title="Añadir artista a la cola" aria-label="Añadir artista a la cola">
                    <i class="fa-solid fa-plus" aria-hidden="true"></i>
                </button>
                <button type="button" class="card-mini-btn js-add-to-playlist"
                        data-artist-id="<?= (int) $artist->id ?>"
                        <?= $isPlRestricted ? 'disabled aria-disabled="true"' : '' ?>
                        title="Añadir canciones del artista a una lista" aria-label="Añadir artista a lista">
                    <i class="fa-solid fa-folder-plus" aria-hidden="true"></i>
                </button>
                <button type="button" class="card-mini-btn js-toggle-like-artist"
                        data-artist-id="<?= (int) $artist->id ?>"
                        title="Añadir artista a favoritos" aria-label="Añadir artista a favoritos">
                    <i class="fa-regular fa-heart" aria-hidden="true"></i>
                </button>
            </div>
            <button type="button" class="card-play-btn card-center-play js-play-artist <?= $isArtistFlacRestricted ? 'is-disabled' : '' ?>"
                    data-artist-id="<?= (int) $artist->id ?>"
                    <?= $isArtistFlacRestricted ? 'disabled aria-disabled="true" title="El artista solo contiene archivos FLAC (restringido para tu sesión)"' : 'title="Reproducir artista"' ?>
                    aria-label="Reproducir <?= $this->e($artist->name) ?>">
                <i class="fa-solid fa-play" aria-hidden="true"></i>
            </button>
        </div>
    </div>
    <div class="media-card-body">
        <a href="/artistas/<?= (int) $artist->id ?>" class="media-card-title" title="<?= $this->e($artist->name) ?>">
            <?= $this->e($artist->name) ?>
        </a>
        <div class="media-card-meta">
            <span><?= (int) $artist->albumCount ?> álbumes</span>
            <span><?= (int) $artist->trackCount ?> canciones</span>
            <?php if ($artist->country !== null): ?>
                <span><?= $this->e($artist->country) ?></span>
            <?php endif; ?>
        </div>
    </div>
</article>
