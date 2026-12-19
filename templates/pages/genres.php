<?php
/**
 * Clasificación por géneros (`/generos`).
 * Variables: $genres (list<\App\Models\Genre>).
 */
?>
<div class="page">
    <header class="page-header">
        <h1>Géneros musicales (<?= count($genres) ?>)</h1>
        <p class="lead">Clasificación automática extraída de las etiquetas ID3/Vorbis de tus pistas.</p>
    </header>

    <?php if ($genres === []): ?>
        <div class="card card-muted empty-state">
            <i class="fa-solid fa-guitar empty-icon" aria-hidden="true"></i>
            <h2>Sin géneros registrados</h2>
            <p class="muted">Escanea tu biblioteca musical para clasificar automáticamente los géneros.</p>
        </div>
    <?php else: ?>
        <div class="genre-grid">
            <?php foreach ($genres as $genre): ?>
                <a href="/biblioteca?view=visual&genre=<?= $this->e(rawurlencode($genre->slug)) ?>" class="genre-card card">
                    <div class="genre-card-icon">
                        <i class="fa-solid fa-guitar" aria-hidden="true"></i>
                    </div>
                    <div class="genre-card-body">
                        <div class="genre-card-name"><?= $this->e($genre->name) ?></div>
                        <div class="muted"><?= number_format($genre->trackCount, 0, ',', '.') ?> pistas</div>
                    </div>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>
