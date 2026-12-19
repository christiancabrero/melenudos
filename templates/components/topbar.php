<?php
/**
 * Barra superior: botón de menú (móvil), buscador global (fase 3) y zona de usuario (fase 2).
 * Variables: $currentUser (?User), $csrf (Csrf).
 */
?>
<header class="topbar">
    <div class="topbar-user">
        <?php if (!empty($currentUser)): ?>
            <?php $avatarUrl = $currentUser->avatarUrl(64); ?>
            <a href="/perfil" class="user-pill" title="Tu perfil">
                <?php if ($avatarUrl !== ''): ?>
                    <img src="<?= $this->e($avatarUrl) ?>" alt="" class="avatar-sm">
                <?php else: ?>
                    <span class="avatar-sm avatar-initials" aria-hidden="true"><?= $this->e($currentUser->initials()) ?></span>
                <?php endif; ?>
                <span class="user-pill-name"><?= $this->e($currentUser->displayName) ?></span>
            </a>
            <form method="post" action="/salir" class="inline-form">
                <input type="hidden" name="_csrf" value="<?= $this->e($csrf->token()) ?>">
                <button type="submit" class="icon-btn" title="Cerrar sesión" aria-label="Cerrar sesión">
                    <i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i>
                </button>
            </form>
        <?php else: ?>
            <a href="/acceso" class="btn btn-sm">
                <i class="fa-solid fa-right-to-bracket" aria-hidden="true"></i>
                <span>Iniciar sesión</span>
            </a>
        <?php endif; ?>
    </div>
    <form method="get" action="/canciones" class="topbar-search" id="topbar-search-form" role="search">
        <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
        <input type="search" name="q" id="topbar-search-input"
               placeholder="Buscar canciones, artistas, álbumes o géneros…"
               aria-label="Buscar en la biblioteca">
    </form>
    <button type="button" class="icon-btn menu-toggle" id="menu-toggle" aria-label="Abrir menú" aria-controls="sidebar" aria-expanded="false">
        <i class="fa-solid fa-bars" id="menu-toggle-icon" aria-hidden="true"></i>
    </button>
</header>
