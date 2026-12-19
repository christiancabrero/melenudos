<?php
/**
 * Mensaje flash de un solo uso tras una redirección.
 * Variables: $flash = ['type' => 'info'|'error', 'message' => string]|null.
 */
if (!is_array($flash ?? null) || empty($flash['message'])) {
    return;
}
$isError = ($flash['type'] ?? 'info') === 'error';
?>
<div class="alert <?= $isError ? 'alert-error' : 'alert-ok' ?>" role="status">
    <i class="fa-solid <?= $isError ? 'fa-circle-exclamation' : 'fa-circle-check' ?>" aria-hidden="true"></i>
    <span><?= $this->e($flash['message']) ?></span>
</div>
