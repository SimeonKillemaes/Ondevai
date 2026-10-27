<?php
use OndeVai\Services\RequestStatus;

/** @var list<array<string, mixed>> $active */
/** @var list<array<string, mixed>> $past */

$card = function (array $task): void {
    ?>
    <li>
        <a class="request-card" href="/tasks/<?= e((string) $task['id']) ?>">
            <span class="request-card__top">
                <span class="badge badge--<?= e($task['status']) ?>"><?= e(RequestStatus::label($task['status'])) ?></span>
                <span class="request-card__code"><?= e($task['request_code']) ?></span>
            </span>
            <span class="request-card__title">
                For <?= e($task['requester_first_name']) ?> ·
                <?= e((string) $task['item_count']) ?> <?= (int) $task['item_count'] === 1 ? 'item' : 'items' ?>
            </span>
            <span class="request-card__meta">Deadline <?= e(local_time($task['deadline'])) ?></span>
            <span class="request-card__meta"><?= e((string) $task['store_names']) ?></span>
        </a>
    </li>
    <?php
};
?>
<div class="page-header page-header--with-action">
    <h1>My tasks</h1>
    <a class="button" href="/help">Find a request</a>
</div>

<section class="request-section" aria-labelledby="todo-heading">
    <h2 id="todo-heading">To do</h2>
    <?php if ($active === []): ?>
        <p class="empty-state">You have no tasks right now. <a href="/help">Help a neighbour</a></p>
    <?php else: ?>
        <ul class="request-list">
            <?php foreach ($active as $task): ?>
                <?php $card($task) ?>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

<section class="request-section" aria-labelledby="done-heading">
    <h2 id="done-heading">Done</h2>
    <?php if ($past === []): ?>
        <p class="empty-state">Closed tasks will appear here.</p>
    <?php else: ?>
        <ul class="request-list">
            <?php foreach ($past as $task): ?>
                <?php $card($task) ?>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
