<?php
/**
 * Resultado de la verificación de correo electrónico.
 * Variables: $verified (bool), $verifiedUser (?User), $errorMessage (?string).
 */
?>
<div class="page auth-page">
    <div class="card auth-card">
        <?php if (!empty($verified)): ?>
            <header class="auth-header">
                <div class="auth-icon is-ok" aria-hidden="true"><i class="fa-solid fa-envelope-circle-check"></i></div>
                <h1>Correo verificado</h1>
                <p class="muted">La dirección de correo de <strong><?= $this->e($verifiedUser?->username ?? '') ?></strong> ha quedado confirmada.</p>
            </header>
            <div class="form-actions">
                <a href="/" class="btn btn-block">Ir a Inicio</a>
            </div>
        <?php else: ?>
            <header class="auth-header">
                <div class="auth-icon is-bad" aria-hidden="true"><i class="fa-solid fa-circle-xmark"></i></div>
                <h1>Enlace no válido</h1>
                <p class="muted"><?= $this->e($errorMessage ?? 'El enlace de verificación no es válido o ha caducado.') ?></p>
            </header>
            <div class="form-actions">
                <a href="/perfil" class="btn btn-block">Ir a mi perfil</a>
            </div>
        <?php endif; ?>
    </div>
</div>
