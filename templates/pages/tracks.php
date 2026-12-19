<?php
/**
 * Vista técnica completa de canciones (`/canciones`).
 * Variables: $tracks, $totalTracks, $page, $totalPages, $filters, $sort, $dir,
 *            $facets, $genres, $columnDefs, $visibleColumns, $summary.
 */
use App\Helpers\FormatHelper;
?>
<div class="page">
    <header class="page-header page-header-split">
        <div>
            <h1>Canciones</h1>
            <p class="lead">
                Clasificación técnica (estilo Cog) sobre <?= number_format($summary['tracks'], 0, ',', '.') ?> pistas
                (<?= $this->e(FormatHelper::humanDuration($summary['total_duration'])) ?> · <?= $this->e(FormatHelper::fileSize($summary['total_size'])) ?>).
            </p>
        </div>
        <div class="view-switcher">
            <a href="/biblioteca?view=visual" class="btn btn-ghost">
                <i class="fa-solid fa-grip" aria-hidden="true"></i>
                <span>Vista Visual</span>
            </a>
        </div>
    </header>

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
        'baseActionPath' => '/canciones',
    ]) ?>
</div>
