<?php
/**
 * Vista de ejemplo para la página frontal / landing personalizada de Melenudos.
 * Designada desde Administración y asociada a la ruta raíz (/) y al enlace "Inicio".
 *
 * Variables disponibles: $siteName, $siteDescription, $summary, $currentUser.
 */
$isLoggedIn = !empty($currentUser);
?>
<div class="page landing-page">
    <section class="landing-hero">
        <div class="landing-brand-icon" aria-hidden="true">
            <img src="/assets/images/melenudos-icon.svg" alt="Melenudos" class="landing-brand-logo">
        </div>
        <h1 class="landing-title">
            Tu música, tus reglas. Tu servidor privado de streaming sin límites.
        </h1>
        <p class="landing-subtitle">
            <?= $this->e($siteDescription ?? 'Servidor de música personal y biblioteca multimedia privada.') ?>
        </p>

        <div class="landing-cta-group">
            <?php if ($isLoggedIn): ?>
                <a href="/dashboard" class="btn btn-lg">
                    <i class="fa-solid fa-gauge-high" aria-hidden="true"></i>
                    <span>Ir a mi Dashboard</span>
                </a>
                <a href="/biblioteca" class="btn btn-lg btn-ghost">
                    <i class="fa-solid fa-layer-group" aria-hidden="true"></i>
                    <span>Explorar biblioteca</span>
                </a>
            <?php else: ?>
                <a href="/acceso" class="btn btn-lg">
                    <i class="fa-solid fa-arrow-right-to-bracket" aria-hidden="true"></i>
                    <span>Iniciar sesión</span>
                </a>
                <a href="/registro" class="btn btn-lg btn-ghost">
                    <i class="fa-solid fa-user-plus" aria-hidden="true"></i>
                    <span>Crear cuenta</span>
                </a>
                <a href="/biblioteca" class="btn btn-lg btn-ghost">
                    <i class="fa-solid fa-headphones" aria-hidden="true"></i>
                    <span>Escuchar como invitado</span>
                </a>
            <?php endif; ?>
        </div>
    </section>

    <?php if (!empty($summary) && ($summary['tracks'] ?? 0) > 0): ?>
        <section class="landing-stats-bar" aria-label="Métricas de la biblioteca">
            <div class="landing-stat-item">
                <span class="landing-stat-num"><?= number_format((int) $summary['tracks'], 0, ',', '.') ?></span>
                <span class="landing-stat-label">Canciones</span>
            </div>
            <div class="landing-stat-item">
                <span class="landing-stat-num"><?= number_format((int) $summary['albums'], 0, ',', '.') ?></span>
                <span class="landing-stat-label">Álbumes</span>
            </div>
            <div class="landing-stat-item">
                <span class="landing-stat-num"><?= number_format((int) $summary['artists'], 0, ',', '.') ?></span>
                <span class="landing-stat-label">Artistas</span>
            </div>
            <div class="landing-stat-item">
                <span class="landing-stat-num"><?= (int) ($summary['genres'] ?? 0) ?></span>
                <span class="landing-stat-label">Géneros</span>
            </div>
        </section>
    <?php endif; ?>

    <section class="landing-features-grid" aria-label="Características destacadas">
        <article class="card card-muted landing-feature-card">
            <div class="landing-feature-icon" aria-hidden="true">
                <i class="fa-solid fa-music"></i>
            </div>
            <h2 class="landing-feature-title">Fidelidad y Sonido Original</h2>
            <p class="landing-feature-text">
                Reproducción de audio sin pérdidas (FLAC, WAV, M4A) con soporte de streaming por rangos HTTP y transcodificación bajo demanda optimizada.
            </p>
        </article>

        <article class="card card-muted landing-feature-card">
            <div class="landing-feature-icon" aria-hidden="true">
                <i class="fa-solid fa-tower-broadcast"></i>
            </div>
            <h2 class="landing-feature-title">Playflow en Tiempo Real</h2>
            <p class="landing-feature-text">
                Escucha compartida y sincronizada entre dispositivos con tecnología Server-Sent Events (SSE), corrección suave de deriva y chat de sala en directo.
            </p>
        </article>

        <article class="card card-muted landing-feature-card">
            <div class="landing-feature-icon" aria-hidden="true">
                <i class="fa-solid fa-shield-halved"></i>
            </div>
            <h2 class="landing-feature-title">Privacidad y Control Total</h2>
            <p class="landing-feature-text">
                Toda la biblioteca y tus datos se ejecutan en tu propio servidor. Sin algoritmos comerciales, sin rastreadores y sin cuotas mensuales.
            </p>
        </article>

        <article class="card card-muted landing-feature-card">
            <div class="landing-feature-icon" aria-hidden="true">
                <i class="fa-solid fa-sliders"></i>
            </div>
            <h2 class="landing-feature-title">Doble Experiencia Visual</h2>
            <p class="landing-feature-text">
                Disfruta de la comodidad de la interfaz visual moderna tipo Spotify o de la precisión técnica de la tabla Cog con más de 20 columnas configurables.
            </p>
        </article>
    </section>
</div>
