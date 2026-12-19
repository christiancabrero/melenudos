<?php
/**
 * Paginación reutilizable.
 * Variables: $page (int), $totalPages (int), $basePath o $baseUrl (string), $queryParams (array).
 */
if (($totalPages ?? 1) <= 1) {
    return;
}
$targetBase = (string) ($basePath ?? $baseUrl ?? '');
$paramsList = is_array($queryParams ?? null) ? $queryParams : [];

$buildUrl = static function (int $targetPage) use ($targetBase, $paramsList): string {
    $q = array_filter($paramsList, static fn($v): bool => $v !== null && $v !== '');
    $q['page'] = $targetPage;
    return $targetBase . '?' . http_build_query($q);
};
?>
<nav class="pagination" aria-label="Paginación">
    <?php if ($page > 1): ?>
        <a href="<?= $this->e($buildUrl(1)) ?>" class="btn btn-ghost btn-sm" title="Primera página">
            <i class="fa-solid fa-angles-left" aria-hidden="true"></i>
        </a>
        <a href="<?= $this->e($buildUrl($page - 1)) ?>" class="btn btn-ghost btn-sm">
            <i class="fa-solid fa-chevron-left" aria-hidden="true"></i>
            <span>Anterior</span>
        </a>
    <?php endif; ?>

    <span class="pagination-status muted">
        Página <strong><?= (int) $page ?></strong> de <strong><?= (int) $totalPages ?></strong>
    </span>

    <?php if ($page < $totalPages): ?>
        <a href="<?= $this->e($buildUrl($page + 1)) ?>" rel="next" class="btn btn-ghost btn-sm js-pagination-next">
            <span>Siguiente</span>
            <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
        </a>
        <a href="<?= $this->e($buildUrl($totalPages)) ?>" class="btn btn-ghost btn-sm" title="Última página">
            <i class="fa-solid fa-angles-right" aria-hidden="true"></i>
        </a>
    <?php endif; ?>
</nav>
