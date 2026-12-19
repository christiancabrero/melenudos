<?php
/**
 * Tabla técnica configurable (estilo Cog / Winamp) con barra de filtrado directo,
 * selector de visibilidad de 21 columnas y cabeceras ordenables ASC/DESC.
 *
 * Variables:
 * - $tracks (list<\App\Models\Track>)
 * - $totalTracks (int)
 * - $page (int), $totalPages (int), $perPage (int)
 * - $filters (array<string,mixed>)
 * - $sort (string), $dir ('asc'|'desc')
 * - $facets (array{formats:list<string>,codecs:list<string>,sample_rates:list<int>,bit_depths:list<int>,countries:list<string>,years:list<int>})
 * - $genres (list<\App\Models\Genre>)
 * - $columnDefs (array<string,array{label:string,default:bool,sortable:bool}>)
 * - $visibleColumns (array<string,bool>)
 * - $baseActionPath (string)
 */
use App\Helpers\FormatHelper;

$perPage = (int) ($perPage ?? 250);
$advancedFilterKeys = [
    'codec', 'sample_rate', 'bit_depth', 'lossless', 'country',
    'year_min', 'year_max', 'bitrate_min', 'bitrate_max',
    'duration_min', 'duration_max', 'rating_min', 'plays_min',
];
$advancedFilterCount = 0;
foreach ($advancedFilterKeys as $k) {
    if (isset($filters[$k]) && $filters[$k] !== '' && $filters[$k] !== null) {
        $advancedFilterCount++;
    }
}

$hasAnyFilter = $advancedFilterCount > 0
    || ($filters['q'] ?? '') !== ''
    || ($filters['genre'] ?? '') !== ''
    || ($filters['format'] ?? '') !== ''
    || ($filters['artist_id'] ?? '') !== ''
    || ($filters['album_id'] ?? '') !== '';

$buildSortUrl = static function (string $colKey) use ($baseActionPath, $filters, $sort, $dir, $perPage): string {
    $nextDir = ($sort === $colKey && $dir === 'asc') ? 'desc' : 'asc';
    $params = array_filter($filters, static fn($v): bool => $v !== '' && $v !== null);
    $params['view'] = 'technical';
    $params['sort'] = $colKey;
    $params['dir'] = $nextDir;
    if ($perPage !== 250) {
        $params['per_page'] = $perPage;
    }
    return $baseActionPath . '?' . http_build_query($params);
};

$isVisible = static fn(string $colKey): bool => isset($visibleColumns[$colKey]);
?>
<div class="tech-section">
    <!-- Barra de herramientas estilo Cog: búsqueda, género directo, formato, filas, filtros avanzados y columnas -->
    <div class="tech-toolbar card">
        <form method="get" action="<?= $this->e($baseActionPath) ?>" class="tech-filter-form" id="tech-filter-form">
            <input type="hidden" name="view" value="technical">
            <input type="hidden" name="sort" value="<?= $this->e($sort) ?>">
            <input type="hidden" name="dir" value="<?= $this->e($dir) ?>">
            <?php if (!empty($filters['artist_id'])): ?>
                <input type="hidden" name="artist_id" value="<?= (int) $filters['artist_id'] ?>">
            <?php endif; ?>
            <?php if (!empty($filters['album_id'])): ?>
                <input type="hidden" name="album_id" value="<?= (int) $filters['album_id'] ?>">
            <?php endif; ?>

            <div class="tech-toolbar-top">
                <div class="tech-search-box">
                    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                    <input type="search" name="q" value="<?= $this->e((string) ($filters['q'] ?? '')) ?>"
                           placeholder="Filtrar por título, artista, álbum o género…">
                </div>

                <div class="tech-toolbar-actions">
                    <select name="genre" id="f-genre" class="js-auto-filter" aria-label="Filtrar por género">
                        <option value="">Todos los géneros (<?= count($genres) ?>)</option>
                        <?php foreach ($genres as $g): ?>
                            <option value="<?= $this->e($g->slug) ?>" <?= ($filters['genre'] ?? '') === $g->slug ? 'selected' : '' ?>>
                                <?= $this->e($g->name) ?> (<?= (int) $g->trackCount ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <select name="format" id="f-format" class="js-auto-filter" aria-label="Filtrar por formato">
                        <option value="">Formato: Todos</option>
                        <?php foreach ($facets['formats'] as $fmt): ?>
                            <option value="<?= $this->e($fmt) ?>" <?= strtoupper((string) ($filters['format'] ?? '')) === $fmt ? 'selected' : '' ?>>
                                <?= $this->e($fmt) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <select name="per_page" class="js-auto-filter" aria-label="Pistas por página">
                        <?php foreach ([100, 250, 500, 1000, 2000] as $pp): ?>
                            <option value="<?= $pp ?>" <?= $perPage === $pp ? 'selected' : '' ?>>
                                <?= $pp ?> filas
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <button type="button" class="btn btn-ghost btn-sm js-toggle-filters" aria-expanded="<?= $advancedFilterCount > 0 ? 'true' : 'false' ?>">
                        <i class="fa-solid fa-sliders" aria-hidden="true"></i>
                        <span>Más filtros<?= $advancedFilterCount > 0 ? ' (' . $advancedFilterCount . ')' : '' ?></span>
                    </button>

                    <div class="col-picker-wrap">
                        <button type="button" class="btn btn-ghost btn-sm js-toggle-col-picker" aria-expanded="false">
                            <i class="fa-solid fa-table-columns" aria-hidden="true"></i>
                            <span>Columnas</span>
                        </button>
                        <div class="col-picker-menu" id="col-picker-menu" hidden>
                            <div class="col-picker-title">Columnas visibles (Cog)</div>
                            <div class="col-picker-grid">
                                <?php foreach ($columnDefs as $colKey => $def): ?>
                                    <label class="col-picker-item">
                                        <input type="checkbox"
                                               data-col-toggle="<?= $this->e($colKey) ?>"
                                               <?= $isVisible($colKey) ? 'checked' : '' ?>
                                               <?= $colKey === 'title' ? 'disabled' : '' ?>>
                                        <span><?= $this->e($def['label']) ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-sm">Filtrar</button>
                    <?php if ($hasAnyFilter): ?>
                        <a href="<?= $this->e($baseActionPath) ?>?view=technical" class="btn btn-ghost btn-sm">Limpiar</a>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Panel desplegable de filtros técnicos avanzados -->
            <div class="filter-panel" id="tech-filter-panel" <?= $advancedFilterCount > 0 ? '' : 'hidden' ?>>
                <div class="filter-grid">
                    <div class="form-field">
                        <label for="f-codec">Codec</label>
                        <select id="f-codec" name="codec" class="js-auto-filter">
                            <option value="">Todos</option>
                            <?php foreach ($facets['codecs'] as $cdc): ?>
                                <option value="<?= $this->e($cdc) ?>" <?= ($filters['codec'] ?? '') === $cdc ? 'selected' : '' ?>>
                                    <?= $this->e($cdc) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-field">
                        <label for="f-sample-rate">Frecuencia (Hz)</label>
                        <select id="f-sample-rate" name="sample_rate" class="js-auto-filter">
                            <option value="">Todas</option>
                            <?php foreach ($facets['sample_rates'] as $sr): ?>
                                <option value="<?= (int) $sr ?>" <?= (string) ($filters['sample_rate'] ?? '') === (string) $sr ? 'selected' : '' ?>>
                                    <?= $this->e(FormatHelper::sampleRate($sr)) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-field">
                        <label for="f-bit-depth">Profundidad de bits</label>
                        <select id="f-bit-depth" name="bit_depth" class="js-auto-filter">
                            <option value="">Todas</option>
                            <?php foreach ($facets['bit_depths'] as $bd): ?>
                                <option value="<?= (int) $bd ?>" <?= (string) ($filters['bit_depth'] ?? '') === (string) $bd ? 'selected' : '' ?>>
                                    <?= (int) $bd ?> bits
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-field">
                        <label for="f-lossless">Compresión</label>
                        <select id="f-lossless" name="lossless" class="js-auto-filter">
                            <option value="">Todas</option>
                            <option value="1" <?= ($filters['lossless'] ?? '') === '1' ? 'selected' : '' ?>>Lossless (Sin pérdida)</option>
                            <option value="0" <?= ($filters['lossless'] ?? '') === '0' ? 'selected' : '' ?>>Lossy (Con pérdida)</option>
                        </select>
                    </div>

                    <div class="form-field">
                        <label for="f-country">País</label>
                        <select id="f-country" name="country" class="js-auto-filter">
                            <option value="">Todos</option>
                            <?php foreach ($facets['countries'] as $ctry): ?>
                                <option value="<?= $this->e($ctry) ?>" <?= ($filters['country'] ?? '') === $ctry ? 'selected' : '' ?>>
                                    <?= $this->e($ctry) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-field">
                        <label>Año (desde / hasta)</label>
                        <div class="range-inputs">
                            <input type="number" name="year_min" placeholder="Mín" value="<?= $this->e((string) ($filters['year_min'] ?? '')) ?>">
                            <input type="number" name="year_max" placeholder="Máx" value="<?= $this->e((string) ($filters['year_max'] ?? '')) ?>">
                        </div>
                    </div>

                    <div class="form-field">
                        <label>Bitrate kbps (mín / máx)</label>
                        <div class="range-inputs">
                            <input type="number" name="bitrate_min" placeholder="128" value="<?= $this->e((string) ($filters['bitrate_min'] ?? '')) ?>">
                            <input type="number" name="bitrate_max" placeholder="1411" value="<?= $this->e((string) ($filters['bitrate_max'] ?? '')) ?>">
                        </div>
                    </div>

                    <div class="form-field">
                        <label>Duración seg. (mín / máx)</label>
                        <div class="range-inputs">
                            <input type="number" name="duration_min" placeholder="0" value="<?= $this->e((string) ($filters['duration_min'] ?? '')) ?>">
                            <input type="number" name="duration_max" placeholder="900" value="<?= $this->e((string) ($filters['duration_max'] ?? '')) ?>">
                        </div>
                    </div>

                    <div class="form-field">
                        <label for="f-rating-min">Valoración mín. (0-5)</label>
                        <input type="number" id="f-rating-min" name="rating_min" min="0" max="5" step="0.5"
                               value="<?= $this->e((string) ($filters['rating_min'] ?? '')) ?>">
                    </div>

                    <div class="form-field">
                        <label for="f-plays-min">Reproducciones mín.</label>
                        <input type="number" id="f-plays-min" name="plays_min" min="0"
                               value="<?= $this->e((string) ($filters['plays_min'] ?? '')) ?>">
                    </div>
                </div>
            </div>
        </form>
    </div>

    <!-- Barra de estado de la lista estilo Cog / Winamp -->
    <div class="tech-results-bar">
        <span class="muted">
            Mostrando <strong><?= count($tracks) ?></strong> de <strong><?= number_format($totalTracks, 0, ',', '.') ?></strong> pistas
            <?php if (($filters['genre'] ?? '') !== ''): ?>
                · Género: <span class="badge"><?= $this->e((string) $filters['genre']) ?></span>
            <?php endif; ?>
            <?php if (($filters['format'] ?? '') !== ''): ?>
                · Formato: <span class="badge badge-ok"><?= $this->e(strtoupper((string) $filters['format'])) ?></span>
            <?php endif; ?>
        </span>
        <span class="muted">
            Página <?= (int) $page ?> / <?= (int) $totalPages ?>
        </span>
    </div>

    <?php if ($tracks === []): ?>
        <div class="card card-muted empty-state">
            <i class="fa-solid fa-compact-disc empty-icon" aria-hidden="true"></i>
            <h2>No se encontraron pistas con esos filtros</h2>
            <p class="muted">Prueba a limpiar los filtros o cambiar el criterio de búsqueda.</p>
        </div>
    <?php else: ?>
        <div class="table-wrap tech-table-wrap card">
            <table class="data-table tech-table" id="cog-tech-table">
                <thead>
                    <tr>
                        <th data-col="track_number" class="col-track-num" <?= $isVisible('track_number') ? '' : 'hidden' ?>>
                            <a href="<?= $this->e($buildSortUrl('track_number')) ?>" class="tech-sort-link <?= $sort === 'track_number' ? 'is-sorted' : '' ?>">
                                <span>#</span>
                                <i class="fa-solid <?= $sort === 'track_number' ? ($dir === 'asc' ? 'fa-sort-up' : 'fa-sort-down') : 'fa-sort' ?>" aria-hidden="true"></i>
                            </a>
                        </th>
                        <th class="col-play-actions">Acciones</th>
                        <?php foreach ($columnDefs as $colKey => $def):
                            if ($colKey === 'track_number') continue;
                            $isCurrentSort = ($sort === $colKey);
                            $sortIcon = $isCurrentSort
                                ? ($dir === 'asc' ? 'fa-sort-up' : 'fa-sort-down')
                                : 'fa-sort';
                        ?>
                            <th data-col="<?= $this->e($colKey) ?>" <?= $isVisible($colKey) ? '' : 'hidden' ?>>
                                <a href="<?= $this->e($buildSortUrl($colKey)) ?>" class="tech-sort-link <?= $isCurrentSort ? 'is-sorted' : '' ?>">
                                    <span><?= $this->e($def['label']) ?></span>
                                    <i class="fa-solid <?= $this->e($sortIcon) ?>" aria-hidden="true"></i>
                                </a>
                            </th>
                        <?php endforeach; ?>
                        <th class="col-actions" aria-label="Inspección técnica">Info</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($tracks as $track): ?>
                        <tr class="selectable-item" data-track-id="<?= (int) $track->id ?>">
                            <td data-col="track_number" class="col-track-num mono muted" <?= $isVisible('track_number') ? '' : 'hidden' ?>>
                                <span class="queue-num-val"><?= $track->trackNumber !== null ? (int) $track->trackNumber : '—' ?></span>
                            </td>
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
                                    <?php if ($enableFavorites ?? true):
                                        $isLiked = !empty($likedMap[$track->id]);
                                    ?>
                                        <button type="button" class="icon-btn icon-btn-sm js-toggle-like <?= $isLiked ? 'is-liked' : '' ?>"
                                                data-track-id="<?= (int) $track->id ?>"
                                                title="<?= $isLiked ? 'Quitar de favoritos' : 'Añadir a favoritos' ?>"
                                                aria-label="Favorito">
                                            <i class="<?= $isLiked ? 'fa-solid' : 'fa-regular' ?> fa-heart" aria-hidden="true"></i>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td data-col="favorite" class="technical-cell-fav" <?= $isVisible('favorite') ? '' : 'hidden' ?>>
                                <?php if ($currentUser !== null && ($enableFavorites ?? true)):
                                    $isLiked = !empty($likedMap[$track->id]);
                                ?>
                                    <button type="button" class="icon-btn icon-btn-sm js-toggle-like <?= $isLiked ? 'is-liked' : '' ?>"
                                            data-track-id="<?= (int) $track->id ?>"
                                            title="<?= $isLiked ? 'Quitar de favoritos' : 'Añadir a favoritos' ?>"
                                            aria-label="Favorito">
                                        <i class="<?= $isLiked ? 'fa-solid' : 'fa-regular' ?> fa-heart" aria-hidden="true"></i>
                                    </button>
                                <?php else: ?>
                                    <span class="muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td data-col="title" class="col-title">
                                <strong><?= $this->e($track->title) ?></strong>
                            </td>
                            <td data-col="artist" <?= $isVisible('artist') ? '' : 'hidden' ?>>
                                <?php if ($track->artistId !== null): ?>
                                    <a href="/artistas/<?= (int) $track->artistId ?>"><?= $this->e($track->artistName) ?></a>
                                <?php else: ?>
                                    <?= $this->e($track->artistName) ?>
                                <?php endif; ?>
                            </td>
                            <td data-col="album" <?= $isVisible('album') ? '' : 'hidden' ?>>
                                <?php if ($track->albumId !== null): ?>
                                    <a href="/albumes/<?= (int) $track->albumId ?>"><?= $this->e($track->albumTitle) ?></a>
                                <?php else: ?>
                                    <?= $this->e($track->albumTitle) ?>
                                <?php endif; ?>
                            </td>
                            <td data-col="album_artist" class="muted" <?= $isVisible('album_artist') ? '' : 'hidden' ?>>
                                <?= $this->e($track->albumArtist ?? $track->artistName) ?>
                            </td>
                            <td data-col="genre" class="muted" <?= $isVisible('genre') ? '' : 'hidden' ?>>
                                <?= $this->e($track->genreSummary ?? '—') ?>
                            </td>
                            <td data-col="year" class="mono" <?= $isVisible('year') ? '' : 'hidden' ?>>
                                <?= $track->year !== null ? (int) $track->year : '—' ?>
                            </td>
                            <td data-col="country" <?= $isVisible('country') ? '' : 'hidden' ?>>
                                <?= $this->e($track->country ?? '—') ?>
                            </td>
                            <td data-col="disc_number" class="mono muted" <?= $isVisible('disc_number') ? '' : 'hidden' ?>>
                                <?= (int) $track->discNumber ?>
                            </td>
                            <td data-col="duration" class="mono" <?= $isVisible('duration') ? '' : 'hidden' ?>>
                                <?= $this->e($track->formattedDuration()) ?>
                            </td>
                            <td data-col="format" <?= $isVisible('format') ? '' : 'hidden' ?>>
                                <span class="badge <?= $track->isLossless ? 'badge-ok' : '' ?>">
                                    <?= $this->e($track->format) ?>
                                </span>
                            </td>
<?php
$restrictAudio = !empty($restrictTechnicalAudio);
?>
                            <td data-col="codec" class="mono muted" <?= $isVisible('codec') ? '' : 'hidden' ?>>
                                <?= $restrictAudio ? '—' : $this->e($track->codec) ?>
                            </td>
                            <td data-col="bitrate" class="mono" <?= $isVisible('bitrate') ? '' : 'hidden' ?>>
                                <?= $restrictAudio ? '—' : $this->e($track->formattedBitrate()) ?>
                            </td>
                            <td data-col="sample_rate" class="mono" <?= $isVisible('sample_rate') ? '' : 'hidden' ?>>
                                <?= $restrictAudio ? '—' : $this->e($track->formattedSampleRate()) ?>
                            </td>
                            <td data-col="bit_depth" class="mono" <?= $isVisible('bit_depth') ? '' : 'hidden' ?>>
                                <?= $restrictAudio ? '—' : $this->e($track->formattedBitDepth()) ?>
                            </td>
                            <td data-col="channels" <?= $isVisible('channels') ? '' : 'hidden' ?>>
                                <?= $this->e(FormatHelper::channels($track->channels)) ?>
                            </td>
                            <td data-col="file_size" class="mono muted" <?= $isVisible('file_size') ? '' : 'hidden' ?>>
                                <?= $this->e($track->formattedFileSize()) ?>
                            </td>
                            <td data-col="rating" <?= $isVisible('rating') ? '' : 'hidden' ?>>
                                <?php if ($enableRatings ?? true):
                                    $userRating = (int) ($userRatingsMap[$track->id] ?? 0);
                                ?>
                                    <div class="star-rating-widget js-star-rating" data-track-id="<?= (int) $track->id ?>" data-current-rating="<?= $userRating ?>" title="Valorar de 1 a 5 estrellas">
                                        <?php for ($s = 1; $s <= 5; $s++): ?>
                                            <button type="button" class="star-btn js-rate-star <?= $s <= $userRating ? 'is-starred' : '' ?>" data-rating="<?= $s ?>" aria-label="<?= $s ?> estrellas">
                                                <i class="<?= $s <= $userRating ? 'fa-solid' : 'fa-regular' ?> fa-star" aria-hidden="true"></i>
                                            </button>
                                        <?php endfor; ?>
                                    </div>
                                <?php else: ?>
                                    <span class="mono"><?= $track->avgRating > 0 ? number_format($track->avgRating, 1) . ' ★' : '—' ?></span>
                                <?php endif; ?>
                            </td>
                            <td data-col="plays" class="mono" <?= $isVisible('plays') ? '' : 'hidden' ?>>
                                <?= (int) $track->playCount ?>
                            </td>
                            <td data-col="popularity" class="mono" <?= $isVisible('popularity') ? '' : 'hidden' ?>>
                                <?= number_format($track->popularityScore, 1) ?>
                            </td>
                            <td data-col="created_at" class="mono muted" <?= $isVisible('created_at') ? '' : 'hidden' ?>>
                                <?= $this->e(substr($track->createdAt, 0, 10)) ?>
                            </td>
                            <td class="col-actions">
                                <button type="button"
                                        class="icon-btn js-track-info"
                                        data-track-id="<?= (int) $track->id ?>"
                                        title="Ver metadatos técnicos completos"
                                        aria-label="Metadatos técnicos de <?= $this->e($track->title) ?>">
                                    <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?= $this->partial('components/pagination', [
            'page' => $page,
            'totalPages' => $totalPages,
            'basePath' => $baseActionPath,
            'queryParams' => array_merge($filters, [
                'view' => 'technical',
                'sort' => $sort,
                'dir' => $dir,
                'per_page' => $perPage !== 250 ? $perPage : null,
            ]),
        ]) ?>
    <?php endif; ?>
</div>

<?= $this->partial('components/track-info-modal') ?>
