<?php
/**
 * Inicio (`/`).
 * Variables: $health, $summary, $recentAlbums, $recentTracks.
 */
use App\Helpers\FormatHelper;

$labels = [
    'database' => ['Base de datos', 'fa-database'],
    'storage' => ['Almacenamiento', 'fa-hard-drive'],
    'library' => ['Carpeta de música', 'fa-folder-open'],
    'ffmpeg' => ['FFmpeg', 'fa-wave-square'],
];
$statusText = ['ok' => 'Todo en orden', 'degraded' => 'Funciona con avisos', 'down' => 'Sin base de datos'];
?>
<section class="page page-home">
    <header class="page-header page-header-split">
        <div>
            <h1>Bienvenido a <?= $this->e($appName) ?></h1>
            <p class="lead">Tu música, en tu casa. Biblioteca centralizada, vista visual y técnica (Cog) sin intermediarios.</p>
        </div>
        <div class="view-switcher">
            <a href="/biblioteca?view=visual" class="btn">
                <i class="fa-solid fa-compact-disc" aria-hidden="true"></i>
                <span>Abrir biblioteca</span>
            </a>
            <a href="/canciones" class="btn btn-ghost">
                <i class="fa-solid fa-table-list" aria-hidden="true"></i>
                <span>Tabla técnica</span>
            </a>
        </div>
    </header>

    <?php if (!empty($summary['tracks'])): ?>
        <div class="kpi-grid">
            <a href="/canciones" class="kpi-card card">
                <span class="kpi-value"><?= number_format($summary['tracks'], 0, ',', '.') ?></span>
                <span class="kpi-label">Pistas indexadas</span>
            </a>
            <a href="/albumes" class="kpi-card card">
                <span class="kpi-value"><?= number_format($summary['albums'], 0, ',', '.') ?></span>
                <span class="kpi-label">Álbumes</span>
            </a>
            <a href="/artistas" class="kpi-card card">
                <span class="kpi-value"><?= number_format($summary['artists'], 0, ',', '.') ?></span>
                <span class="kpi-label">Artistas</span>
            </a>
            <a href="/generos" class="kpi-card card">
                <span class="kpi-value"><?= number_format($summary['genres'], 0, ',', '.') ?></span>
                <span class="kpi-label">Géneros · <?= $this->e(FormatHelper::humanDuration($summary['total_duration'])) ?></span>
            </a>
        </div>

        <?php if (!empty($recentAlbums)): ?>
            <section class="lib-block collapsable-section" data-section-id="home_recent_albums">
                <div class="lib-block-head">
                    <h2>Últimos álbumes añadidos</h2>
                    <div class="inline-controls">
                        <button type="button" class="btn btn-ghost btn-sm js-toggle-section-visibility"
                                data-section-id="home_recent_albums"
                                aria-expanded="true"
                                title="Ocultar o mostrar esta sección">
                            <i class="fa-solid fa-eye-slash" aria-hidden="true"></i>
                            <span class="toggle-text">Ocultar</span>
                        </button>
                        <a href="/albumes" class="btn btn-ghost btn-sm">Ver todos</a>
                    </div>
                </div>
                <div class="section-collapsible-content">
                    <div class="media-grid">
                        <?php foreach ($recentAlbums as $album): ?>
                            <?= $this->partial('components/album-card', ['album' => $album]) ?>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>
        <?php endif; ?>

        <?php if (!empty($recentArtists)): ?>
            <section class="lib-block collapsable-section" data-section-id="home_recent_artists">
                <div class="lib-block-head">
                    <h2>Últimos artistas añadidos</h2>
                    <div class="inline-controls">
                        <button type="button" class="btn btn-ghost btn-sm js-toggle-section-visibility"
                                data-section-id="home_recent_artists"
                                aria-expanded="true"
                                title="Ocultar o mostrar esta sección">
                            <i class="fa-solid fa-eye-slash" aria-hidden="true"></i>
                            <span class="toggle-text">Ocultar</span>
                        </button>
                        <a href="/artistas" class="btn btn-ghost btn-sm">Ver todos</a>
                    </div>
                </div>
                <div class="section-collapsible-content">
                    <div class="media-grid">
                        <?php foreach ($recentArtists as $artist): ?>
                            <?= $this->partial('components/artist-card', ['artist' => $artist]) ?>
                        <?php endforeach; ?>
                    </div>
                </div>
            </section>
        <?php endif; ?>
    <?php endif; ?>

    <div class="card">
        <div class="card-head">
            <h2>Estado del sistema</h2>
            <span class="badge badge-<?= $this->e($health['status']) ?>"><?= $this->e($statusText[$health['status']] ?? $health['status']) ?></span>
        </div>
        <ul class="status-grid">
            <?php foreach ($labels as $key => [$label, $icon]): $ok = $health['checks'][$key] ?? false; ?>
                <li class="status-item <?= $ok ? 'is-ok' : 'is-bad' ?>">
                    <i class="fa-solid <?= $this->e($icon) ?>" aria-hidden="true"></i>
                    <span><?= $this->e($label) ?></span>
                    <i class="fa-solid <?= $ok ? 'fa-circle-check' : 'fa-circle-xmark' ?> status-mark" aria-hidden="true"></i>
                    <span class="sr-only"><?= $ok ? 'correcto' : 'con problemas' ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
</section>
