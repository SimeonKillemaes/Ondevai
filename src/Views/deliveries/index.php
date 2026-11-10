<?php
use OndeVai\Services\RequestStatus;

/** @var list<array<string, mixed>> $active */
/** @var list<array<string, mixed>> $past */

$card = function (array $task): void {
    ?>
    <li>
        <a class="request-card" href="/deliveries/<?= e((string) $task['id']) ?>">
            <span class="request-card__top">
                <span class="badge badge--<?= e($task['status']) ?>"><?= e(RequestStatus::label($task['status'])) ?></span>
                <span class="request-card__code"><?= e($task['request_code']) ?></span>
            </span>
            <!-- how far the request is (posted → closed); the badge says the same in words -->
            <span class="progress progress--<?= e($task['status']) ?>" aria-hidden="true"><span></span></span>
            <span class="request-card__title">
                For <?= e($task['requester_first_name']) ?> ·
                <?= e((string) $task['item_count']) ?> <?= (int) $task['item_count'] === 1 ? 'item' : 'items' ?>
            </span>
            <span class="request-card__meta">Deadline: <?= e(local_time($task['deadline'])) ?></span>
            <span class="request-card__meta"><?= e((string) $task['store_names']) ?></span>
        </a>
    </li>
    <?php
};
?>
<div class="page-header page-header--with-action">
    <h1>My deliveries</h1>
    <a class="button" href="/bring-along">Find a list</a>
</div>

<section class="request-section" aria-labelledby="todo-heading">
    <h2 id="todo-heading">To do</h2>
    <?php if ($active === []): ?>
        <?= \OndeVai\Core\View::render('partials/empty-state', ['icon' => 'route', 'title' => 'No deliveries right now', 'text' => 'Lists you bring along appear here.'], null) ?>
    <?php else: ?>
        <ul class="request-list">
            <?php foreach ($active as $delivery): ?>
                <?php $card($delivery) ?>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

<section class="request-section" aria-labelledby="done-heading">
    <h2 id="done-heading">Done</h2>
    <?php if ($past === []): ?>
        <?= \OndeVai\Core\View::render('partials/empty-state', ['icon' => 'box', 'title' => 'Nothing here yet', 'text' => 'Closed deliveries will appear here.'], null) ?>
    <?php else: ?>
        <ul class="request-list">
            <?php foreach ($past as $delivery): ?>
                <?php $card($delivery) ?>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
