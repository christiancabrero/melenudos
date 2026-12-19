<?php
/**
 * Inicio de sesión.
 * Variables: $redirect (string), $registrationEnabled (bool), $identifier (string), $errorMessage (?string), $csrf (Csrf).
 */
$csrfToken = $csrf->token();
?>
<div class="page auth-page">
    <div class="card auth-card">
        <header class="auth-header">
            <div class="auth-icon" aria-hidden="true"><i class="fa-solid fa-right-to-bracket"></i></div>
            <h1>Iniciar sesión</h1>
            <p class="muted">Accede a tu biblioteca y a tus sesiones de escucha en Melenudos.</p>
        </header>

        <?php if (!empty($errorMessage)): ?>
            <div class="alert alert-error" role="alert">
                <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                <span><?= $this->e($errorMessage) ?></span>
            </div>
        <?php endif; ?>

        <form method="post" action="/acceso" class="form-stack">
            <input type="hidden" name="_csrf" value="<?= $this->e($csrfToken) ?>">
            <input type="hidden" name="redirect" value="<?= $this->e($redirect ?? '/') ?>">

            <div class="form-field">
                <label for="login-identifier">Usuario o correo electrónico</label>
                <input type="text" id="login-identifier" name="identifier" required autocomplete="username" autofocus
                       value="<?= $this->e($identifier ?? '') ?>">
            </div>

            <div class="form-field">
                <div class="label-split">
                    <label for="login-password">Contraseña</label>
                    <a href="/recuperar-contrasena" class="field-link">¿Has olvidado tu contraseña?</a>
                </div>
                <input type="password" id="login-password" name="password" required autocomplete="current-password">
            </div>

            <div class="form-actions">
                <button type="submit" class="btn btn-block">
                    <i class="fa-solid fa-arrow-right-to-bracket" aria-hidden="true"></i>
                    <span>Entrar</span>
                </button>
            </div>
        </form>

        <?php if (!empty($registrationEnabled)): ?>
            <footer class="auth-footer">
                <span>¿Aún no tienes cuenta?</span>
                <a href="/registro">Crear una cuenta</a>
            </footer>
        <?php endif; ?>
    </div>
</div>
