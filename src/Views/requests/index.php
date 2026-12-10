<?php
use OndeVai\Services\RequestStatus;

/** @var list<array<string, mixed>> $active */
/** @var list<array<string, mixed>> $past */

$card = function (array $request): void {
    ?>
    <li>
        <a class="request-card" href="/requests/<?= e((string) $request['id']) ?>">
            <span class="request-card__top">
                <span class="request-card__badges">
                    <span class="badge badge--<?= e($request['status']) ?>"><?= e(RequestStatus::label($request['status'])) ?></span>
                    <?php if (in_array($request['receipt_checked'] ?? false, [true, 't'], true)): ?>
                        <span class="badge badge--checked"><?= icon('check') ?>Receipt checked</span>
                    <?php endif; ?>
                </span>
                <span class="request-card__code"><?= e($request['request_code']) ?></span>
            </span>
            <!-- how far the request is (posted → closed); the badge says the same in words -->
            <span class="progress progress--<?= e($request['status']) ?>" aria-hidden="true"><span></span></span>
            <span class="request-card__title">
                <?= e((string) $request['item_count']) ?> <?= (int) $request['item_count'] === 1 ? 'item' : 'items' ?>
                <?php if ($request['amount'] !== null): ?>
                    · <?= e(euro($request['amount'])) ?> paid
                <?php elseif ($request['estimated_total'] !== null): ?>
                    · about <?= e(euro($request['estimated_total'])) ?>
                <?php endif; ?>
            </span>
            <?php if ($request['helper_first_name'] !== null): ?>
                <span class="request-card__helper">
                    <?= $request['status'] === RequestStatus::CLOSED ? 'Completed' : 'Accepted' ?> by <?= e($request['helper_first_name']) ?>
                </span>
            <?php endif; ?>
            <span class="request-card__meta">Deadline: <?= e(local_time($request['deadline'])) ?></span>
            <?= store_chips($request['store_names'], (bool) $request['all_stores']) ?>
        </a>
    </li>
    <?php
};
?>
<div class="page-header page-header--with-action">
    <h1>My requests</h1>
    <a class="button" href="/requests/new">New request</a>
</div>

<section class="request-section" aria-labelledby="active-heading">
    <h2 id="active-heading">Active</h2>
    <?php if ($active === []): ?>
        <?= \OndeVai\Core\View::render('partials/empty-state', ['icon' => 'list', 'title' => 'No active requests', 'text' => 'Lists you post appear here.'], null) ?>
    <?php else: ?>
        <ul class="request-list">
            <?php foreach ($active as $request): ?>
                <?php $card($request) ?>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>

<section class="request-section" aria-labelledby="past-heading">
    <h2 id="past-heading">Past</h2>
    <?php if ($past === []): ?>
        <?= \OndeVai\Core\View::render('partials/empty-state', ['icon' => 'box', 'title' => 'Nothing here yet', 'text' => 'Closed, expired and cancelled requests will appear here.'], null) ?>
    <?php else: ?>
        <ul class="request-list">
            <?php foreach ($past as $request): ?>
                <?php $card($request) ?>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
