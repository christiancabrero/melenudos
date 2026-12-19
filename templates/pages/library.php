<?php
/**
 * Biblioteca musical (`/biblioteca`) con conmutador entre Vista Visual (Spotify)
 * y Vista Técnica (Cog / Winamp).
 *
 * Variables:
 * - $viewMode ('visual'|'technical')
 * - $summary (array{tracks:int,albums:int,artists:int,genres:int,total_duration:float,total_size:int})
 * - Si $viewMode === 'visual': $searchQuery, $selectedGenre, $recentAlbums, $recentTracks, $topGenres, $topArtists
 * - Si $viewMode === 'technical': las variables de technical-table.php
 */
use App\Helpers\FormatHelper;

$activeGenre = (string) ($selectedGenre ?? ($filters['genre'] ?? ''));
$visualHref = '/biblioteca?view=visual' . ($activeGenre !== '' ? '&genre=' . rawurlencode($activeGenre) : '');
$techHref = '/biblioteca?view=technical' . ($activeGenre !== '' ? '&genre=' . rawurlencode($activeGenre) : '');

$selectedDir1 = (string) ($dirExplorer['selected_dir1'] ?? ($_GET['dir1'] ?? ''));
$selectedDir2 = (string) ($dirExplorer['selected_dir2'] ?? ($_GET['dir2'] ?? ''));
$dirParams = [];
if ($selectedDir1 !== '') {
    $dirParams['dir1'] = $selectedDir1;
}
if ($selectedDir2 !== '') {
    $dirParams['dir2'] = $selectedDir2;
}
$filters = $filters ?? [];
foreach ($filters as $k => $v) {
    if ($v !== '' && $v !== null && !in_array($k, ['view', 'dir1', 'dir2'], true)) {
        $dirParams[$k] = $v;
    }
}
$dirQueryStr = !empty($dirParams) ? '&' . http_build_query($dirParams) : '';

$dirVisualHref = '/biblioteca?view=dir_visual' . $dirQueryStr;
$dirTechHref = '/biblioteca?view=dir_technical' . $dirQueryStr;
?>
<div class="page">
    <header class="page-header page-header-split">
        <div>
            <h1>Biblioteca musical</h1>
            <p class="lead">
                <?= number_format($summary['tracks'], 0, ',', '.') ?> pistas ·
                <?= number_format($summary['albums'], 0, ',', '.') ?> álbumes ·
                <?= number_format($summary['artists'], 0, ',', '.') ?> artistas ·
                <?= $this->e(FormatHelper::humanDuration($summary['total_duration'])) ?> ·
                <?= $this->e(FormatHelper::fileSize($summary['total_size'])) ?>
            </p>
        </div>

        <div class="view-switcher" role="group" aria-label="Modo de vista de la biblioteca">
            <a href="<?= $this->e($visualHref) ?>"
               class="btn btn-sm <?= $viewMode === 'visual' ? '' : 'btn-ghost' ?>"
               aria-current="<?= $viewMode === 'visual' ? 'page' : 'false' ?>">
                <i class="fa-solid fa-grip" aria-hidden="true"></i>
                <span>Visual (Spotify)</span>
            </a>
            <a href="<?= $this->e($techHref) ?>"
               class="btn btn-sm <?= $viewMode === 'technical' ? '' : 'btn-ghost' ?>"
               aria-current="<?= $viewMode === 'technical' ? 'page' : 'false' ?>">
                <i class="fa-solid fa-table-list" aria-hidden="true"></i>
                <span>Técnica (Cog)</span>
            </a>
            <a href="<?= $this->e($dirVisualHref) ?>"
               class="btn btn-sm <?= $viewMode === 'dir_visual' ? '' : 'btn-ghost' ?>"
               aria-current="<?= $viewMode === 'dir_visual' ? 'page' : 'false' ?>">
                <i class="fa-solid fa-folder-tree" aria-hidden="true"></i>
                <span>Visual directorio</span>
            </a>
            <a href="<?= $this->e($dirTechHref) ?>"
               class="btn btn-sm <?= $viewMode === 'dir_technical' ? '' : 'btn-ghost' ?>"
               aria-current="<?= $viewMode === 'dir_technical' ? 'page' : 'false' ?>">
                <i class="fa-solid fa-sitemap" aria-hidden="true"></i>
                <span>Técnica directorio</span>
            </a>
        </div>
    </header>

    <?php if ($viewMode === 'technical'): ?>
        <?= $this->partial('components/technical-table', [
            'tracks' => $tracks,
            'totalTracks' => $totalTracks,
            'page' => $page,
            'totalPages' => $totalPages,
            'perPage' => $perPage ?? 250,
            'filters' => $filters,
            'sort' => $sort,
            'dir' => $dir,
            'facets' => $facets,
            'genres' => $genres,
            'columnDefs' => $columnDefs,
            'visibleColumns' => $visibleColumns,
            'baseActionPath' => '/biblioteca',
        ]) ?>
    <?php elseif ($viewMode === 'dir_visual' || $viewMode === 'dir_technical'): ?>
        <?= $this->partial('components/directory-explorer', [
            'viewMode' => $viewMode,
            'dirExplorer' => $dirExplorer ?? [],
            'searchQuery' => $searchQuery ?? '',
        ]) ?>
    <?php elseif ($summary['tracks'] === 0): ?>
        <div class="card empty-state">
            <i class="fa-solid fa-record-vinyl empty-icon" aria-hidden="true"></i>
            <h2>Tu biblioteca musical aún está vacía</h2>
            <p class="muted">
                Ejecuta el escáner desde el panel de administración o mediante el comando CLI
                <code>php scripts/scanner/scan.php</code> para indexar tus archivos musicales.
            </p>
            <div class="form-actions">
                <a href="/admin" class="btn">
                    <i class="fa-solid fa-rotate" aria-hidden="true"></i>
                    <span>Ir al escáner en Administración</span>
                </a>
            </div>
        </div>
    <?php else: ?>
        <!-- Vista Visual (Spotify) -->
        <?php $allGenresList = !empty($genres) ? $genres : (!empty($topGenres) ? $topGenres : []); ?>
        <?php if (!empty($allGenresList)): ?>
            <section class="lib-block">
                <div class="lib-block-head">
                    <h2>Filtrar por género</h2>
                    <div class="view-switcher">
                        <?php if ($activeGenre !== ''): ?>
                            <a href="/biblioteca?view=technical&genre=<?= $this->e(rawurlencode($activeGenre)) ?>" class="btn btn-ghost btn-sm">
                                <i class="fa-solid fa-table-list" aria-hidden="true"></i>
                                <span>Abrir este género en vista Cog</span>
                            </a>
                            <a href="/biblioteca?view=visual" class="btn btn-ghost btn-sm">Quitar filtro</a>
                        <?php endif; ?>
                        <?php if (count($allGenresList) > 16): ?>
                            <button type="button" class="btn btn-ghost btn-sm js-expand-genres" aria-expanded="false" data-count="<?= count($allGenresList) ?>" data-initial="16">
                                <i class="fa-solid fa-chevron-down" aria-hidden="true"></i>
                                <span class="js-expand-genres-text">Ver todos (<?= count($allGenresList) ?>)</span>
                            </button>
                        <?php else: ?>
                            <span class="muted field-hint"><?= count($allGenresList) ?> <?= count($allGenresList) === 1 ? 'género' : 'géneros' ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="genre-pills">
                    <a href="/biblioteca?view=visual" class="genre-pill <?= $activeGenre === '' ? 'is-active' : '' ?>">
                        <span>Todos</span>
                    </a>
                    <?php foreach ($allGenresList as $gIdx => $g):
                        $isGenreActive = ($activeGenre === $g->slug || $activeGenre === $g->name);
                        $isPillExtra = ($gIdx >= 16 && !$isGenreActive);
                    ?>
                        <a href="/biblioteca?view=visual&genre=<?= $this->e(rawurlencode($g->slug)) ?>"
                           class="genre-pill <?= $isGenreActive ? 'is-active' : '' ?> <?= $isPillExtra ? 'genre-pill-extra' : '' ?>"
                           <?= $isPillExtra ? 'hidden' : '' ?>>
                            <span><?= $this->e($g->name) ?></span>
                            <small><?= (int) $g->trackCount ?></small>
                        </a>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <?php if (!empty($recentAlbums)): ?>
            <section class="lib-block collapsable-section" data-section-id="library_recent_albums">
                <div class="lib-block-head">
                    <h2><?= $activeGenre !== '' ? 'Álbumes del género seleccionado (' . (int) ($genreAlbumCount ?? count($recentAlbums)) . ')' : 'Álbumes recientes' ?></h2>
                    <div class="inline-controls">
                        <button type="button" class="btn btn-ghost btn-sm js-toggle-section-visibility"
                                data-section-id="library_recent_albums"
                                aria-expanded="true"
                                title="Ocultar o mostrar esta sección">
                            <i class="fa-solid fa-eye-slash" aria-hidden="true"></i>
                            <span class="toggle-text">Ocultar</span>
                        </button>
                        <?php if ($activeGenre !== ''): ?>
                            <?php $totalAlbumsInGenre = (int) ($genreAlbumCount ?? count($recentAlbums)); ?>
                            <?php if ($totalAlbumsInGenre > 12): ?>
                                <button type="button" class="btn btn-ghost btn-sm js-expand-albums"
                                        data-count="<?= $totalAlbumsInGenre ?>"
                                        data-initial="12"
                                        aria-expanded="false">
                                    <i class="fa-solid fa-chevron-down" aria-hidden="true"></i>
                                    <span class="js-expand-albums-text">Ver todos (<?= $totalAlbumsInGenre ?>)</span>
                                </button>
                            <?php else: ?>
                                <span class="muted field-hint"><?= $totalAlbumsInGenre ?> <?= $totalAlbumsInGenre === 1 ? 'álbum' : 'álbumes' ?></span>
                            <?php endif; ?>
                        <?php else: ?>
                            <a href="/albumes" class="btn btn-ghost btn-sm">Ver todos (<?= (int) $summary['albums'] ?>)</a>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="section-collapsible-content">
                    <div class="media-grid">
                        <?php foreach ($recentAlbums as $aIdx => $album):
                            $isExtra = ($activeGenre !== '' && $aIdx >= 12);
                        ?>
                            <?= $this->partial('components/album-card', [
                                'album' => $album,
                                'extraClass' => $isExtra ? 'album-card-extra' : '',
                                'hidden' => $isExtra,
                            ]) ?>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>
        <?php endif; ?>

        <?php if (!empty($topArtists)): ?>
            <section class="lib-block collapsable-section" data-section-id="library_top_artists">
                <div class="lib-block-head">
                    <h2><?= $activeGenre !== '' ? 'Artistas del género seleccionado (' . (int) ($genreArtistCount ?? count($topArtists)) . ')' : 'Artistas destacados' ?></h2>
                    <div class="inline-controls">
                        <button type="button" class="btn btn-ghost btn-sm js-toggle-section-visibility"
                                data-section-id="library_top_artists"
                                aria-expanded="true"
                                title="Ocultar o mostrar esta sección">
                            <i class="fa-solid fa-eye-slash" aria-hidden="true"></i>
                            <span class="toggle-text">Ocultar</span>
                        </button>
                        <?php if ($activeGenre !== ''): ?>
                            <?php $totalArtistsInGenre = (int) ($genreArtistCount ?? count($topArtists)); ?>
                            <?php if ($totalArtistsInGenre > 12): ?>
                                <button type="button" class="btn btn-ghost btn-sm js-expand-artists"
                                        data-count="<?= $totalArtistsInGenre ?>"
                                        data-initial="12"
                                        aria-expanded="false">
                                    <i class="fa-solid fa-chevron-down" aria-hidden="true"></i>
                                    <span class="js-expand-artists-text">Ver todos (<?= $totalArtistsInGenre ?>)</span>
                                </button>
                            <?php else: ?>
                                <span class="muted field-hint"><?= $totalArtistsInGenre ?> <?= $totalArtistsInGenre === 1 ? 'artista' : 'artistas' ?></span>
                            <?php endif; ?>
                        <?php else: ?>
                            <a href="/artistas" class="btn btn-ghost btn-sm">Ver todos (<?= (int) $summary['artists'] ?>)</a>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="section-collapsible-content">
                    <div class="media-grid">
                        <?php foreach ($topArtists as $artIdx => $artist):
                            $isExtra = ($activeGenre !== '' && $artIdx >= 12);
                        ?>
                            <?= $this->partial('components/artist-card', [
                                'artist' => $artist,
                                'extraClass' => $isExtra ? 'artist-card-extra' : '',
                                'hidden' => $isExtra,
                            ]) ?>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>
        <?php endif; ?>

        <?php if (!empty($recentTracks)): ?>
            <section class="lib-block card">
                <div class="card-head">
                    <h2><?= $activeGenre !== '' ? 'Canciones del género seleccionado' : 'Últimas pistas incorporadas' ?></h2>
                    <a href="<?= $this->e($techHref) ?>" class="btn btn-ghost btn-sm">Tabla técnica completa (Cog)</a>
                </div>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th class="is-sortable col-track-num" data-sort-type="num"># <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                                <th class="col-play-actions">Acciones</th>
                                <th class="is-sortable" data-sort-type="text">Título <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                                <th class="is-sortable" data-sort-type="text">Artista <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                                <th class="is-sortable" data-sort-type="text">Álbum <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                                <th class="is-sortable" data-sort-type="text">Señal / Formato <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                                <th class="is-sortable" data-sort-type="time">Duración <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                                <th>Info</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentTracks as $idx => $track): ?>
                                <tr class="selectable-item" data-track-id="<?= (int) $track->id ?>">
                                    <td class="col-track-num mono muted"><span class="queue-num-val"><?= $track->trackNumber !== null ? (int) $track->trackNumber : ($idx + 1) ?></span></td>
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
                                        </div>
                                    </td>
                                    <td><strong><?= $this->e($track->title) ?></strong></td>
                                    <td>
                                        <?php if ($track->artistId !== null): ?>
                                            <a href="/artistas/<?= (int) $track->artistId ?>"><?= $this->e($track->artistName) ?></a>
                                        <?php else: ?>
                                            <?= $this->e($track->artistName) ?>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($track->albumId !== null): ?>
                                            <a href="/albumes/<?= (int) $track->albumId ?>"><?= $this->e($track->albumTitle) ?></a>
                                        <?php else: ?>
                                            <?= $this->e($track->albumTitle) ?>
                                        <?php endif; ?>
                                    </td>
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
    <?php endif; ?>
</div>
