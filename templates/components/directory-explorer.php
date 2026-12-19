<?php
/**
 * Explorador en modo árbol / columnas Miller (2-3 niveles) para:
 * - Vista Visual modo directorio (`dir_visual`)
 * - Vista Técnica modo directorio (`dir_technical`)
 *
 * Variables:
 * - $viewMode ('dir_visual'|'dir_technical')
 * - $dirExplorer (array{level1:list<array>,level2:list<array>,selected_dir1:string,selected_dir2:string,active_path:string,tracks:list<\App\Models\Track>})
 * - $searchQuery (string)
 */
$level1 = $dirExplorer['level1'] ?? [];
$level2 = $dirExplorer['level2'] ?? [];
$selectedDir1 = (string) ($dirExplorer['selected_dir1'] ?? '');
$selectedDir2 = (string) ($dirExplorer['selected_dir2'] ?? '');
$activePath = (string) ($dirExplorer['active_path'] ?? '');
$tracks = $dirExplorer['tracks'] ?? [];
$searchQuery = (string) ($searchQuery ?? '');

$filters = $filters ?? [];
$facets = $facets ?? ['formats' => [], 'codecs' => [], 'sample_rates' => [], 'bit_depths' => []];
$genres = $genres ?? [];

$advancedFilterKeys = ['codec', 'sample_rate', 'bit_depth', 'lossless', 'year_min', 'year_max', 'bitrate_min', 'bitrate_max'];
$advancedFilterCount = 0;
foreach ($advancedFilterKeys as $k) {
    if (isset($filters[$k]) && $filters[$k] !== '' && $filters[$k] !== null) {
        $advancedFilterCount++;
    }
}
$hasAnyFilter = $advancedFilterCount > 0
    || ($filters['genre'] ?? '') !== ''
    || ($filters['format'] ?? '') !== ''
    || $searchQuery !== '';

$filterParams = [];
foreach ($filters as $k => $v) {
    if ($v !== '' && $v !== null && !in_array($k, ['view', 'dir1', 'dir2', 'q'], true)) {
        $filterParams[$k] = $v;
    }
}
$filterQueryStr = $filterParams !== [] ? '&' . http_build_query($filterParams) : '';
?>
<div class="dir-explorer-section">
    <div class="card tech-toolbar">
        <form method="get" action="/biblioteca" class="tech-filter-form" id="dir-filter-form">
            <input type="hidden" name="view" value="<?= $this->e($viewMode) ?>">
            <?php if ($selectedDir1 !== ''): ?>
                <input type="hidden" name="dir1" value="<?= $this->e($selectedDir1) ?>">
            <?php endif; ?>
            <?php if ($selectedDir2 !== ''): ?>
                <input type="hidden" name="dir2" value="<?= $this->e($selectedDir2) ?>">
            <?php endif; ?>

            <div class="tech-toolbar-top">
                <div class="tech-search-box">
                    <i class="fa-solid fa-folder-tree" aria-hidden="true"></i>
                    <input type="search" name="q" value="<?= $this->e($searchQuery) ?>"
                           placeholder="Filtrar carpetas o pistas dentro del árbol…">
                </div>

                <div class="tech-toolbar-actions">
                    <select name="genre" id="dir-f-genre" class="js-auto-filter" aria-label="Filtrar por género">
                        <option value="">Todos los géneros (<?= count($genres) ?>)</option>
                        <?php foreach ($genres as $g): ?>
                            <option value="<?= $this->e($g->slug) ?>" <?= ($filters['genre'] ?? '') === $g->slug ? 'selected' : '' ?>>
                                <?= $this->e($g->name) ?> (<?= (int) $g->trackCount ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <select name="format" id="dir-f-format" class="js-auto-filter" aria-label="Filtrar por formato">
                        <option value="">Formato: Todos</option>
                        <?php foreach ($facets['formats'] as $fmt): ?>
                            <option value="<?= $this->e($fmt) ?>" <?= strtoupper((string) ($filters['format'] ?? '')) === $fmt ? 'selected' : '' ?>>
                                <?= $this->e($fmt) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>

                    <button type="button" class="btn btn-ghost btn-sm js-toggle-filters" aria-expanded="<?= $advancedFilterCount > 0 ? 'true' : 'false' ?>">
                        <i class="fa-solid fa-sliders" aria-hidden="true"></i>
                        <span>Filtros Cog<?= $advancedFilterCount > 0 ? ' (' . $advancedFilterCount . ')' : '' ?></span>
                    </button>

                    <button type="submit" class="btn btn-sm">Filtrar</button>
                    <?php if ($hasAnyFilter): ?>
                        <a href="/biblioteca?view=<?= $this->e($viewMode) ?><?= $selectedDir1 !== '' ? '&dir1=' . rawurlencode($selectedDir1) : '' ?><?= $selectedDir2 !== '' ? '&dir2=' . rawurlencode($selectedDir2) : '' ?>" class="btn btn-ghost btn-sm">Limpiar</a>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Panel desplegable de filtros Cog -->
            <div class="filter-panel" id="tech-filter-panel" <?= $advancedFilterCount > 0 ? '' : 'hidden' ?>>
                <div class="filter-grid">
                    <div class="form-field">
                        <label for="dir-f-codec">Codec</label>
                        <select id="dir-f-codec" name="codec" class="js-auto-filter">
                            <option value="">Todos</option>
                            <?php foreach ($facets['codecs'] as $cdc): ?>
                                <option value="<?= $this->e($cdc) ?>" <?= ($filters['codec'] ?? '') === $cdc ? 'selected' : '' ?>>
                                    <?= $this->e($cdc) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-field">
                        <label for="dir-f-lossless">Tipo de audio</label>
                        <select id="dir-f-lossless" name="lossless" class="js-auto-filter">
                            <option value="">Todos</option>
                            <option value="1" <?= ($filters['lossless'] ?? '') === '1' ? 'selected' : '' ?>>Lossless (sin pérdidas)</option>
                            <option value="0" <?= ($filters['lossless'] ?? '') === '0' ? 'selected' : '' ?>>Lossy (con pérdidas)</option>
                        </select>
                    </div>

                    <div class="form-field">
                        <label for="dir-f-samplerate">Muestreo (Hz)</label>
                        <select id="dir-f-samplerate" name="sample_rate" class="js-auto-filter">
                            <option value="">Todos</option>
                            <?php foreach ($facets['sample_rates'] as $sr): ?>
                                <option value="<?= $sr ?>" <?= (string) ($filters['sample_rate'] ?? '') === (string) $sr ? 'selected' : '' ?>>
                                    <?= $sr >= 1000 ? ($sr / 1000) . ' kHz' : $sr . ' Hz' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-field">
                        <label for="dir-f-bitdepth">Bits</label>
                        <select id="dir-f-bitdepth" name="bit_depth" class="js-auto-filter">
                            <option value="">Todos</option>
                            <?php foreach ($facets['bit_depths'] as $bd): ?>
                                <option value="<?= $bd ?>" <?= (string) ($filters['bit_depth'] ?? '') === (string) $bd ? 'selected' : '' ?>>
                                    <?= $bd ?>-bit
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-field">
                        <label for="dir-f-bitrate-min">Bitrate mín (kbps)</label>
                        <input type="number" id="dir-f-bitrate-min" name="bitrate_min" min="32" max="9216" step="32"
                               value="<?= $this->e((string) ($filters['bitrate_min'] ?? '')) ?>" placeholder="Ej: 320">
                    </div>

                    <div class="form-field">
                        <label for="dir-f-year-min">Año mín</label>
                        <input type="number" id="dir-f-year-min" name="year_min" min="1900" max="2100"
                               value="<?= $this->e((string) ($filters['year_min'] ?? '')) ?>" placeholder="Ej: 1980">
                    </div>

                    <div class="form-field">
                        <label for="dir-f-year-max">Año máx</label>
                        <input type="number" id="dir-f-year-max" name="year_max" min="1900" max="2100"
                               value="<?= $this->e((string) ($filters['year_max'] ?? '')) ?>" placeholder="Ej: 2026">
                    </div>
                </div>
            </div>
        </form>
    </div>

    <div class="dir-explorer-grid">
        <!-- Columna 1: Directorio principal (Nivel 1) -->
        <section class="card dir-col dir-col-1" aria-label="Directorio principal">
            <div class="dir-col-head">
                <h2>
                    <i class="fa-solid fa-hard-drive" aria-hidden="true"></i>
                    <span>Directorio principal (<?= count($level1) ?>)</span>
                </h2>
            </div>
            <div class="dir-col-body">
                <?php foreach ($level1 as $item):
                    $isActive = ($item['path'] === $selectedDir1);
                    $href = '/biblioteca?view=' . rawurlencode($viewMode)
                        . '&dir1=' . rawurlencode($item['path'])
                        . ($searchQuery !== '' ? '&q=' . rawurlencode($searchQuery) : '')
                        . $filterQueryStr;
                ?>
                    <div class="dir-node selectable-item <?= $isActive ? 'is-active' : '' ?>"
                         data-dir-path="<?= $this->e($item['path']) ?>">
                        <a href="<?= $this->e($href) ?>" class="dir-node-link">
                            <span class="dir-node-thumb">
                                <?php if (empty($coversRestricted) && $item['cover_url'] !== ''): ?>
                                    <img src="<?= $this->e($item['cover_url']) ?>" alt="" loading="lazy">
                                <?php else: ?>
                                    <i class="fa-solid fa-folder" aria-hidden="true"></i>
                                <?php endif; ?>
                            </span>
                            <span class="dir-node-info">
                                <strong class="dir-node-name" title="<?= $this->e($item['name']) ?>"><?= $this->e($item['name']) ?></strong>
                                <small class="muted">
                                    <?php if ($item['subfolder_count'] > 0): ?>
                                        <?= (int) $item['subfolder_count'] ?> subcarp. ·
                                    <?php endif; ?>
                                    <?= (int) $item['track_count'] ?> pistas
                                </small>
                            </span>
                        </a>
                        <div class="dir-node-actions">
                            <button type="button" class="icon-btn icon-btn-sm js-play-dir"
                                    data-dir-path="<?= $this->e($item['path']) ?>"
                                    title="Reproducir carpeta <?= $this->e($item['name']) ?>"
                                    aria-label="Reproducir carpeta <?= $this->e($item['name']) ?>">
                                <i class="fa-solid fa-play" aria-hidden="true"></i>
                            </button>
                            <button type="button" class="icon-btn icon-btn-sm js-play-next-dir"
                                    data-dir-path="<?= $this->e($item['path']) ?>"
                                    title="Reproducir carpeta a continuación"
                                    aria-label="Reproducir carpeta a continuación">
                                <i class="fa-solid fa-forward-step" aria-hidden="true"></i>
                            </button>
                            <button type="button" class="icon-btn icon-btn-sm js-enqueue-dir"
                                    data-dir-path="<?= $this->e($item['path']) ?>"
                                    title="Añadir carpeta a la cola"
                                    aria-label="Añadir carpeta a la cola">
                                <i class="fa-solid fa-plus" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <!-- Columna 2: Subdirectorios Nivel 2 y 3 -->
        <section class="card dir-col dir-col-2" aria-label="Subdirectorios">
            <div class="dir-col-head">
                <h2>
                    <i class="fa-solid fa-folder-open" aria-hidden="true"></i>
                    <span><?= $selectedDir1 !== '' ? $this->e($selectedDir1) : 'Subdirectorios' ?></span>
                </h2>
            </div>
            <div class="dir-col-body">
                <?php if ($selectedDir1 !== ''):
                    $allHref = '/biblioteca?view=' . rawurlencode($viewMode)
                        . '&dir1=' . rawurlencode($selectedDir1)
                        . ($searchQuery !== '' ? '&q=' . rawurlencode($searchQuery) : '')
                        . $filterQueryStr;
                ?>
                    <div class="dir-node selectable-item <?= $selectedDir2 === '' ? 'is-active' : '' ?>"
                         data-dir-path="<?= $this->e($selectedDir1) ?>">
                        <a href="<?= $this->e($allHref) ?>" class="dir-node-link">
                            <span class="dir-node-thumb">
                                <i class="fa-solid fa-layer-group" aria-hidden="true"></i>
                            </span>
                            <span class="dir-node-info">
                                <strong class="dir-node-name">Todo en «<?= $this->e($selectedDir1) ?>»</strong>
                                <small class="muted"><?= count($level2) ?> subcarpetas</small>
                            </span>
                        </a>
                        <div class="dir-node-actions">
                            <button type="button" class="icon-btn icon-btn-sm js-play-dir"
                                    data-dir-path="<?= $this->e($selectedDir1) ?>"
                                    title="Reproducir todo el directorio">
                                <i class="fa-solid fa-play" aria-hidden="true"></i>
                            </button>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($level2 === []): ?>
                    <div class="dir-empty-sub muted">
                        <i class="fa-solid fa-compact-disc" aria-hidden="true"></i>
                        <span>Este directorio contiene las pistas directamente en el nivel raíz.</span>
                    </div>
                <?php else: ?>
                    <?php foreach ($level2 as $sub):
                        $isSubActive = ($sub['path'] === $selectedDir2);
                        $subHref = '/biblioteca?view=' . rawurlencode($viewMode)
                            . '&dir1=' . rawurlencode($selectedDir1)
                            . '&dir2=' . rawurlencode($sub['path'])
                            . ($searchQuery !== '' ? '&q=' . rawurlencode($searchQuery) : '')
                            . $filterQueryStr;
                    ?>
                        <div class="dir-node selectable-item <?= $isSubActive ? 'is-active' : '' ?> <?= ($sub['depth'] ?? 1) > 1 ? 'dir-node-depth-2' : '' ?>"
                             data-dir-path="<?= $this->e($sub['path']) ?>">
                            <a href="<?= $this->e($subHref) ?>" class="dir-node-link">
                                <span class="dir-node-thumb">
                                    <?php if (empty($coversRestricted) && $sub['cover_url'] !== ''): ?>
                                        <img src="<?= $this->e($sub['cover_url']) ?>" alt="" loading="lazy">
                                    <?php else: ?>
                                        <i class="fa-solid fa-compact-disc" aria-hidden="true"></i>
                                    <?php endif; ?>
                                </span>
                                <span class="dir-node-info">
                                    <strong class="dir-node-name" title="<?= $this->e($sub['name']) ?>"><?= $this->e($sub['name']) ?></strong>
                                    <small class="muted"><?= (int) $sub['track_count'] ?> pistas</small>
                                </span>
                            </a>
                            <div class="dir-node-actions">
                                <button type="button" class="icon-btn icon-btn-sm js-play-dir"
                                        data-dir-path="<?= $this->e($sub['path']) ?>"
                                        title="Reproducir subdirectorio">
                                    <i class="fa-solid fa-play" aria-hidden="true"></i>
                                </button>
                                <button type="button" class="icon-btn icon-btn-sm js-play-next-dir"
                                        data-dir-path="<?= $this->e($sub['path']) ?>"
                                        title="Reproducir a continuación">
                                    <i class="fa-solid fa-forward-step" aria-hidden="true"></i>
                                </button>
                                <button type="button" class="icon-btn icon-btn-sm js-enqueue-dir"
                                        data-dir-path="<?= $this->e($sub['path']) ?>"
                                        title="Añadir a la cola">
                                    <i class="fa-solid fa-plus" aria-hidden="true"></i>
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </section>

        <!-- Columna 3: Previsualización de pistas (Visual Spotify o Técnica Cog) -->
        <section class="card dir-col dir-col-preview" aria-label="Previsualización del directorio">
            <div class="dir-col-head dir-preview-head">
                <div>
                    <h2>
                        <i class="fa-solid <?= $viewMode === 'dir_visual' ? 'fa-grip' : 'fa-table-list' ?>" aria-hidden="true"></i>
                        <span><?= $this->e($activePath !== '' ? $activePath : 'Pistas') ?> (<?= count($tracks) ?>)</span>
                    </h2>
                </div>
                <?php if ($activePath !== '' && $tracks !== []): ?>
                    <div class="dir-preview-actions">
                        <button type="button" class="btn btn-sm js-play-dir" data-dir-path="<?= $this->e($activePath) ?>">
                            <i class="fa-solid fa-play" aria-hidden="true"></i>
                            <span>Reproducir carpeta</span>
                        </button>
                        <button type="button" class="btn btn-ghost btn-sm js-play-next-dir" data-dir-path="<?= $this->e($activePath) ?>">
                            <i class="fa-solid fa-forward-step" aria-hidden="true"></i>
                            <span>A continuación</span>
                        </button>
                        <button type="button" class="btn btn-ghost btn-sm js-enqueue-dir" data-dir-path="<?= $this->e($activePath) ?>">
                            <i class="fa-solid fa-plus" aria-hidden="true"></i>
                            <span>Añadir a la cola</span>
                        </button>
                    </div>
                <?php endif; ?>
            </div>

            <div class="dir-col-body dir-preview-body">
                <?php if ($tracks === []): ?>
                    <div class="empty-state">
                        <i class="fa-solid fa-music empty-icon" aria-hidden="true"></i>
                        <p class="muted">No hay pistas en este directorio.</p>
                    </div>
                <?php elseif ($viewMode === 'dir_visual'): ?>
                    <!-- Modo Directorio Visual (Spotify) -->
                    <div class="media-grid dir-visual-grid">
                        <?php foreach ($tracks as $track): $cov = !empty($coversRestricted) ? '' : $track->coverUrl(); ?>
                            <article class="media-card track-card selectable-item" data-track-id="<?= (int) $track->id ?>">
                                <div class="media-card-cover">
                                    <?php if ($cov !== ''): ?>
                                        <img src="<?= $this->e($cov) ?>" alt="" loading="lazy">
                                    <?php else: ?>
                                        <span class="media-card-placeholder" aria-hidden="true">
                                            <i class="fa-solid fa-music"></i>
                                        </span>
                                    <?php endif; ?>
                                    <div class="card-hover-actions">
                                        <div class="card-actions-top">
                                            <button type="button" class="card-mini-btn js-play-next-track"
                                                    data-track-id="<?= (int) $track->id ?>"
                                                    title="Reproducir a continuación" aria-label="Reproducir a continuación">
                                                <i class="fa-solid fa-forward-step" aria-hidden="true"></i>
                                            </button>
                                            <button type="button" class="card-mini-btn js-enqueue-track"
                                                    data-track-id="<?= (int) $track->id ?>"
                                                    title="Añadir a la cola" aria-label="Añadir a la cola">
                                                <i class="fa-solid fa-plus" aria-hidden="true"></i>
                                            </button>
                                            <button type="button" class="card-mini-btn js-add-to-playlist"
                                                    data-track-id="<?= (int) $track->id ?>"
                                                    title="Añadir a lista de reproducción" aria-label="Añadir a lista">
                                                <i class="fa-solid fa-folder-plus" aria-hidden="true"></i>
                                            </button>
                                            <?php $isLiked = !empty($likedMap[$track->id]); ?>
                                            <button type="button" class="card-mini-btn js-toggle-like <?= $isLiked ? 'is-liked' : '' ?>"
                                                    data-track-id="<?= (int) $track->id ?>"
                                                    title="Favorito" aria-label="Favorito">
                                                <i class="<?= $isLiked ? 'fa-solid' : 'fa-regular' ?> fa-heart" aria-hidden="true"></i>
                                            </button>
                                        </div>
                                        <button type="button" class="card-play-btn card-center-play js-play-track"
                                                data-track-id="<?= (int) $track->id ?>"
                                                title="Reproducir ahora" aria-label="Reproducir <?= $this->e($track->title) ?>">
                                            <i class="fa-solid fa-play" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                </div>
                                <div class="media-card-body">
                                    <div class="media-card-title" title="<?= $this->e($track->title) ?>">
                                        <?= $track->trackNumber !== null ? (int) $track->trackNumber . '. ' : '' ?><?= $this->e($track->title) ?>
                                    </div>
                                    <div class="media-card-sub">
                                        <?php if ($track->artistId !== null): ?>
                                            <a href="/artistas/<?= (int) $track->artistId ?>" class="muted"><?= $this->e($track->artistName) ?></a>
                                        <?php else: ?>
                                            <span class="muted"><?= $this->e($track->artistName) ?></span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="media-card-meta">
                                        <span><?= $this->e($track->format) ?></span>
                                        <span><?= $this->e($track->formattedDuration()) ?></span>
                                    </div>
                                </div>
                            </article>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <!-- Modo Directorio Técnico (Cog) -->
                    <div class="table-wrap">
                        <table class="data-table tech-table">
                            <thead>
                                <tr>
                                    <th class="is-sortable col-track-num" data-sort-type="num"># <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                                    <th class="col-play-actions">Acciones</th>
                                    <th class="is-sortable" data-sort-type="text">Título <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                                    <th class="is-sortable" data-sort-type="text">Artista <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                                    <th class="is-sortable" data-sort-type="text">Álbum <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                                    <th class="is-sortable" data-sort-type="num">Año <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                                    <th class="is-sortable" data-sort-type="text">Formato <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                                    <th class="is-sortable" data-sort-type="num">Bitrate <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                                    <th class="is-sortable" data-sort-type="time">Duración <span class="sort-indicator"><i class="fa-solid fa-sort" aria-hidden="true"></i></span></th>
                                    <th>Info</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($tracks as $track): ?>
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
                                        <td class="mono muted"><?= $track->year !== null && $track->year > 0 ? (int) $track->year : '—' ?></td>
                                        <td>
                                            <span class="badge <?= $track->isLossless ? 'badge-ok' : '' ?>">
                                                <?= $this->e($track->format) ?>
                                            </span>
                                        </td>
                                        <td class="mono"><?= !empty($restrictTechnicalAudio) ? '—' : $this->e($track->formattedBitrate()) ?></td>
                                        <td class="mono"><?= $this->e($track->formattedDuration()) ?></td>
                                        <td>
                                            <button type="button" class="icon-btn icon-btn-sm js-track-info"
                                                    data-track-id="<?= (int) $track->id ?>"
                                                    title="Ficha técnica">
                                                <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </section>
    </div>
</div>

<?= $this->partial('components/track-info-modal') ?>
