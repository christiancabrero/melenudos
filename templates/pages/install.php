<?php
/**
 * Pantalla de instalación inicial (primer arranque sin administrador).
 * Variables: $old (array), $errors (array), $errorMessage (?string), $csrf (Csrf).
 */
$csrfToken = $csrf->token();
?>
<div class="page auth-page">
    <div class="card auth-card">
        <header class="auth-header">
            <div class="auth-icon" aria-hidden="true"><i class="fa-solid fa-wand-magic-sparkles"></i></div>
            <h1>Instalación de Melenudos</h1>
            <p class="muted">Configura la cuenta de administración y establece tu contraseña para estrenar tu servidor musical privado.</p>
        </header>

        <?php if (!empty($errorMessage)): ?>
            <div class="alert alert-error" role="alert">
                <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                <span><?= $this->e($errorMessage) ?></span>
            </div>
        <?php endif; ?>

        <form method="post" action="/instalacion" class="form-stack" novalidate>
            <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken) ?>">

            <div class="form-field">
                <label for="install-site-name">Nombre de la plataforma</label>
                <input type="text" id="install-site-name" name="site_name" maxlength="80" required
                       value="<?= $this->e($old['site_name'] ?? 'Melenudos') ?>">
            </div>

            <div class="form-row">
                <div class="form-field">
                    <label for="install-username">Usuario administrador</label>
                    <input type="text" id="install-username" name="username" maxlength="32" required autocomplete="username"
                           value="<?= $this->e($old['username'] ?? 'admin') ?>">
                    <small class="field-hint">3–32 caracteres (letras, números, punto o guion).</small>
                </div>

                <div class="form-field">
                    <label for="install-display-name">Nombre visible</label>
                    <input type="text" id="install-display-name" name="display_name" maxlength="80" required autocomplete="name"
                           value="<?= $this->e($old['display_name'] ?? 'Administrador') ?>">
                </div>
            </div>

            <div class="form-field">
                <label for="install-email">Correo electrónico</label>
                <input type="email" id="install-email" name="email" maxlength="190" required autocomplete="email"
                       placeholder="admin@melenudos.com"
                       value="<?= $this->e($old['email'] ?? '') ?>">
            </div>

            <div class="form-row">
                <div class="form-field">
                    <label for="install-password">Contraseña nueva de administración</label>
                    <input type="password" id="install-password" name="password" minlength="10" maxlength="128" required autocomplete="new-password">
                    <small class="field-hint">Mínimo 10 caracteres (se almacena con Argon2id).</small>
                </div>

                <div class="form-field">
                    <label for="install-password-confirm">Confirmar contraseña</label>
                    <input type="password" id="install-password-confirm" name="password_confirm" minlength="10" maxlength="128" required autocomplete="new-password">
                </div>
            </div>

            <label class="checkbox-row">
                <input type="checkbox" name="registration_enabled" value="1"
                       <?= !empty($old['registration_enabled']) ? 'checked' : '' ?>>
                <span>Permitir el registro público de cuentas familiares (puedes cambiarlo después desde Administración).</span>
            </label>

            <div class="form-actions">
                <button type="submit" class="btn btn-block">
                    <i class="fa-solid fa-check" aria-hidden="true"></i>
                    <span>Crear administrador y comenzar</span>
                </button>
            </div>
        </form>
    </div>
</div>
