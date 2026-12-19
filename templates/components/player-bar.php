<?php
/**
 * Reproductor persistente HTML5 Audio y panel desplegable de cola independiente (Fase 4 · Módulo 4).
 * Los id son el contrato con `public/assets/js/player.js`.
 */
?>
<!-- Cajón desplegable de la cola de reproducción -->
<aside class="player-queue-drawer" id="player-queue-drawer" aria-label="Cola de reproducción" hidden>
    <div class="queue-drawer-head" id="queue-drawer-drag-handle">
        <div class="queue-drawer-title-group">
            <i class="fa-solid fa-grip-lines-vertical queue-drag-indicator" title="Arrastra para mover el panel"></i>
            <strong>Cola de reproducción</strong>
            <small class="muted" id="queue-drawer-count">(0 pistas)</small>
        </div>
        <div class="queue-drawer-actions">
            <button type="button" class="icon-btn icon-btn-sm" id="queue-detach-btn" title="Abrir cola en una ventana/pestaña nueva independiente" aria-label="Abrir en ventana nueva">
                <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>
            </button>
            <button type="button" class="icon-btn icon-btn-sm" id="queue-expand-btn" title="Maximizar / Restaurar panel" aria-label="Maximizar o restaurar panel">
                <i class="fa-solid fa-up-right-and-down-left-from-center" id="queue-expand-icon" aria-hidden="true"></i>
            </button>
            <button type="button" class="btn btn-ghost btn-sm js-save-queue-as-playlist" id="queue-save-playlist-btn" title="Guardar toda la cola actual como una lista de reproducción">
                <i class="fa-solid fa-folder-plus" aria-hidden="true"></i>
                <span>Guardar lista</span>
            </button>
            <button type="button" class="btn btn-ghost btn-sm js-playflow-add-queue" id="queue-playflow-btn" title="Añadir toda la cola actual a Playflow">
                <i class="fa-solid fa-tower-broadcast" aria-hidden="true"></i>
                <span>Playflow</span>
            </button>
            <button type="button" class="btn btn-ghost btn-sm" id="queue-clear-btn" title="Vaciar toda la cola">
                <i class="fa-solid fa-trash-can" aria-hidden="true"></i>
                <span>Vaciar</span>
            </button>
            <button type="button" class="icon-btn" id="queue-close-btn" title="Cerrar cola" aria-label="Cerrar cola">
                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
            </button>
        </div>
    </div>
    <div class="queue-drawer-body" id="queue-drawer-list">
        <div class="queue-empty muted">La cola está vacía. Añade canciones, álbumes o carpetas para reproducir.</div>
    </div>
</aside>

<?php
$isPlayRestricted = !empty($playbackRestricted);
$disabledAttr = $isPlayRestricted ? 'disabled' : '';
?>
<footer class="player-bar <?= $isPlayRestricted ? 'is-disabled' : '' ?>" id="player-bar" aria-label="Reproductor">
    <audio id="player-audio" preload="metadata"></audio>

    <div class="player-track">
        <div class="player-cover" id="player-cover" aria-hidden="true">
            <i class="fa-solid fa-music" id="player-cover-icon"></i>
            <img src="" alt="" id="player-cover-img" hidden>
        </div>
        <div class="player-meta">
            <div class="player-title" id="player-title"><?= $isPlayRestricted ? 'Reproducción restringida' : 'Nada en reproducción' ?></div>
            <div class="player-artist" id="player-artist"><?= $isPlayRestricted ? 'Inicia sesión para escuchar música' : 'Elige una canción para empezar' ?></div>
            <div class="player-signal" id="player-signal-container">
                <span class="badge player-signal-badge badge-format" id="player-signal-format" hidden></span>
                <span class="badge player-signal-badge badge-samplerate" id="player-signal-samplerate" hidden></span>
                <span class="badge player-signal-badge badge-bitrate" id="player-signal-bitrate" hidden></span>
            </div>
        </div>
        <div class="player-track-actions">
            <button type="button" class="icon-btn icon-btn-sm js-like-current-track" id="player-like-btn" title="Añadir a Favoritos" aria-label="Favorito" hidden <?= $disabledAttr ?>>
                <i class="fa-regular fa-heart" id="player-like-icon" aria-hidden="true"></i>
            </button>
            <button type="button" class="icon-btn icon-btn-sm js-add-current-to-playlist" id="player-playlist-btn" title="Añadir a lista de reproducción" aria-label="Añadir a lista" hidden <?= $disabledAttr ?>>
                <i class="fa-solid fa-folder-plus" aria-hidden="true"></i>
            </button>
        </div>
    </div>

    <div class="player-center">
        <div class="player-controls">
            <button type="button" class="icon-btn" id="player-shuffle" title="Reordenar aleatoriamente y reproducir" aria-label="Aleatorio" aria-pressed="false" <?= $disabledAttr ?>>
                <i class="fa-solid fa-dice" aria-hidden="true"></i>
            </button>
            <button type="button" class="icon-btn" id="player-prev" title="Anterior" aria-label="Anterior" <?= $disabledAttr ?>>
                <i class="fa-solid fa-backward-step" aria-hidden="true"></i>
            </button>
            <button type="button" class="icon-btn play-btn" id="player-toggle" title="Reproducir / Pausar (Espacio)" aria-label="Reproducir" <?= $disabledAttr ?>>
                <i class="fa-solid fa-play" id="player-toggle-icon" aria-hidden="true"></i>
            </button>
            <button type="button" class="icon-btn" id="player-next" title="Siguiente" aria-label="Siguiente" <?= $disabledAttr ?>>
                <i class="fa-solid fa-forward-step" aria-hidden="true"></i>
            </button>
            <button type="button" class="icon-btn" id="player-repeat" title="Modo de repetición: desactivado" aria-label="Repetir" data-repeat="off" <?= $disabledAttr ?>>
                <i class="fa-solid fa-repeat" id="player-repeat-icon" aria-hidden="true"></i>
                <span class="repeat-one-badge" id="player-repeat-badge" hidden>1</span>
            </button>
        </div>
        <div class="player-progress">
            <span class="time" id="player-time-current">0:00</span>
            <input type="range" id="player-seek" min="0" max="1000" value="0" aria-label="Posición" <?= $disabledAttr ?>>
            <span class="time" id="player-time-total">0:00</span>
        </div>
    </div>

    <div class="player-extra">
        <?php if ($enableRatings ?? true): ?>
            <div class="player-rating-stars js-star-rating" id="player-star-rating" data-track-id="0" data-current-rating="0" title="Valorar canción en reproducción" hidden>
                <?php for ($s = 1; $s <= 5; $s++): ?>
                    <button type="button" class="star-btn js-rate-star" data-rating="<?= $s ?>" aria-label="<?= $s ?> estrellas">
                        <i class="fa-regular fa-star" aria-hidden="true"></i>
                    </button>
                <?php endfor; ?>
            </div>
        <?php endif; ?>
        <select id="player-quality" class="player-quality-select" title="Calidad de streaming / transcodificación" aria-label="Calidad de streaming" <?= $disabledAttr ?>>
            <option value="0">Original</option>
            <option value="320">320k</option>
            <option value="256">256k</option>
            <option value="192">192k</option>
            <option value="128">128k</option>
        </select>
        <button type="button" class="icon-btn" id="player-playflow" title="Playflow: Escucha compartida en vivo" aria-label="Playflow">
            <i class="fa-solid fa-tower-broadcast" aria-hidden="true"></i>
        </button>
        <button type="button" class="icon-btn" id="player-queue" title="Cola de reproducción" aria-label="Cola de reproducción" aria-expanded="false" <?= $disabledAttr ?>>
            <i class="fa-solid fa-list-ol" aria-hidden="true"></i>
            <span class="queue-badge" id="player-queue-badge" hidden>0</span>
        </button>
        <button type="button" class="icon-btn" id="player-mute" title="Silenciar / Activar sonido" aria-label="Silenciar" <?= $disabledAttr ?>>
            <i class="fa-solid fa-volume-high" id="player-mute-icon" aria-hidden="true"></i>
        </button>
        <input type="range" id="player-volume" min="0" max="100" value="80" aria-label="Volumen" <?= $disabledAttr ?>>
    </div>
</footer>
