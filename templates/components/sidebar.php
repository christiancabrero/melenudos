<?php
/** Barra lateral colapsable y fijable. Variables: $appName, $navigation, $currentPath, $currentUser. */
$isActive = static fn(string $path): bool => $path === '/'
    ? $currentPath === '/'
    : ($currentPath === $path || str_starts_with($currentPath, $path . '/'));
$groups = ['main' => [], 'account' => []];
foreach ($navigation as $item) {
    if ((($item['key'] ?? '') === 'admin' || !empty($item['admin_only'])) && ($currentUser === null || !$currentUser->isAdmin())) {
        continue;
    }
    $groups[$item['group'] ?? 'main'][] = $item;
}
?>
<aside class="sidebar" id="sidebar" aria-label="Navegación principal">
    <div class="sidebar-head">
        <a class="brand" href="/" data-nav-path="/" title="<?= $this->e($appName) ?>">
            <span class="brand-mark has-custom-logo" aria-hidden="true">
                <?php if (!empty($siteLogoUrl)): ?>
                    <img src="<?= $this->e($siteLogoUrl) ?>" alt="" class="brand-logo-img" id="sidebar-brand-logo">
                <?php else: ?>
                    <img src="/assets/images/melenudos-icon.svg" alt="" class="brand-logo-img" id="sidebar-brand-logo">
                <?php endif; ?>
            </span>
            <span class="brand-name"><?= $this->e($appName) ?></span>
        </a>
        <button type="button"
                class="icon-btn sidebar-collapse-btn"
                id="sidebar-collapse-toggle"
                title="Colapsar menú lateral (100% ancho)"
                aria-label="Colapsar o fijar menú lateral"
                aria-expanded="true">
            <i class="fa-solid fa-angles-left" id="sidebar-collapse-icon" aria-hidden="true"></i>
        </button>
        <button type="button"
                class="icon-btn sidebar-close-mobile-btn"
                id="sidebar-close-mobile"
                title="Cerrar menú"
                aria-label="Cerrar menú lateral">
            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
        </button>
    </div>

    <?php foreach ($groups as $name => $items): if (!$items) { continue; } ?>
        <nav class="nav nav-<?= $this->e($name) ?>">
            <ul>
            <?php foreach ($items as $item): $active = $isActive($item['path']); ?>
                <li>
                    <a class="nav-link<?= $active ? ' is-active' : '' ?>"
                       href="<?= $this->e($item['path']) ?>"
                       data-nav-path="<?= $this->e($item['path']) ?>"
                       title="<?= $this->e($item['label']) ?>"
                       <?= $active ? 'aria-current="page"' : '' ?>>
                        <i class="fa-solid <?= $this->e($item['icon']) ?> nav-icon" aria-hidden="true"></i>
                        <span class="nav-label"><?= $this->e($item['label']) ?></span>
                    </a>
                </li>
            <?php endforeach; ?>
            </ul>
        </nav>
    <?php endforeach; ?>
</aside>
