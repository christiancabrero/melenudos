<?php
/**
 * Solicitud de recuperación de contraseña.
 * Variables: $sent (bool), $email (string), $errorMessage (?string), $csrf (Csrf).
 */
$csrfToken = $csrf->token();
?>
<div class="page auth-page">
    <div class="card auth-card">
        <header class="auth-header">
            <div class="auth-icon" aria-hidden="true"><i class="fa-solid fa-key"></i></div>
            <h1>Recuperar contraseña</h1>
            <p class="muted">Te enviaremos un enlace temporal para que puedas establecer una contraseña nueva.</p>
        </header>

        <?php if (!empty($sent)): ?>
            <div class="alert alert-ok" role="status">
                <i class="fa-solid fa-paper-plane" aria-hidden="true"></i>
                <span>Si existe una cuenta activa asociada a <strong><?= $this->e($email) ?></strong>, recibirás un correo con las instrucciones en unos instantes.</span>
            </div>
            <footer class="auth-footer">
                <a href="/acceso">Volver a iniciar sesión</a>
            </footer>
        <?php else: ?>
            <?php if (!empty($errorMessage)): ?>
                <div class="alert alert-error" role="alert">
                    <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                    <span><?= $this->e($errorMessage) ?></span>
                </div>
            <?php endif; ?>

            <form method="post" action="/recuperar-contrasena" class="form-stack">
                <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken) ?>">

                <div class="form-field">
                    <label for="forgot-email">Correo electrónico de tu cuenta</label>
                    <input type="email" id="forgot-email" name="email" maxlength="190" required autocomplete="email"
                           value="<?= $this->e($email ?? '') ?>">
                </div>

                <div class="form-actions">
                    <button type="submit" class="btn btn-block">
                        <i class="fa-solid fa-envelope" aria-hidden="true"></i>
                        <span>Enviar enlace de recuperación</span>
                    </button>
                </div>
            </form>

            <footer class="auth-footer">
                <a href="/acceso">Volver a iniciar sesión</a>
            </footer>
        <?php endif; ?>
    </div>
</div>
