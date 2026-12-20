<?php
/**
 * Layout principal. Variables: $content (HTML de la página), $fullTitle, $appName,
 * $navigation, $currentPath, $csrf, $userPreferences, $siteLogoUrl.
 *
 * El reproductor (#player-bar) y la barra lateral viven FUERA de #app-content:
 * la navegación interna solo sustituye #app-content, así que el audio no se interrumpe.
 */
$userPrefs = $userPreferences ?? new \App\Models\UserPreferences(0);
$fontClass = 'font-scale-' . ($effectiveFontScale ?? $userPrefs->fontScale);
$accentClass = 'accent-' . ($effectiveAccentColor ?? $userPrefs->accentColor);
$paginationMode = $effectivePaginationMode ?? $userPrefs->paginationMode;
$siteDesc = $siteDescription ?? 'Servidor de música personal y biblioteca multimedia privada.';
$bodyClasses = [];
if (!empty($playbackRestricted)) {
    $bodyClasses[] = 'is-playback-restricted';
}
if (!empty($playlistsRestricted)) {
    $bodyClasses[] = 'is-playlists-restricted';
}
if (!empty($infoRestricted)) {
    $bodyClasses[] = 'is-info-restricted';
}
if ($currentUser === null) {
    $bodyClasses[] = 'is-guest';
}
?>
<!DOCTYPE html>
<html lang="es" class="theme-dark <?= $this->e($fontClass) ?> <?= $this->e($accentClass) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="color-scheme" content="dark">
    <meta name="theme-color" content="#ff5000">
    <meta name="description" content="<?= $this->e($siteDesc) ?>">
    <?php if (!empty($siteFaviconUrl)): ?>
        <link rel="icon" href="<?= $this->e($siteFaviconUrl) ?>">
    <?php else: ?>
        <link rel="icon" type="image/svg+xml" href="/assets/images/melenudos-icon.svg">
        <link rel="icon" type="image/png" sizes="32x32" href="/assets/images/favicon-32x32.png">
        <link rel="icon" type="image/png" sizes="16x16" href="/assets/images/favicon-16x16.png">
        <link rel="shortcut icon" href="/favicon.ico">
    <?php endif; ?>
    <link rel="apple-touch-icon" sizes="180x180" href="/assets/images/apple-touch-icon.png">
    <link rel="manifest" href="/site.webmanifest">
    <meta name="msapplication-TileColor" content="#ff5000">
    <meta name="msapplication-TileImage" content="/assets/images/mstile-150x150.png">
    <?php if ($csrf->available()): /* solo con sesión: los visitantes anónimos no generan ficheros de sesión */ ?>
    <meta name="csrf-token" content="<?= $this->e($csrf->token()) ?>">
    <?php endif; ?>
    <title><?= $this->e($fullTitle) ?></title>

    <link rel="stylesheet"
          href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css"
          integrity="sha512-Evv84Mr4kqVGRNSgIGL/F/aIDqQb7xQ2vcrdIwxfjThSH8CSR7PBEakCr51Ck+w+/U6swU2Im1vVX0SVk9ABhg=="
          crossorigin="anonymous" referrerpolicy="no-referrer">
    <link rel="stylesheet" href="<?= $this->e(asset('css/app.css')) ?>">
    <link rel="stylesheet" href="<?= $this->e(asset('css/library.css')) ?>">
    <link rel="stylesheet" href="<?= $this->e(asset('css/player.css')) ?>">
    <link rel="stylesheet" href="<?= $this->e(asset('css/responsive.css')) ?>">
</head>
<body class="<?= $this->e(implode(' ', $bodyClasses)) ?>"
      data-pagination-mode="<?= $this->e($paginationMode) ?>"
      data-user-id="<?= isset($currentUser) && $currentUser !== null ? (int) $currentUser->id : 0 ?>"
      data-playback-restricted="<?= !empty($playbackRestricted) ? '1' : '0' ?>"
      data-covers-restricted="<?= !empty($coversRestricted) ? '1' : '0' ?>"
      data-playlists-restricted="<?= !empty($playlistsRestricted) ? '1' : '0' ?>"
      data-info-restricted="<?= !empty($infoRestricted) ? '1' : '0' ?>"
      data-default-quality="<?= (int) $userPrefs->defaultQuality ?>"
      data-default-volume="<?= (int) $userPrefs->volume ?>"
      data-default-crossfade="<?= (int) $userPrefs->crossfadeSec ?>"
      data-default-shuffle="<?= $userPrefs->shuffle ? '1' : '0' ?>"
      data-default-repeat="<?= $this->e($userPrefs->repeatMode) ?>"
      data-user-likes="<?= $this->e(json_encode(array_keys(array_filter($likedMap ?? [])))) ?>"
      data-user-ratings="<?= $this->e(json_encode(!empty($userRatingsMap) ? $userRatingsMap : (object) [])) ?>">
<a class="skip-link" href="#app-content">Saltar al contenido</a>

<div class="app-shell">
    <?= $this->partial('components/sidebar', [
        'appName' => $appName,
        'siteLogoUrl' => $siteLogoUrl ?? '',
        'navigation' => $navigation,
        'currentPath' => $currentPath,
        'currentUser' => $currentUser ?? null,
    ]) ?>
    <div class="sidebar-backdrop" id="sidebar-backdrop" hidden></div>

    <div class="app-main">
        <?= $this->partial('components/topbar', [
            'currentUser' => $currentUser ?? null,
            'csrf' => $csrf,
        ]) ?>
        <main id="app-content" class="app-content" tabindex="-1"><?= $content ?></main>
    </div>
</div>

<!-- Lazo SVG para selección múltiple con el ratón (compatible 100% con CSP estricto) -->
<svg id="selection-lasso-svg" class="selection-lasso-svg" aria-hidden="true" hidden>
    <rect id="selection-lasso-rect" class="selection-lasso-rect" x="0" y="0" width="0" height="0"></rect>
</svg>

<!-- Barra flotante de acciones para selección múltiple -->
<div class="selection-action-bar" id="selection-action-bar" role="region" aria-label="Acciones de selección múltiple" hidden>
    <span class="selection-count" id="selection-count">0 seleccionados</span>
    <div class="selection-actions">
        <button type="button" class="btn btn-sm" id="selection-play-now">
            <i class="fa-solid fa-play" aria-hidden="true"></i>
            <span>Reproducir ahora</span>
        </button>
        <button type="button" class="btn btn-ghost btn-sm" id="selection-play-next">
            <i class="fa-solid fa-forward-step" aria-hidden="true"></i>
            <span>Reproducir a continuación</span>
        </button>
        <button type="button" class="btn btn-ghost btn-sm" id="selection-enqueue">
            <i class="fa-solid fa-plus" aria-hidden="true"></i>
            <span>Añadir a la cola</span>
        </button>
        <button type="button" class="btn btn-ghost btn-sm" id="selection-add-playlist">
            <i class="fa-solid fa-folder-plus" aria-hidden="true"></i>
            <span>Añadir a lista</span>
        </button>
        <button type="button" class="icon-btn" id="selection-clear" title="Deseleccionar todo" aria-label="Deseleccionar todo">
            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
        </button>
    </div>
</div>

<!-- Modal para añadir canciones a lista de reproducción existente o nueva -->
<div class="modal-backdrop" id="add-to-playlist-modal" role="dialog" aria-modal="true" aria-labelledby="add-to-playlist-title" hidden>
    <div class="modal-dialog">
        <header class="modal-head">
            <h3 id="add-to-playlist-title"><i class="fa-solid fa-folder-plus" aria-hidden="true"></i> Añadir a lista de reproducción</h3>
            <button type="button" class="icon-btn js-close-playlist-modal" aria-label="Cerrar ventana">
                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
            </button>
        </header>
        <div class="modal-body">
            <div id="playlist-modal-choices">
                <div class="playlist-modal-save-queue-wrap" id="modal-queue-action-box">
                    <button type="button" class="btn btn-ghost btn-sm js-modal-save-current-queue">
                        <i class="fa-solid fa-list-ol" aria-hidden="true"></i>
                        <span id="modal-save-queue-label">Guardar cola en reproducción como lista</span>
                    </button>
                </div>
                <hr class="card-divider">
                <p class="muted field-hint">Selecciona una de tus listas de reproducción o crea una nueva:</p>
                <div class="playlist-modal-list" id="playlist-modal-user-lists">
                    <!-- Rellenado dinámicamente con las listas del usuario -->
                </div>
            </div>

            <hr class="card-divider">

            <form id="playlist-modal-new-form" class="form-stack">
                <label for="pl-modal-new-name">O crear una nueva lista y añadir:</label>
                <div class="inline-controls">
                    <input type="text" id="pl-modal-new-name" placeholder="Nombre de la nueva lista…" maxlength="140" required>
                    <button type="submit" class="btn btn-sm">
                        <i class="fa-solid fa-plus" aria-hidden="true"></i>
                        <span>Crear y añadir</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<div class="toast-area" id="toast-area" role="status" aria-live="polite"></div>

<?= $this->partial('components/player-bar', []) ?>

<script src="<?= $this->e(asset('js/vendor/jquery-3.7.1.min.js')) ?>"></script>
<script src="<?= $this->e(asset('js/utils.js')) ?>"></script>
<script src="<?= $this->e(asset('js/router.js')) ?>"></script>
<script src="<?= $this->e(asset('js/player.js')) ?>"></script>
<script src="<?= $this->e(asset('js/library.js')) ?>"></script>
<script src="<?= $this->e(asset('js/playflow.js')) ?>"></script>
<script src="<?= $this->e(asset('js/app.js')) ?>"></script>
</body>
</html>
