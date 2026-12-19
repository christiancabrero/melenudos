<?php
/**
 * Restablecer contraseña mediante token.
 * Variables: $token (string), $validToken (bool), $errorMessage (?string), $csrf (Csrf).
 */
$csrfToken = $csrf->token();
?>
<div class="page auth-page">
    <div class="card auth-card">
        <header class="auth-header">
            <div class="auth-icon" aria-hidden="true"><i class="fa-solid fa-lock"></i></div>
            <h1>Restablecer contraseña</h1>
            <p class="muted">Elige una contraseña nueva para tu cuenta.</p>
        </header>

        <?php if (!empty($errorMessage)): ?>
            <div class="alert alert-error" role="alert">
                <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                <span><?= $this->e($errorMessage) ?></span>
            </div>
        <?php endif; ?>

        <?php if (!empty($validToken)): ?>
            <form method="post" action="/restablecer-contrasena" class="form-stack">
                <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken) ?>">
                <input type="hidden" name="token" value="<?= $this->e($token) ?>">

                <div class="form-field">
                    <label for="reset-password">Nueva contraseña</label>
                    <input type="password" id="reset-password" name="password" minlength="10" maxlength="128" required autocomplete="new-password">
                    <small class="field-hint">Mínimo 10 caracteres.</small>
                </div>

                <div class="form-field">
                    <label for="reset-password-confirm">Confirmar nueva contraseña</label>
                    <input type="password" id="reset-password-confirm" name="password_confirm" minlength="10" maxlength="128" required autocomplete="new-password">
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-block">
                        <i class="fa-solid fa-check" aria-hidden="true"></i>
                        <span>Guardar nueva contraseña</span>
                    </button>
                </div>
            </form>
        <?php else: ?>
            <footer class="auth-footer">
                <a href="/recuperar-contrasena">Solicitar un nuevo enlace de recuperación</a>
            </footer>
        <?php endif; ?>
    </div>
</div>
