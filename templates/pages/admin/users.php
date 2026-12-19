<?php
/**
 * Panel de administración: ajustes globales, biblioteca musical y escáner,
 * alta de cuentas y gestión de usuarios.
 *
 * Variables:
 * - $users (list<User>), $siteName (string), $registrationEnabled (bool),
 * - $mailTransport (string), $hasSmtpCredentials (bool),
 * - $libraryRoots (list<\App\Models\LibraryRoot>), $latestScanJob (?\App\Models\ScanJob),
 * - $isScanRunning (bool), $scanErrors (list<array>), $librarySummary (array),
 * - $errorMessage (?string), $errors (array), $currentUser (?User), $csrf (Csrf).
 */
use App\Helpers\FormatHelper;
$csrfToken = $csrf->token();
?>
<div class="page">
    <header class="page-header">
        <h1>Administración</h1>
        <p class="lead">Gestión de biblioteca musical, escáner, cuentas, roles y ajustes globales del servidor.</p>
    </header>

    <?php if (!empty($errorMessage)): ?>
        <div class="alert alert-error" role="alert">
            <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
            <span><?= $this->e($errorMessage) ?></span>
        </div>
    <?php endif; ?>

    <!-- Biblioteca musical y escáner -->
    <div class="grid-2">
        <section class="card">
            <div class="card-head">
                <h2>Directorios de biblioteca musical</h2>
                <span class="badge">
                    <?= number_format($librarySummary['tracks'] ?? 0, 0, ',', '.') ?> pistas
                </span>
            </div>

            <?php if (!empty($libraryRoots)): ?>
                <div class="table-wrap">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Etiqueta / Ruta física</th>
                                <th>Estado</th>
                                <th>Último escaneo</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($libraryRoots as $root): ?>
                                <tr>
                                    <td>
                                        <strong><?= $this->e($root->label) ?></strong>
                                        <div><code class="ti-code"><?= $this->e($root->path) ?></code></div>
                                    </td>
                                    <td>
                                        <form method="post" action="/admin/biblioteca/raices/<?= (int) $root->id ?>/estado" class="inline-controls">
                                            <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken) ?>">
                                            <input type="hidden" name="is_active" value="<?= $root->isActive ? '0' : '1' ?>">
                                            <span class="badge <?= $root->isActive ? 'badge-ok' : 'badge-down' ?>">
                                                <?= $root->isActive ? 'Activo' : 'Inactivo' ?>
                                            </span>
                                            <button type="submit" class="btn btn-ghost btn-sm">
                                                <?= $root->isActive ? 'Desactivar' : 'Activar' ?>
                                            </button>
                                        </form>
                                    </td>
                                    <td class="mono muted">
                                        <?= $this->e($root->lastScan ?? 'Nunca') ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>

            <form method="post" action="/admin/biblioteca/raices" class="form-stack">
                <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken) ?>">
                <div class="form-row">
                    <div class="form-field">
                        <label for="root-path">Añadir directorio (ruta local o ~/Music)</label>
                        <input type="text" id="root-path" name="path" placeholder="/home/user/Music" required>
                    </div>
                    <div class="form-field">
                        <label for="root-label">Etiqueta</label>
                        <input type="text" id="root-label" name="label" placeholder="Biblioteca principal" maxlength="80">
                    </div>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-ghost">
                        <i class="fa-solid fa-folder-plus" aria-hidden="true"></i>
                        <span>Añadir directorio</span>
                    </button>
                </div>
            </form>
        </section>

        <!-- Control y telemetría del escáner -->
        <section class="card" id="admin-scanner-status" data-scan-running="<?= !empty($isScanRunning) ? '1' : '0' ?>">
            <div class="card-head">
                <h2>Escáner musical</h2>
                <span class="badge <?= !empty($isScanRunning) ? 'badge-degraded' : 'badge-ok' ?>" id="scan-state-badge">
                    <?= !empty($isScanRunning) ? 'Escaneando…' : 'En espera' ?>
                </span>
            </div>

            <form method="post" action="/admin/escaner/iniciar" class="form-stack">
                <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken) ?>">
                <div class="form-row">
                    <div class="form-field">
                        <label for="scan-type">Modo de escaneo</label>
                        <select id="scan-type" name="scan_type">
                            <option value="incremental">Incremental (solo nuevos/modificados)</option>
                            <option value="full">Completo (reprocesar metadatos y portadas)</option>
                            <option value="verify">Verificar integridad (solo comprobar rutas)</option>
                        </select>
                    </div>
                    <div class="form-field">
                        <label for="scan-root">Directorio</label>
                        <select id="scan-root" name="root_id">
                            <option value="0">Todos los directorios activos</option>
                            <?php foreach ($libraryRoots as $r): ?>
                                <option value="<?= (int) $r->id ?>"><?= $this->e($r->label) ?> (<?= $this->e($r->path) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn" id="scan-start-btn" <?= !empty($isScanRunning) ? 'disabled' : '' ?>>
                        <i class="fa-solid fa-rotate" aria-hidden="true"></i>
                        <span>Iniciar escaneo en segundo plano</span>
                    </button>
                </div>
            </form>

            <?php if ($latestScanJob !== null): ?>
                <div class="scan-telemetry" id="scan-telemetry-box">
                    <div class="scan-progress-head">
                        <span>
                            Trabajo #<?= (int) $latestScanJob->id ?> (<?= $this->e($latestScanJob->scanType) ?>) —
                            <strong id="scan-status-text"><?= $this->e($latestScanJob->status) ?></strong>
                        </span>
                        <span class="mono" id="scan-percent-text"><?= (int) $latestScanJob->progressPercent ?>%</span>
                    </div>
                    <progress class="scan-progress-bar" id="scan-progress-bar"
                              value="<?= (int) $latestScanJob->progressPercent ?>" max="100"></progress>

                    <div class="scan-metrics-grid">
                        <div class="scan-metric">
                            <span class="muted">Encontrados</span>
                            <strong class="mono" id="scan-found"><?= (int) $latestScanJob->filesFound ?></strong>
                        </div>
                        <div class="scan-metric">
                            <span class="muted">Procesados</span>
                            <strong class="mono" id="scan-processed"><?= (int) $latestScanJob->filesProcessed ?></strong>
                        </div>
                        <div class="scan-metric">
                            <span class="muted">Omitidos</span>
                            <strong class="mono" id="scan-skipped"><?= (int) $latestScanJob->filesSkipped ?></strong>
                        </div>
                        <div class="scan-metric">
                            <span class="muted">Nuevos / Act.</span>
                            <strong class="mono" id="scan-added-updated"><?= (int) $latestScanJob->tracksAdded ?> / <?= (int) $latestScanJob->tracksUpdated ?></strong>
                        </div>
                        <div class="scan-metric">
                            <span class="muted">Errores / Dup.</span>
                            <strong class="mono" id="scan-errored"><?= (int) $latestScanJob->filesErrored ?></strong>
                        </div>
                        <div class="scan-metric">
                            <span class="muted">Tiempo</span>
                            <strong class="mono" id="scan-elapsed"><?= number_format($latestScanJob->executionMs / 1000, 2) ?> s</strong>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <p class="muted field-hint" id="scan-telemetry-box">
                    Aún no se ha ejecutado ningún escaneo. Pulsa «Iniciar escaneo» o ejecuta
                    <code>php scripts/scanner/scan.php</code>.
                </p>
            <?php endif; ?>

            <?php if (!empty($scanErrors)): ?>
                <details class="scan-errors-details">
                    <summary>Incidencias y duplicados detectados (<?= count($scanErrors) ?>)</summary>
                    <ul class="scan-errors-list">
                        <?php foreach ($scanErrors as $err): ?>
                            <li>
                                <span class="badge"><?= $this->e((string) $err['error_type']) ?></span>
                                <code><?= $this->e((string) $err['file_path']) ?></code>:
                                <span class="muted"><?= $this->e((string) $err['error_message']) ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </details>
            <?php endif; ?>
        </section>
    </div>

    <div class="grid-2">
        <!-- Ajustes globales, Identidad, Logo y Favicon -->
        <section class="card">
            <div class="card-head">
                <h2>Ajustes globales de la plataforma</h2>
                <span class="badge badge-ok">
                    Correo: <?= $this->e($mailTransport === 'smtp' ? 'SMTP' : 'sendmail local') ?>
                </span>
            </div>
            <form method="post" action="/admin/ajustes" class="form-stack">
                <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken) ?>">

                <div class="form-field">
                    <label for="admin-site-name">Nombre de la plataforma</label>
                    <input type="text" id="admin-site-name" name="site_name" maxlength="80" required
                           value="<?= $this->e($siteName) ?>">
                </div>

                <div class="form-field">
                    <label for="admin-site-desc">Meta descripción del sitio (SEO / navegadores)</label>
                    <textarea id="admin-site-desc" name="site_description" rows="2" maxlength="300"><?= $this->e($siteDescription ?? '') ?></textarea>
                </div>

                <div class="form-row">
                    <div class="form-field">
                        <label for="admin-app-domain">Nombre de dominio o IP del servidor</label>
                        <input type="text" id="admin-app-domain" name="app_domain" maxlength="120"
                               value="<?= $this->e($appDomain ?? '') ?>"
                               placeholder="ej: melenudos.com o 192.168.1.50">
                        <small class="muted">Dominio para producción o migración (sin http/https ni puerto). Vacío = detección automática del navegador.</small>
                    </div>

                    <div class="form-field">
                        <label for="admin-app-port">Puerto de la aplicación web</label>
                        <input type="number" id="admin-app-port" name="app_port" min="1" max="65535"
                               value="<?= (int) ($appPort ?? 8080) ?>"
                               placeholder="8080">
                        <small class="muted">Desarrollo/preproducción: 8080. Producción: 80 o 443 (se omitirá automáticamente de las URLs).</small>
                    </div>
                </div>

                <div class="form-field form-field-checkbox">
                    <label>
                        <input type="checkbox" name="force_https" value="1" <?= !empty($forceHttps) ? 'checked' : '' ?>>
                        <span><strong>Forzar conexión segura HTTPS</strong></span>
                    </label>
                    <small class="muted">Redirige automáticamente todo el tráfico HTTP a HTTPS (código 301), activa la cabecera HSTS y marca las cookies de sesión como <code>Secure</code>. Actívalo cuando tengas un dominio activo con certificado SSL/TLS o estés usando Cloudflare Tunnel / proxy HTTPS.</small>
                </div>

                <div class="card card-muted">
                    <div class="card-head">
                        <h3>Página frontal personalizada (Landing de Marketing)</h3>
                    </div>
                    <p class="muted">Designa una página de inicio pública y personalizada para el sitio (asociada al logo y al enlace "Inicio"). Ideal si deseas promocionar el proyecto, mostrar marketing puntual o dar la bienvenida antes de entrar a la plataforma.</p>

                    <div class="form-field form-field-checkbox">
                        <label>
                            <input type="checkbox" name="custom_landing_enabled" value="1" <?= !empty($customLandingEnabled) ? 'checked' : '' ?>>
                            <span><strong>Activar página frontal personalizada en la raíz (<code>/</code>)</strong></span>
                        </label>
                        <small class="muted">
                            Al activarse:
                            <br>• El enlace <strong>Inicio</strong> y el logotipo cargarán la plantilla frontal designada.
                            <br>• El panel musical habitual pasa a llamarse <strong>Dashboard</strong> y queda disponible en la ruta <code>/dashboard</code>.
                        </small>
                    </div>

                    <div class="form-field">
                        <label for="admin-landing-view">Ruta del archivo de vista PHP (dentro de <code>templates/</code>)</label>
                        <input type="text" id="admin-landing-view" name="custom_landing_view" maxlength="100"
                               value="<?= $this->e($customLandingView ?? 'pages/landing') ?>"
                               placeholder="pages/landing">
                        <small class="muted">
                            Por defecto: <code>pages/landing</code> (archivo <code>templates/pages/landing.php</code>). Puedes editar este archivo o crear tus propias vistas PHP personalizadas.
                        </small>
                    </div>

                    <div class="alert alert-warn">
                        <i class="fa-solid fa-circle-info" aria-hidden="true"></i>
                        <div>
                            <strong>Rutas clave del sistema para enlazar en tu landing personalizada:</strong>
                            <br>• <strong>Inicio de sesión:</strong> <code>/acceso</code> (donde los usuarios inician sesión)
                            <br>• <strong>Registro de cuenta:</strong> <code>/registro</code> (si el registro público o invitaciones están activas)
                            <br>• <strong>Dashboard musical:</strong> <code>/dashboard</code> (panel interactivo para usuarios registrados)
                        </div>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-field">
                        <label for="admin-def-font">Tamaño de fuente por defecto (global)</label>
                        <select id="admin-def-font" name="default_font_scale">
                            <option value="small" <?= ($defaultFontScale ?? 'normal') === 'small' ? 'selected' : '' ?>>A ▾ Compacto (13px)</option>
                            <option value="normal" <?= ($defaultFontScale ?? 'normal') === 'normal' ? 'selected' : '' ?>>A  Normal (14px · por defecto)</option>
                            <option value="large" <?= ($defaultFontScale ?? 'normal') === 'large' ? 'selected' : '' ?>>A ▴ Grande (16px)</option>
                            <option value="xlarge" <?= ($defaultFontScale ?? 'normal') === 'xlarge' ? 'selected' : '' ?>>A ▲ Extra grande (18px)</option>
                        </select>
                    </div>

                    <div class="form-field">
                        <label for="admin-def-accent">Color de énfasis por defecto (global)</label>
                        <select id="admin-def-accent" name="default_accent_color">
                            <option value="orange" <?= ($defaultAccentColor ?? 'orange') === 'orange' ? 'selected' : '' ?>>Naranja Melenudos</option>
                            <option value="emerald" <?= ($defaultAccentColor ?? 'orange') === 'emerald' ? 'selected' : '' ?>>Verde Esmeralda</option>
                            <option value="blue" <?= ($defaultAccentColor ?? 'orange') === 'blue' ? 'selected' : '' ?>>Azul Eléctrico</option>
                            <option value="violet" <?= ($defaultAccentColor ?? 'orange') === 'violet' ? 'selected' : '' ?>>Violeta</option>
                            <option value="rose" <?= ($defaultAccentColor ?? 'orange') === 'rose' ? 'selected' : '' ?>>Rosa Coral</option>
                            <option value="amber" <?= ($defaultAccentColor ?? 'orange') === 'amber' ? 'selected' : '' ?>>Ámbar Dorado</option>
                            <option value="cyan" <?= ($defaultAccentColor ?? 'orange') === 'cyan' ? 'selected' : '' ?>>Cian Turquesa</option>
                        </select>
                    </div>
                </div>

                <div class="form-field">
                    <label for="admin-reg-mode">Modo de registro público en <code>/registro</code></label>
                    <?php $curRegMode = $registrationMode ?? ($registrationEnabled ? 'auto' : 'disabled'); ?>
                    <select id="admin-reg-mode" name="registration_mode">
                        <option value="disabled" <?= $curRegMode === 'disabled' ? 'selected' : '' ?>>Bloqueado (solo el administrador puede crear cuentas)</option>
                        <option value="auto" <?= $curRegMode === 'auto' ? 'selected' : '' ?>>Aprobación automática tras verificación de email</option>
                        <option value="manual" <?= $curRegMode === 'manual' ? 'selected' : '' ?>>Aprobación manual por el administrador</option>
                    </select>
                </div>

                <div class="privacy-settings-box">
                    <strong>Modo Privado y Restricciones para Visitantes</strong>
                    <p class="muted field-hint">Configura si los usuarios sin sesión pueden acceder al contenido o si ciertas funciones quedan protegidas.</p>

                    <label class="checkbox-row">
                        <input type="checkbox" name="restrict_site_access" value="1"
                               <?= !empty($restrictSiteAccess) ? 'checked' : '' ?>>
                        <strong>Restringir la plataforma a la página de login y registro para usuarios no logueados</strong>
                    </label>

                    <label class="checkbox-row">
                        <input type="checkbox" name="private_mode" value="1"
                               <?= !empty($privateMode) ? 'checked' : '' ?>>
                        <strong>Activar Modo Privado Global (aplica todas las restricciones siguientes a visitantes)</strong>
                    </label>

                    <div class="privacy-sub-options">
                        <label class="checkbox-row">
                            <input type="checkbox" name="restrict_playback" value="1"
                                   <?= !empty($restrictPlayback) ? 'checked' : '' ?>>
                            <span>Restringir reproducción (deshabilita y atenúa controles a usuarios sin sesión)</span>
                        </label>
                        <label class="checkbox-row">
                            <input type="checkbox" name="restrict_flac_playback" value="1"
                                   <?= !empty($restrictFlacPlayback) ? 'checked' : '' ?>>
                            <span>Restringir álbumes en formato FLAC para visitantes (atenúa y bloquea álbumes en alta fidelidad)</span>
                        </label>
                        <label class="checkbox-row">
                            <input type="checkbox" name="restrict_playlists" value="1"
                                   <?= !empty($restrictPlaylists) ? 'checked' : '' ?>>
                            <span>Restringir playlists (bloquea crear/modificar listas a usuarios sin sesión)</span>
                        </label>
                        <label class="checkbox-row">
                            <input type="checkbox" name="restrict_covers" value="1"
                                   <?= !empty($restrictCovers) ? 'checked' : '' ?>>
                            <span>Restringir portadas (muestra directamente icono/iniciales fallback a visitantes)</span>
                        </label>
                        <label class="checkbox-row">
                            <input type="checkbox" name="restrict_info" value="1"
                                   <?= !empty($restrictInfo) ? 'checked' : '' ?>>
                            <span>Restringir ficha técnica (bloquea el inspector modal de pistas a visitantes)</span>
                        </label>
                        <label class="checkbox-row">
                            <input type="checkbox" name="restrict_technical_audio" value="1"
                                   <?= !empty($restrictTechnicalAudio) ? 'checked' : '' ?>>
                            <span>Restringir datos de audio técnico (oculta codec, bitrate y muestreo a visitantes)</span>
                        </label>
                    </div>
                </div>

                <!-- Sistemas de puntuación y valoración (coexistentes) -->
                <div class="privacy-settings-box">
                    <strong>Sistemas de Valoración y Favoritos</strong>
                    <p class="muted field-hint">Ambos sistemas pueden coexistir activados a la vez o gestionarse por separado según tus preferencias.</p>
                    <label class="checkbox-row">
                        <input type="checkbox" name="enable_favorites" value="1"
                               <?= !empty($enableFavorites) ? 'checked' : '' ?>>
                        <span><strong>Activar sistema de favoritos (icono de corazón)</strong> en todas las vistas y el reproductor</span>
                    </label>
                    <label class="checkbox-row">
                        <input type="checkbox" name="enable_ratings" value="1"
                               <?= !empty($enableRatings) ? 'checked' : '' ?>>
                        <span><strong>Activar valoración por estrellas (1 a 5 estrellas)</strong> en listas, discos, artistas y buscador</span>
                    </label>
                    <label class="checkbox-row">
                        <input type="checkbox" name="playflow_chat_enabled" value="1"
                               <?= !empty($playflowChatEnabled) ? 'checked' : '' ?>>
                        <span><strong>Habilitar chat en vivo en salas de Playflow</strong> (permite que los oyentes intercambien mensajes en tiempo real)</span>
                    </label>
                </div>

                <!-- Seguridad y protección anti-leeching -->
                <div class="privacy-settings-box">
                    <strong>Protección Anti-Leeching y Cifrado</strong>
                    <label class="checkbox-row">
                        <input type="checkbox" name="enable_track_encryption" value="1"
                               <?= !empty($enableTrackEncryption) ? 'checked' : '' ?>>
                        <span><strong>Activar troceado y cifrado de pistas</strong> (dificulta la extracción y descarga masiva no autorizada)</span>
                    </label>
                </div>

                <!-- Límites granulares de tiempo por rol -->
                <div class="privacy-settings-box">
                    <strong>Límites Granulares de Reproducción y Escucha Diaria</strong>
                    <p class="muted field-hint">Establece 0 para permitir escucha ilimitada sin restricciones de tiempo.</p>

                    <div class="form-stack">
                        <span class="muted small uppercase"><strong>Tiempo máximo por pista (segundos)</strong></span>
                        <div class="form-row grid-4">
                            <div class="form-field">
                                <label for="lim-trk-anon">Sin sesión (anónimo)</label>
                                <input type="number" id="lim-trk-anon" name="limit_track_sec_anon" min="0" max="86400" value="<?= (int) ($limitTrackSecAnon ?? 0) ?>">
                            </div>
                            <div class="form-field">
                                <label for="lim-trk-guest">Invitado (guest)</label>
                                <input type="number" id="lim-trk-guest" name="limit_track_sec_guest" min="0" max="86400" value="<?= (int) ($limitTrackSecGuest ?? 0) ?>">
                            </div>
                            <div class="form-field">
                                <label for="lim-trk-member">Miembro estándar</label>
                                <input type="number" id="lim-trk-member" name="limit_track_sec_member" min="0" max="86400" value="<?= (int) ($limitTrackSecMember ?? 0) ?>">
                            </div>
                            <div class="form-field">
                                <label for="lim-trk-admin">Administrador</label>
                                <input type="number" id="lim-trk-admin" name="limit_track_sec_admin" min="0" max="86400" value="<?= (int) ($limitTrackSecAdmin ?? 0) ?>">
                            </div>
                        </div>

                        <span class="muted small uppercase"><strong>Límite de escucha diaria (minutos al día)</strong></span>
                        <div class="form-row grid-4">
                            <div class="form-field">
                                <label for="lim-day-anon">Sin sesión (anónimo)</label>
                                <input type="number" id="lim-day-anon" name="limit_daily_min_anon" min="0" max="1440" value="<?= (int) ($limitDailyMinAnon ?? 0) ?>">
                            </div>
                            <div class="form-field">
                                <label for="lim-day-guest">Invitado (guest)</label>
                                <input type="number" id="lim-day-guest" name="limit_daily_min_guest" min="0" max="1440" value="<?= (int) ($limitDailyMinGuest ?? 0) ?>">
                            </div>
                            <div class="form-field">
                                <label for="lim-day-member">Miembro estándar</label>
                                <input type="number" id="lim-day-member" name="limit_daily_min_member" min="0" max="1440" value="<?= (int) ($limitDailyMinMember ?? 0) ?>">
                            </div>
                            <div class="form-field">
                                <label for="lim-day-admin">Administrador</label>
                                <input type="number" id="lim-day-admin" name="limit_daily_min_admin" min="0" max="1440" value="<?= (int) ($limitDailyMinAdmin ?? 0) ?>">
                            </div>
                        </div>
                    </div>
                </div>

                <p class="muted field-hint">
                    Entrega de correo activa mediante <strong><?= $this->e($mailTransport) ?></strong>
                    <?= !$hasSmtpCredentials ? '(usando sendmail local por defecto / sin datos SMTP).' : '(servidor SMTP configurado).' ?>
                </p>

                <div class="form-actions">
                    <button type="submit" class="btn">Guardar ajustes globales</button>
                </div>
            </form>

            <hr class="card-divider">

            <!-- Logo del proyecto -->
            <div class="logo-admin-block">
                <div class="logo-preview-row">
                    <span class="brand-mark has-custom-logo" aria-hidden="true">
                        <?php if (!empty($siteLogo)): ?>
                            <img src="/logo-sitio?v=<?= $this->e(rawurlencode((string) $siteLogo)) ?>" alt="Logo actual" class="brand-logo-img">
                        <?php else: ?>
                            <img src="/assets/images/melenudos-icon.svg" alt="Logo oficial de Melenudos" class="brand-logo-img">
                        <?php endif; ?>
                    </span>
                    <div>
                        <strong>Logo del proyecto</strong>
                        <div class="muted">
                            <?= !empty($siteLogo) ? 'Logo personalizado activo.' : 'Usando el icono oficial de Melenudos por defecto.' ?>
                        </div>
                    </div>
                </div>

                <form method="post" action="/admin/logo" enctype="multipart/form-data" class="form-stack">
                    <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken) ?>">
                    <div class="form-field">
                        <label for="admin-site-logo">Cambiar logo (PNG, JPEG o WebP con fondo transparente, máx. 5 MB)</label>
                        <input type="file" id="admin-site-logo" name="logo" accept="image/png,image/jpeg,image/webp" required>
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-sm">
                            <i class="fa-solid fa-upload" aria-hidden="true"></i>
                            <span>Subir nuevo logo</span>
                        </button>
                    </div>
                </form>

                <?php if (!empty($siteLogo)): ?>
                    <form method="post" action="/admin/logo/eliminar" class="form-inline-top">
                        <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken) ?>">
                        <button type="submit" class="btn btn-ghost btn-sm">
                            <i class="fa-solid fa-rotate-left" aria-hidden="true"></i>
                            <span>Restaurar icono oficial por defecto</span>
                        </button>
                    </form>
                <?php endif; ?>
            </div>

            <hr class="card-divider">

            <!-- Favicon del sitio -->
            <div class="logo-admin-block">
                <div class="logo-preview-row">
                    <span class="brand-mark has-custom-logo" aria-hidden="true">
                        <?php if (!empty($siteFavicon)): ?>
                            <img src="/favicon-sitio?v=<?= $this->e(rawurlencode((string) $siteFavicon)) ?>" alt="Favicon actual" class="brand-logo-img">
                        <?php else: ?>
                            <img src="/assets/images/favicon-48x48.png" alt="Favicon oficial de Melenudos" class="brand-logo-img">
                        <?php endif; ?>
                    </span>
                    <div>
                        <strong>Favicon del navegador</strong>
                        <div class="muted">
                            <?= !empty($siteFavicon) ? 'Favicon personalizado activo.' : 'Usando icono predeterminado.' ?>
                        </div>
                    </div>
                </div>

                <form method="post" action="/admin/favicon" enctype="multipart/form-data" class="form-stack">
                    <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken) ?>">
                    <div class="form-field">
                        <label for="admin-site-favicon">Subir favicon (PNG, ICO o JPEG, mín. 32x32 px)</label>
                        <input type="file" id="admin-site-favicon" name="favicon" accept="image/png,image/x-icon,image/jpeg,image/vnd.microsoft.icon" required>
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-sm">
                            <i class="fa-solid fa-upload" aria-hidden="true"></i>
                            <span>Subir favicon</span>
                        </button>
                    </div>
                </form>

                <?php if (!empty($siteFavicon)): ?>
                    <form method="post" action="/admin/favicon/eliminar" class="form-inline-top">
                        <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken) ?>">
                        <button type="submit" class="btn btn-ghost btn-sm">
                            <i class="fa-solid fa-rotate-left" aria-hidden="true"></i>
                            <span>Restaurar favicon por defecto</span>
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </section>

        <!-- Opciones de apariencia y Crear nuevo usuario -->
        <div class="stack-col">
            <?php $prefs = $userPreferences ?? new \App\Models\UserPreferences(0); ?>
            <section class="card">
                <div class="card-head">
                    <h2>Opciones de interfaz y apariencia</h2>
                    <span class="badge">Personal + Global</span>
                </div>
                <p class="muted field-hint">Ajusta tu fuente, color de énfasis, paginación y vista por defecto. Si dejas marcada la casilla inferior, también se aplicarán como valores globales para usuarios no logueados.</p>
                <form method="post" action="/admin/apariencia" class="form-stack">
                    <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken) ?>">

                    <div class="form-row">
                        <div class="form-field">
                            <label for="adm-font-scale">Tamaño de fuente</label>
                            <select id="adm-font-scale" name="font_scale">
                                <option value="small" <?= $prefs->fontScale === 'small' ? 'selected' : '' ?>>A ▾ Compacto (13px)</option>
                                <option value="normal" <?= $prefs->fontScale === 'normal' ? 'selected' : '' ?>>A  Normal (14px · por defecto)</option>
                                <option value="large" <?= $prefs->fontScale === 'large' ? 'selected' : '' ?>>A ▴ Grande (16px)</option>
                                <option value="xlarge" <?= $prefs->fontScale === 'xlarge' ? 'selected' : '' ?>>A ▲ Extra grande (18px)</option>
                            </select>
                        </div>

                        <div class="form-field">
                            <label for="adm-accent-color">Color de énfasis</label>
                            <select id="adm-accent-color" name="accent_color">
                                <option value="orange" <?= $prefs->accentColor === 'orange' ? 'selected' : '' ?>>Naranja Melenudos</option>
                                <option value="emerald" <?= $prefs->accentColor === 'emerald' ? 'selected' : '' ?>>Verde Esmeralda</option>
                                <option value="blue" <?= $prefs->accentColor === 'blue' ? 'selected' : '' ?>>Azul Eléctrico</option>
                                <option value="violet" <?= $prefs->accentColor === 'violet' ? 'selected' : '' ?>>Violeta</option>
                                <option value="rose" <?= $prefs->accentColor === 'rose' ? 'selected' : '' ?>>Rosa Coral</option>
                                <option value="amber" <?= $prefs->accentColor === 'amber' ? 'selected' : '' ?>>Ámbar Dorado</option>
                                <option value="cyan" <?= $prefs->accentColor === 'cyan' ? 'selected' : '' ?>>Cian Turquesa</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-field">
                            <label for="adm-pagination-mode">Paginación</label>
                            <select id="adm-pagination-mode" name="pagination_mode">
                                <option value="pages" <?= $prefs->paginationMode === 'pages' ? 'selected' : '' ?>>Paginación por páginas</option>
                                <option value="infinite" <?= $prefs->paginationMode === 'infinite' ? 'selected' : '' ?>>Scroll infinito automático</option>
                            </select>
                        </div>

                        <div class="form-field">
                            <label for="adm-default-view">Vista por defecto</label>
                            <select id="adm-default-view" name="default_view">
                                <option value="visual" <?= $prefs->defaultView === 'visual' ? 'selected' : '' ?>>Visual (Spotify)</option>
                                <option value="technical" <?= $prefs->defaultView === 'technical' ? 'selected' : '' ?>>Técnica (Cog)</option>
                                <option value="dir_visual" <?= $prefs->defaultView === 'dir_visual' ? 'selected' : '' ?>>Visual modo directorio</option>
                                <option value="dir_technical" <?= $prefs->defaultView === 'dir_technical' ? 'selected' : '' ?>>Técnica modo directorio</option>
                            </select>
                        </div>
                    </div>

                    <label class="checkbox-row">
                        <input type="checkbox" name="apply_global_defaults" value="1" checked>
                        <span>Aplicar también como valores globales por defecto para usuarios no logueados</span>
                    </label>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-sm">Aplicar opciones</button>
                    </div>
                </form>
            </section>

            <!-- Crear nuevo usuario -->
            <section class="card">
                <div class="card-head">
                    <h2>Crear cuenta de usuario</h2>
                </div>
                <form method="post" action="/admin/usuarios/crear" class="form-stack">
                    <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken) ?>">

                    <div class="form-row">
                        <div class="form-field">
                            <label for="new-username">Usuario</label>
                            <input type="text" id="new-username" name="username" maxlength="32" required>
                        </div>
                        <div class="form-field">
                            <label for="new-display-name">Nombre visible</label>
                            <input type="text" id="new-display-name" name="display_name" maxlength="80" required>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-field">
                            <label for="new-email">Correo electrónico</label>
                            <input type="email" id="new-email" name="email" maxlength="190" required>
                        </div>
                        <div class="form-field">
                            <label for="new-role">Rol</label>
                            <select id="new-role" name="role">
                                <option value="member">Miembro</option>
                                <option value="guest">Invitado</option>
                                <option value="admin">Administrador</option>
                            </select>
                        </div>
                    </div>

                    <div class="form-field">
                        <label for="new-password">Contraseña inicial (mín. 10 caracteres)</label>
                        <input type="password" id="new-password" name="password" minlength="10" maxlength="128" required autocomplete="new-password">
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn">
                            <i class="fa-solid fa-user-plus" aria-hidden="true"></i>
                            <span>Crear usuario</span>
                        </button>
                    </div>
                </form>
            </section>
        </div>
    </div>

    <!-- Enlaces de Marketing e Invitaciones -->
    <section class="card" id="admin-invitations-section">
        <div class="card-head">
            <div class="card-head-split">
                <div>
                    <h2><i class="fa-solid fa-ticket accent-text" aria-hidden="true"></i> Enlaces de Marketing e Invitaciones</h2>
                    <p class="muted">Genera enlaces que permiten registrarse directamente sin necesidad de verificación por email ni aprobación manual del administrador.</p>
                </div>
            </div>
        </div>

        <div class="grid-2">
            <div>
                <h3>Crear nuevo enlace de invitación</h3>
                <form method="post" action="/admin/invitaciones/crear" class="form-stack">
                    <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken) ?>">

                    <div class="form-field">
                        <label for="inv-code">Código personalizado (opcional)</label>
                        <input type="text" id="inv-code" name="code" maxlength="64" placeholder="Dejar vacío para generar código aleatorio seguro…">
                        <small class="field-hint">Alfanumérico (p. ej. <code>VIP-ROCK-2026</code> o <code>AMIGOS-TELEGRAM</code>).</small>
                    </div>

                    <div class="form-field">
                        <label for="inv-label">Nombre de campaña / Etiqueta</label>
                        <input type="text" id="inv-label" name="label" maxlength="190" required placeholder="p. ej. Campaña Telegram / Invitación Familiar">
                    </div>

                    <div class="form-field">
                        <label for="inv-max-uses">Límite de registros permitidos (0 = ilimitado)</label>
                        <input type="number" id="inv-max-uses" name="max_uses" min="0" max="100000" value="0">
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-sm">
                            <i class="fa-solid fa-plus" aria-hidden="true"></i>
                            <span>Generar enlace de invitación</span>
                        </button>
                    </div>
                </form>
            </div>

            <div>
                <h3>Enlaces activos y campañas (<?= count($invitationLinks ?? []) ?>)</h3>
                <?php if (empty($invitationLinks)): ?>
                    <p class="muted field-hint">Aún no se ha creado ningún enlace de invitación o marketing.</p>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Campaña / Código</th>
                                    <th>Enlace para compartir</th>
                                    <th>Usos</th>
                                    <th>Estado</th>
                                    <th>Acciones</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($invitationLinks as $inv):
                                    $baseOrigin = $appOrigin ?? '';
                                    $linkUrl = ($baseOrigin !== '' ? rtrim($baseOrigin, '/') : '') . '/registro?invitacion=' . rawurlencode($inv->code);
                                ?>
                                    <tr>
                                        <td>
                                            <strong><?= $this->e($inv->label !== '' ? $inv->label : $inv->code) ?></strong>
                                            <div class="mono small muted"><code><?= $this->e($inv->code) ?></code></div>
                                        </td>
                                        <td>
                                            <div class="inline-controls">
                                                <input type="text" class="mono small inv-copy-input" readonly value="<?= $this->e($linkUrl) ?>" id="inv-url-<?= (int) $inv->id ?>">
                                                <button type="button" class="btn btn-ghost btn-sm js-copy-invitation" data-copy-target="#inv-url-<?= (int) $inv->id ?>" title="Copiar enlace">
                                                    <i class="fa-solid fa-copy" aria-hidden="true"></i>
                                                </button>
                                            </div>
                                        </td>
                                        <td class="mono small">
                                            <?= (int) $inv->usedCount ?> / <?= $inv->maxUses > 0 ? (int) $inv->maxUses : '∞' ?>
                                        </td>
                                        <td>
                                            <?php if ($inv->isValid()): ?>
                                                <span class="badge badge-ok">Activo</span>
                                            <?php elseif ($inv->isExhausted()): ?>
                                                <span class="badge badge-down">Agotado</span>
                                            <?php else: ?>
                                                <span class="badge badge-degraded">Pausado</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="inline-controls">
                                                <form method="post" action="/admin/invitaciones/<?= (int) $inv->id ?>/toggle" class="inline-form">
                                                    <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken) ?>">
                                                    <button type="submit" class="btn btn-ghost btn-sm" title="<?= $inv->isActive ? 'Pausar' : 'Activar' ?>">
                                                        <i class="fa-solid <?= $inv->isActive ? 'fa-pause' : 'fa-play' ?>" aria-hidden="true"></i>
                                                    </button>
                                                </form>

                                                <form method="post" action="/admin/invitaciones/<?= (int) $inv->id ?>/regenerar" class="inline-form"
                                                      data-confirm="¿Regenerar el código de esta invitación? El enlace anterior dejará de funcionar.">
                                                    <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken) ?>">
                                                    <button type="submit" class="btn btn-ghost btn-sm" title="Regenerar código aleatorio">
                                                        <i class="fa-solid fa-arrows-rotate" aria-hidden="true"></i>
                                                    </button>
                                                </form>

                                                <form method="post" action="/admin/invitaciones/<?= (int) $inv->id ?>/eliminar" class="inline-form"
                                                      data-confirm="¿Seguro que deseas eliminar este enlace de invitación?">
                                                    <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken) ?>">
                                                    <button type="submit" class="btn btn-ghost btn-sm btn-danger-ghost" title="Eliminar">
                                                        <i class="fa-solid fa-trash" aria-hidden="true"></i>
                                                    </button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>

    <!-- Apartado dedicado de Usuarios -->
    <section class="card">
        <div class="card-head">
            <div class="card-head-split">
                <div>
                    <h2><i class="fa-solid fa-users accent-text" aria-hidden="true"></i> Cuentas y Usuarios (<?= count($users) ?>)</h2>
                    <p class="muted">El listado completo de usuarios, roles, estados, enlaces de invitación y telemetría se gestiona en su apartado dedicado del menú.</p>
                </div>
                <a href="/admin/usuarios" class="btn btn-sm">
                    <i class="fa-solid fa-users-gear" aria-hidden="true"></i>
                    <span>Ir a Gestión de Usuarios</span>
                </a>
            </div>
        </div>
    </section>
</div>
