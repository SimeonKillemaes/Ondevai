<?php
use OndeVai\Services\PointsService;

/** @var int $balance */
/** @var list<array<string, mixed>> $history */
/** @var bool $hasCard */
?>
<div class="page-header">
    <h1>Rewards</h1>
    <p class="muted"><?= PointsService::POINTS_PER_DELIVERY ?> points for every delivery verified by Continente; <?= PointsService::POINTS_PER_EURO ?> points = €1.</p>
</div>

<section class="panel panel--accent balance" aria-labelledby="balance-heading">
    <h2 id="balance-heading" class="visually-hidden">Your balance</h2>
    <p class="balance__points"><?= e(number_format($balance)) ?> points</p>
    <p class="balance__euros">= <?= e(PointsService::inEuros($balance)) ?> discount on your Cartão Continente (simulation)</p>
</section>

<?php if (!$hasCard): ?>
    <p class="alert alert--notice">You need a linked Cartão Continente to earn points. <a href="/profile">Link your card on your profile</a>.</p>
<?php endif; ?>

<section class="request-section" aria-labelledby="history-heading">
    <h2 id="history-heading">Points history</h2>
    <?php if ($history === []): ?>
        <?= \OndeVai\Core\View::render('partials/empty-state', ['icon' => 'star', 'title' => 'No points yet', 'text' => 'Bring along a neighbour\'s list to earn your first ' . PointsService::POINTS_PER_DELIVERY . ' points.', 'action' => ['href' => '/bring-along', 'label' => 'Find a list to bring along']], null) ?>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col">Date</th>
                        <th scope="col">What</th>
                        <th scope="col">Store</th>
                        <th scope="col" class="table__number">Points</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($history as $row): ?>
                        <?php $used = $row['kind'] === 'discount_used'; ?>
                        <tr<?= $used ? ' class="table__row--used"' : '' ?>>
                            <td><?= e(local_time($row['created_at'], 'j M Y')) ?></td>
                            <td><?= $used ? 'Discount used (simulation)' : 'Delivery for ' . e($row['requester_first_name']) ?></td>
                            <td><?= e($row['store_name'] ?? '–') ?></td>
                            <td class="table__number"><?= $used ? '−' . e((string) abs((int) $row['points'])) : '+' . e((string) $row['points']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
