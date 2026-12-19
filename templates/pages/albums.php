<?php
/**
 * Listado de álbumes (`/albumes`).
 * Variables: $albums (list<Album>), $totalAlbums, $page, $totalPages, $filters, $sort, $dir, $facets.
 */
?>
<div class="page">
    <header class="page-header">
        <h1>Álbumes (<?= number_format($totalAlbums, 0, ',', '.') ?>)</h1>
        <p class="lead">Explora los discos de tu colección ordenados por año, título, artista o incorporación.</p>
    </header>

    <div class="card tech-toolbar">
        <form method="get" action="/albumes" class="tech-toolbar-top js-get-filter-form">
            <div class="tech-search-box">
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input type="search" name="q" value="<?= $this->e((string) ($filters['q'] ?? '')) ?>"
                       placeholder="Buscar álbum o artista…">
            </div>

            <div class="tech-toolbar-actions">
                <select name="year" class="js-auto-filter" aria-label="Filtrar por año">
                    <option value="">Todos los años</option>
                    <?php foreach ($facets['years'] as $yr): ?>
                        <option value="<?= (int) $yr ?>" <?= (string) ($filters['year'] ?? '') === (string) $yr ? 'selected' : '' ?>>
                            <?= (int) $yr ?>
                        </option>
                    <?php endforeach; ?>
                </select>

                <select name="sort" class="js-auto-filter" aria-label="Ordenar por">
                    <option value="recent" <?= $sort === 'recent' ? 'selected' : '' ?>>Recientes</option>
                    <option value="title" <?= $sort === 'title' ? 'selected' : '' ?>>Título</option>
                    <option value="artist" <?= $sort === 'artist' ? 'selected' : '' ?>>Artista</option>
                    <option value="year" <?= $sort === 'year' ? 'selected' : '' ?>>Año</option>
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

    <?php if ($albums === []):
        $hasActiveFilters = !empty($filters['q']) || !empty($filters['artist_id']) || !empty($filters['year']) || !empty($filters['country']) || !empty($filters['genre']);
    ?>
        <div class="card card-muted empty-state">
            <i class="fa-solid fa-record-vinyl empty-icon" aria-hidden="true"></i>
            <h2><?= $hasActiveFilters ? 'No hay álbumes que coincidan con los filtros' : 'No hay álbumes disponibles en la biblioteca' ?></h2>
            <p class="muted">
                <?= $hasActiveFilters
                    ? 'Prueba con otra búsqueda o restablece los filtros de búsqueda.'
                    : 'La biblioteca musical no contiene álbumes activos. Añade archivos a tu carpeta musical y ejecuta el escáner.' ?>
            </p>
            <?php if (!$hasActiveFilters): ?>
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
            <?php foreach ($albums as $album): ?>
                <?= $this->partial('components/album-card', ['album' => $album]) ?>
            <?php endforeach; ?>
        </div>

        <?= $this->partial('components/pagination', [
            'page' => $page,
            'totalPages' => $totalPages,
            'basePath' => '/albumes',
            'queryParams' => array_merge($filters, ['sort' => $sort, 'dir' => $dir]),
        ]) ?>
    <?php endif; ?>
</div>
