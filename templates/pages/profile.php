<?php
/**
 * Perfil de usuario, avatar, contraseña, preferencias y privacidad.
 * Variables: $profileUser (User), $preferences (UserPreferences), $privacy (UserPrivacy),
 *            $errorMessage (?string), $errors (array), $csrf (Csrf).
 */
$csrfToken = $csrf->token();
$avatarUrl = $profileUser->avatarUrl(160);
?>
<div class="page">
    <header class="page-header profile-hero">
        <div class="profile-avatar-wrap">
            <?php if ($avatarUrl !== ''): ?>
                <img src="<?= $this->e($avatarUrl) ?>" alt="Avatar de <?= $this->e($profileUser->displayName) ?>" class="avatar-lg">
            <?php else: ?>
                <div class="avatar-lg avatar-initials" aria-hidden="true"><?= $this->e($profileUser->initials()) ?></div>
            <?php endif; ?>
        </div>
        <div class="profile-meta">
            <div class="profile-badges">
                <span class="badge"><?= $this->e($profileUser->roleLabel()) ?></span>
                <?php if ($profileUser->emailVerified): ?>
                    <span class="badge badge-ok"><i class="fa-solid fa-check" aria-hidden="true"></i> Correo verificado</span>
                <?php else: ?>
                    <span class="badge badge-degraded"><i class="fa-solid fa-clock" aria-hidden="true"></i> Correo sin verificar</span>
                <?php endif; ?>
            </div>
            <h1><?= $this->e($profileUser->displayName) ?></h1>
            <p class="muted">@<?= $this->e($profileUser->username) ?> · <?= $this->e($profileUser->email) ?></p>
        </div>
    </header>

    <?php if (!empty($errorMessage)): ?>
        <div class="alert alert-error" role="alert">
            <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
            <span><?= $this->e($errorMessage) ?></span>
        </div>
    <?php endif; ?>

    <?php if (!$profileUser->emailVerified): ?>
        <section class="card">
            <div class="card-head">
                <h2>Verificación de correo pendiente</h2>
                <form method="post" action="/verificar-email/reenviar" class="inline-form">
                    <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken) ?>">
                    <button type="submit" class="btn btn-sm">
                        <i class="fa-solid fa-paper-plane" aria-hidden="true"></i>
                        <span>Reenviar enlace</span>
                    </button>
                </form>
            </div>
            <p class="muted">Revisa tu bandeja de entrada para confirmar tu dirección de correo electrónico.</p>
        </section>
    <?php endif; ?>

    <div class="grid-2">
        <!-- Datos de la cuenta -->
        <section class="card">
            <div class="card-head">
                <h2>Datos de la cuenta</h2>
            </div>
            <form method="post" action="/perfil/datos" class="form-stack">
                <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken) ?>">

                <div class="form-field">
                    <label for="prof-username">Nombre de usuario</label>
                    <input type="text" id="prof-username" name="username" maxlength="32" required
                           value="<?= $this->e($profileUser->username) ?>">
                </div>

                <div class="form-field">
                    <label for="prof-display-name">Nombre visible</label>
                    <input type="text" id="prof-display-name" name="display_name" maxlength="80" required
                           value="<?= $this->e($profileUser->displayName) ?>">
                </div>

                <div class="form-field">
                    <label for="prof-email">Correo electrónico</label>
                    <input type="email" id="prof-email" name="email" maxlength="190" required
                           value="<?= $this->e($profileUser->email) ?>">
                </div>

                <label class="checkbox-row">
                    <input type="checkbox" name="use_gravatar" value="1"
                           <?= $profileUser->useGravatar ? 'checked' : '' ?>>
                    <span>Usar Gravatar cuando no tenga un avatar personalizado subido.</span>
                </label>

                <div class="form-actions">
                    <button type="submit" class="btn">Guardar cambios</button>
                </div>
            </form>
        </section>

        <!-- Avatar y Contraseña -->
        <div class="stack-col">
            <section class="card">
                <div class="card-head">
                    <h2>Avatar personalizado</h2>
                </div>
                <form method="post" action="/perfil/avatar" enctype="multipart/form-data" class="form-stack">
                    <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken) ?>">
                    <div class="form-field">
                        <label for="prof-avatar">Subir imagen (JPEG, PNG o WebP, máx. 5 MB)</label>
                        <input type="file" id="prof-avatar" name="avatar" accept="image/jpeg,image/png,image/webp" required>
                    </div>
                    <div class="form-actions">
                        <button type="submit" class="btn btn-sm">
                            <i class="fa-solid fa-upload" aria-hidden="true"></i>
                            <span>Subir avatar</span>
                        </button>
                    </div>
                </form>
                <?php if ($profileUser->avatarPath !== null): ?>
                    <form method="post" action="/perfil/avatar/eliminar" class="form-inline-top">
                        <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken) ?>">
                        <button type="submit" class="btn btn-ghost btn-sm">
                            <i class="fa-solid fa-trash" aria-hidden="true"></i>
                            <span>Eliminar avatar actual</span>
                        </button>
                    </form>
                <?php endif; ?>
            </section>

            <section class="card">
                <div class="card-head">
                    <h2>Cambiar contraseña</h2>
                </div>
                <form method="post" action="/perfil/contrasena" class="form-stack">
                    <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken) ?>">

                    <div class="form-field">
                        <label for="prof-cur-pass">Contraseña actual</label>
                        <input type="password" id="prof-cur-pass" name="current_password" required autocomplete="current-password">
                    </div>

                    <div class="form-row">
                        <div class="form-field">
                            <label for="prof-new-pass">Nueva contraseña</label>
                            <input type="password" id="prof-new-pass" name="password" minlength="10" maxlength="128" required autocomplete="new-password">
                        </div>
                        <div class="form-field">
                            <label for="prof-conf-pass">Confirmar nueva</label>
                            <input type="password" id="prof-conf-pass" name="password_confirm" minlength="10" maxlength="128" required autocomplete="new-password">
                        </div>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn">Actualizar contraseña</button>
                    </div>
                </form>
            </section>
        </div>

        <!-- Preferencias individuales -->
        <section class="card" id="preferencias">
            <div class="card-head">
                <h2>Preferencias de interfaz y audio</h2>
            </div>
            <form method="post" action="/perfil/preferencias" class="form-stack">
                <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken) ?>">

                <div class="form-row">
                    <div class="form-field">
                        <label for="pref-view">Vista predeterminada de biblioteca</label>
                        <select id="pref-view" name="default_view">
                            <option value="visual" <?= $preferences->defaultView === 'visual' ? 'selected' : '' ?>>Visual (Spotify · portadas)</option>
                            <option value="technical" <?= $preferences->defaultView === 'technical' ? 'selected' : '' ?>>Técnica (Cog · tabla detallada)</option>
                            <option value="dir_visual" <?= $preferences->defaultView === 'dir_visual' ? 'selected' : '' ?>>Visual modo directorio (árbol de carpetas)</option>
                            <option value="dir_technical" <?= $preferences->defaultView === 'dir_technical' ? 'selected' : '' ?>>Técnica modo directorio (árbol + tabla Cog)</option>
                        </select>
                    </div>

                    <div class="form-field">
                        <label for="pref-pagination">Modo de listado en vistas paginadas</label>
                        <select id="pref-pagination" name="pagination_mode">
                            <option value="pages" <?= $preferences->paginationMode === 'pages' ? 'selected' : '' ?>>Paginación por páginas</option>
                            <option value="infinite" <?= $preferences->paginationMode === 'infinite' ? 'selected' : '' ?>>Scroll infinito automático</option>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-field">
                        <label for="pref-font-scale">Tamaño de fuente de la interfaz</label>
                        <select id="pref-font-scale" name="font_scale">
                            <option value="small" <?= $preferences->fontScale === 'small' ? 'selected' : '' ?>>A ▾ Compacto (13px base)</option>
                            <option value="normal" <?= $preferences->fontScale === 'normal' ? 'selected' : '' ?>>A  Normal (14px base · por defecto)</option>
                            <option value="large" <?= $preferences->fontScale === 'large' ? 'selected' : '' ?>>A ▴ Grande (16px base)</option>
                            <option value="xlarge" <?= $preferences->fontScale === 'xlarge' ? 'selected' : '' ?>>A ▲ Extra grande (18px base)</option>
                        </select>
                    </div>

                    <div class="form-field">
                        <label for="pref-accent-color">Color destacado de la interfaz</label>
                        <select id="pref-accent-color" name="accent_color">
                            <option value="orange" <?= $preferences->accentColor === 'orange' ? 'selected' : '' ?>>Naranja Melenudos (por defecto)</option>
                            <option value="emerald" <?= $preferences->accentColor === 'emerald' ? 'selected' : '' ?>>Verde Esmeralda</option>
                            <option value="blue" <?= $preferences->accentColor === 'blue' ? 'selected' : '' ?>>Azul Eléctrico</option>
                            <option value="violet" <?= $preferences->accentColor === 'violet' ? 'selected' : '' ?>>Violeta</option>
                            <option value="rose" <?= $preferences->accentColor === 'rose' ? 'selected' : '' ?>>Rosa Coral</option>
                            <option value="amber" <?= $preferences->accentColor === 'amber' ? 'selected' : '' ?>>Ámbar Dorado</option>
                            <option value="cyan" <?= $preferences->accentColor === 'cyan' ? 'selected' : '' ?>>Cian Turquesa</option>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-field">
                        <label for="pref-quality">Calidad de streaming preferida</label>
                        <select id="pref-quality" name="default_quality">
                            <option value="0" <?= $preferences->defaultQuality === 0 ? 'selected' : '' ?>>Original sin pérdidas (directo si es compatible)</option>
                            <option value="320" <?= $preferences->defaultQuality === 320 ? 'selected' : '' ?>>Alta · 320 kbps</option>
                            <option value="256" <?= $preferences->defaultQuality === 256 ? 'selected' : '' ?>>Media-alta · 256 kbps</option>
                            <option value="192" <?= $preferences->defaultQuality === 192 ? 'selected' : '' ?>>Estándar · 192 kbps</option>
                            <option value="128" <?= $preferences->defaultQuality === 128 ? 'selected' : '' ?>>Ahorro de datos · 128 kbps</option>
                        </select>
                    </div>

                    <div class="form-field">
                        <label for="pref-crossfade">Transición entre canciones (Crossfade)</label>
                        <select id="pref-crossfade" name="crossfade_sec">
                            <option value="0" <?= $preferences->crossfadeSec === 0 ? 'selected' : '' ?>>Sin transición (0 s)</option>
                            <?php for ($cf = 1; $cf <= 12; $cf++): ?>
                                <option value="<?= $cf ?>" <?= $preferences->crossfadeSec === $cf ? 'selected' : '' ?>><?= $cf ?> s de fundido cruzado</option>
                            <?php endfor; ?>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-field">
                        <label for="pref-volume">Volumen inicial (%)</label>
                        <input type="number" id="pref-volume" name="volume" min="0" max="100"
                               value="<?= $this->e((string) $preferences->volume) ?>">
                    </div>

                    <div class="form-field">
                        <label for="pref-repeat">Modo de repetición inicial</label>
                        <select id="pref-repeat" name="repeat_mode">
                            <option value="off" <?= $preferences->repeatMode === 'off' ? 'selected' : '' ?>>Sin repetición</option>
                            <option value="all" <?= $preferences->repeatMode === 'all' ? 'selected' : '' ?>>Repetir lista</option>
                            <option value="one" <?= $preferences->repeatMode === 'one' ? 'selected' : '' ?>>Repetir canción</option>
                        </select>
                    </div>
                </div>

                <label class="checkbox-row">
                    <input type="checkbox" name="show_technical_info" value="1"
                           <?= $preferences->showTechnicalInfo ? 'checked' : '' ?>>
                    <span>Mostrar metadatos técnicos de audio (codec, bitrate, sample rate y bit depth).</span>
                </label>

                <label class="checkbox-row">
                    <input type="checkbox" name="shuffle" value="1"
                           <?= $preferences->shuffle ? 'checked' : '' ?>>
                    <span>Activar reproducción aleatoria por defecto.</span>
                </label>

                <div class="form-actions">
                    <button type="submit" class="btn">Guardar preferencias</button>
                </div>
            </form>
        </section>

        <!-- Privacidad y Playflow -->
        <section class="card" id="privacidad">
            <div class="card-head">
                <h2>Privacidad y escucha compartida (Playflow)</h2>
            </div>
            <form method="post" action="/perfil/privacidad" class="form-stack">
                <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken) ?>">

                <label class="checkbox-row">
                    <input type="checkbox" name="show_listening" value="1"
                           <?= $privacy->showListening ? 'checked' : '' ?>>
                    <span>Mostrar en Playflow qué canción estoy escuchando en tiempo real.</span>
                </label>

                <label class="checkbox-row">
                    <input type="checkbox" name="allow_follow" value="1"
                           <?= $privacy->allowFollow ? 'checked' : '' ?>>
                    <span>Permitir que otros usuarios autorizados usen «Escuchar lo mismo» conmigo.</span>
                </label>

                <label class="checkbox-row">
                    <input type="checkbox" name="show_activity" value="1"
                           <?= $privacy->showActivity ? 'checked' : '' ?>>
                    <span>Mostrar mi actividad musical reciente en la portada familiar.</span>
                </label>

                <label class="checkbox-row">
                    <input type="checkbox" name="show_stats" value="1"
                           <?= $privacy->showStats ? 'checked' : '' ?>>
                    <span>Compartir mis estadísticas de escucha en los rankings globales.</span>
                </label>

                <div class="form-actions">
                    <button type="submit" class="btn">Guardar privacidad</button>
                </div>
            </form>
        </section>
    </div>
</div>
