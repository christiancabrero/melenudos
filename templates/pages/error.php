<?php
/** Error. Variables: $status, $message, $reference, $detail (solo en modo desarrollo). */
?>
<section class="page page-error">
    <div class="empty-state">
        <div class="error-code"><?= (int) $status ?></div>
        <h1><?= $this->e($message) ?></h1>
        <p class="muted">Referencia: <code><?= $this->e($reference) ?></code></p>
        <a class="btn" href="/"><i class="fa-solid fa-house" aria-hidden="true"></i> Volver al inicio</a>
        <?php if (!empty($detail)): ?>
            <pre class="debug"><?= $this->e($detail['class']) ?>: <?= $this->e($detail['message']) ?>

<?= $this->e($detail['at']) ?></pre>
        <?php endif; ?>
    </div>
</section>
