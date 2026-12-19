<?php
/**
 * Modal de inspección técnica de metadatos y señal de audio (estilo Cog).
 * Se rellena vía AJAX (`GET /api/canciones/{id}`) desde `public/assets/js/library.js`.
 */
?>
<div class="modal-backdrop" id="track-info-modal" role="dialog" aria-modal="true" aria-labelledby="track-info-title" hidden>
    <div class="modal-dialog">
        <header class="modal-head">
            <div class="modal-head-main">
                <span class="badge" id="ti-format-badge">AUDIO</span>
                <h2 id="track-info-title">Ficha técnica de pista</h2>
            </div>
            <button type="button" class="icon-btn js-close-track-modal" aria-label="Cerrar ventana">
                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
            </button>
        </header>

        <div class="modal-body">
            <div class="ti-hero">
                <div class="ti-cover" id="ti-cover-box">
                    <i class="fa-solid fa-compact-disc" aria-hidden="true"></i>
                </div>
                <div class="ti-summary">
                    <div class="ti-track-title" id="ti-title">—</div>
                    <div class="ti-track-artist" id="ti-artist">—</div>
                    <div class="ti-track-album muted" id="ti-album">—</div>
                </div>
            </div>

            <div class="ti-grid">
                <div class="ti-item">
                    <span class="ti-label">Artista del álbum</span>
                    <span class="ti-value" id="ti-album-artist">—</span>
                </div>
                <div class="ti-item">
                    <span class="ti-label">Género</span>
                    <span class="ti-value" id="ti-genre">—</span>
                </div>
                <div class="ti-item">
                    <span class="ti-label">Año / País</span>
                    <span class="ti-value" id="ti-year-country">—</span>
                </div>
                <div class="ti-item">
                    <span class="ti-label">Pista / Disco</span>
                    <span class="ti-value" id="ti-track-disc">—</span>
                </div>
                <div class="ti-item">
                    <span class="ti-label">Duración</span>
                    <span class="ti-value mono" id="ti-duration">—</span>
                </div>
                <div class="ti-item">
                    <span class="ti-label">Contenedor / Codec</span>
                    <span class="ti-value mono" id="ti-format-codec">—</span>
                </div>
                <div class="ti-item">
                    <span class="ti-label">Bitrate</span>
                    <span class="ti-value mono" id="ti-bitrate">—</span>
                </div>
                <div class="ti-item">
                    <span class="ti-label">Frecuencia de muestreo</span>
                    <span class="ti-value mono" id="ti-sample-rate">—</span>
                </div>
                <div class="ti-item">
                    <span class="ti-label">Profundidad de bits</span>
                    <span class="ti-value mono" id="ti-bit-depth">—</span>
                </div>
                <div class="ti-item">
                    <span class="ti-label">Canales</span>
                    <span class="ti-value" id="ti-channels">—</span>
                </div>
                <div class="ti-item">
                    <span class="ti-label">Tamaño de archivo</span>
                    <span class="ti-value mono" id="ti-file-size">—</span>
                </div>
                <div class="ti-item">
                    <span class="ti-label">Incorporada</span>
                    <span class="ti-value mono" id="ti-created-at">—</span>
                </div>
                <div class="ti-item">
                    <span class="ti-label">Reproducciones / Valoración</span>
                    <span class="ti-value mono" id="ti-stats">—</span>
                </div>
                <div class="ti-item">
                    <span class="ti-label">Portada incrustada</span>
                    <span class="ti-value" id="ti-embedded-cover">—</span>
                </div>
                <div class="ti-item ti-item-wide">
                    <span class="ti-label">Ruta física en servidor</span>
                    <code class="ti-code" id="ti-file-path">—</code>
                </div>
                <div class="ti-item ti-item-wide">
                    <span class="ti-label">Huella SHA-256 parcial</span>
                    <code class="ti-code" id="ti-file-hash">—</code>
                </div>
            </div>
        </div>
    </div>
</div>
