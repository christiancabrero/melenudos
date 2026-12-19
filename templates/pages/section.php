<?php /** Sección aún no implementada. Variables: $section (entrada de config/navigation.php). */ ?>
<section class="page page-soon">
    <div class="empty-state">
        <i class="fa-solid <?= $this->e($section['icon']) ?> empty-icon" aria-hidden="true"></i>
        <h1><?= $this->e($section['label']) ?></h1>
        <p><?= $this->e($section['description']) ?></p>
        <p class="muted">Esta sección estará disponible en la fase <?= (int) $section['phase'] ?> del desarrollo.</p>
        <a class="btn" href="/" data-nav-path="/"><i class="fa-solid fa-house" aria-hidden="true"></i> Volver al inicio</a>
    </div>
</section>
