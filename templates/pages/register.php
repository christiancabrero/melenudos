<?php
/**
 * Registro público de usuarios (cuando está habilitado por el administrador).
 * Variables: $registrationEnabled (bool), $old (array), $errors (array), $errorMessage (?string), $csrf (Csrf).
 */
$csrfToken = $csrf->token();
?>
<div class="page auth-page">
    <div class="card auth-card">
        <header class="auth-header">
            <div class="auth-icon" aria-hidden="true"><i class="fa-solid fa-user-plus"></i></div>
            <h1>Crear cuenta</h1>
            <p class="muted">Regístrate para tener tus listas, valoraciones y reproducción independiente.</p>
        </header>

        <?php if (!empty($errorMessage)): ?>
            <div class="alert alert-error" role="alert">
                <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                <span><?= $this->e($errorMessage) ?></span>
            </div>
        <?php endif; ?>

        <?php if (!empty($hasValidInvitation)): ?>
            <div class="alert alert-ok" role="status">
                <i class="fa-solid fa-ticket" aria-hidden="true"></i>
                <span>Enlace de invitación aplicado: tu cuenta quedará activada y lista para reproducir de inmediato.</span>
            </div>
        <?php endif; ?>

        <?php if (empty($registrationEnabled)): ?>
            <div class="alert alert-warn" role="status">
                <i class="fa-solid fa-lock" aria-hidden="true"></i>
                <span>El registro público está desactivado en este momento. Solicita una cuenta al administrador.</span>
            </div>
            <footer class="auth-footer">
                <a href="/acceso">Volver a iniciar sesión</a>
            </footer>
        <?php else: ?>
            <form method="post" action="/registro" class="form-stack" novalidate>
                <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken) ?>">
                <?php if (!empty($invitationCode)): ?>
                    <input type="hidden" name="invitacion" value="<?= $this->e($invitationCode) ?>">
                <?php endif; ?>

                <div class="form-row">
                    <div class="form-field">
                        <label for="reg-username">Nombre de usuario</label>
                        <input type="text" id="reg-username" name="username" maxlength="32" required autocomplete="username"
                               value="<?= $this->e($old['username'] ?? '') ?>">
                        <small class="field-hint">Único, entre 3 y 32 caracteres.</small>
                    </div>

                    <div class="form-field">
                        <label for="reg-display-name">Nombre visible</label>
                        <input type="text" id="reg-display-name" name="display_name" maxlength="80" required autocomplete="name"
                               value="<?= $this->e($old['display_name'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-field">
                    <label for="reg-email">Correo electrónico</label>
                    <input type="email" id="reg-email" name="email" maxlength="190" required autocomplete="email"
                           value="<?= $this->e($old['email'] ?? '') ?>">
                </div>

                <div class="form-row">
                    <div class="form-field">
                        <label for="reg-password">Contraseña</label>
                        <input type="password" id="reg-password" name="password" minlength="10" maxlength="128" required autocomplete="new-password">
                        <small class="field-hint">Mínimo 10 caracteres.</small>
                    </div>

                    <div class="form-field">
                        <label for="reg-password-confirm">Confirmar contraseña</label>
                        <input type="password" id="reg-password-confirm" name="password_confirm" minlength="10" maxlength="128" required autocomplete="new-password">
                    </div>
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-block">
                        <i class="fa-solid fa-user-check" aria-hidden="true"></i>
                        <span>Registrarse</span>
                    </button>
                </div>
            </form>

            <footer class="auth-footer">
                <span>¿Ya tienes cuenta?</span>
                <a href="/acceso">Iniciar sesión</a>
            </footer>
        <?php endif; ?>
    </div>
</div>
