<?php
/**
 * Listado de artistas (`/artistas`).
 * Variables: $artists (list<Artist>), $totalArtists, $page, $totalPages, $searchQuery, $country, $sort, $dir, $facets.
 */
?>
<div class="page">
    <header class="page-header">
        <h1>Artistas (<?= number_format($totalArtists, 0, ',', '.') ?>)</h1>
        <p class="lead">Intérpretes y bandas presentes en tu biblioteca musical.</p>
    </header>

    <div class="card tech-toolbar">
        <form method="get" action="/artistas" class="tech-toolbar-top js-get-filter-form">
            <div class="tech-search-box">
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input type="search" name="q" value="<?= $this->e($searchQuery) ?>"
                       placeholder="Buscar artista…">
            </div>

            <div class="tech-toolbar-actions">
                <select name="country" class="js-auto-filter" aria-label="Filtrar por país">
                    <option value="">Todos los países</option>
                    <?php foreach ($facets['countries'] as $ctry): ?>
                        <option value="<?= $this->e($ctry) ?>" <?= $country === $ctry ? 'selected' : '' ?>>
                            <?= $this->e($ctry) ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select name="sort" class="js-auto-filter" aria-label="Ordenar por">
                    <option value="sort_name" <?= $sort === 'sort_name' ? 'selected' : '' ?>>Nombre</option>
                    <option value="albums" <?= $sort === 'albums' ? 'selected' : '' ?>>Nº álbumes</option>
                    <option value="tracks" <?= $sort === 'tracks' ? 'selected' : '' ?>>Nº pistas</option>
                </select>

                <select name="dir" class="js-auto-filter" aria-label="Dirección de orden">
                    <option value="asc" <?= $dir === 'asc' ? 'selected' : '' ?>>Ascendente</option>
                    <option value="desc" <?= $dir === 'desc' ? 'selected' : '' ?>>Descendente</option>
                </select>

                <button type="submit" class="btn btn-sm">Filtrar</button>
            </div>
        </form>
    </div>

    <?php if ($artists === []):
        $hasActiveArtistFilters = !empty($searchQuery) || !empty($country) || !empty($genre);
    ?>
        <div class="card card-muted empty-state">
            <i class="fa-solid fa-microphone-lines empty-icon" aria-hidden="true"></i>
            <h2><?= $hasActiveArtistFilters ? 'No se encontraron artistas que coincidan con los filtros' : 'No hay artistas disponibles en la biblioteca' ?></h2>
            <p class="muted">
                <?= $hasActiveArtistFilters
                    ? 'Prueba con otra búsqueda o restablece los filtros.'
                    : 'La biblioteca musical no contiene artistas activos. Añade archivos a tu carpeta musical y ejecuta el escáner.' ?>
            </p>
            <?php if (!$hasActiveArtistFilters): ?>
                <div class="form-actions">
                    <a href="/admin" class="btn btn-sm">
                        <i class="fa-solid fa-rotate" aria-hidden="true"></i>
                        <span>Ir al escáner en Administración</span>
                    </a>
                </div>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="media-grid">
            <?php foreach ($artists as $artist): ?>
                <?= $this->partial('components/artist-card', ['artist' => $artist]) ?>
            <?php endforeach; ?>
        </div>

        <?= $this->partial('components/pagination', [
            'page' => $page,
            'totalPages' => $totalPages,
            'basePath' => '/artistas',
            'queryParams' => [
                'q' => $searchQuery,
                'country' => $country,
                'sort' => $sort,
                'dir' => $dir,
            ],
        ]) ?>
    <?php endif; ?>
</div>
