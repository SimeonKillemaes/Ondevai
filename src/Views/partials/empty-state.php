<?php
/*
 * Empty state: what is missing and what you can do about it.
 * Rendered with View::render('partials/empty-state', [...], null).
 */
/** @var string $icon name for icon() */
/** @var string $title */
/** @var string $text */
/** @var array{href: string, label: string}|null $action */
$action ??= null;
?>
<div class="empty-state">
    <span class="empty-state__icon"><?= icon($icon) ?></span>
    <p class="empty-state__title"><?= e($title) ?></p>
    <p><?= e($text) ?></p>
    <?php if ($action !== null): ?>
        <a class="button button--secondary" href="<?= e($action['href']) ?>"><?= e($action['label']) ?></a>
    <?php endif; ?>
</div>
