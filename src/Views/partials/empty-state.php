<?php
/*
 * Empty state: what is missing and what you can do about it.
 * Rendered with View::render('partials/empty-state', [...], null).
 */
/** @var string $icon name for icon() */
/** @var string $title */
/** @var string $text */
/** @var array{href: string, label: string}|null $action */
/** @var bool $compact smaller, without the dashed border: for an empty state inside a card */
$action ??= null;
$compact ??= false;
?>
<div class="empty-state<?= $compact ? ' empty-state--compact' : '' ?>">
    <span class="empty-state__icon"><?= icon($icon) ?></span>
    <p class="empty-state__title"><?= e($title) ?></p>
    <p><?= e($text) ?></p>
    <?php if ($action !== null): ?>
        <a class="button button--secondary" href="<?= e($action['href']) ?>"><?= e($action['label']) ?></a>
    <?php endif; ?>
</div>
