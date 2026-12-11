<?php
/**
 * A passed receipt check (US-36, US-37), on the requester's request page and the helper's task page.
 * Everything from Distill (line names, brands) is escaped with e() like any user input. Only lines
 * matched to this request are shown; never the receipt's own total.
 *
 * @var array{storeName: ?string, purchasedAt: string, total: string, items: list<array<string, mixed>>} $overview
 * @var string $heading
 * @var string $repayText e.g. "Joana will repay €12.98"
 */

$outcomeBadge = ['bought' => 'closed', 'alternative' => 'accepted', 'skipped' => 'neutral'];
?>
<section class="panel receipt-overview" aria-labelledby="receipt-overview-heading">
    <h2 id="receipt-overview-heading"><?= e($heading) ?></h2>
    <p class="receipt-overview__source">
        <span class="badge badge--checked"><?= icon('check') ?>Checked by receipt</span>
        <span class="muted"><?= e(local_time($overview['purchasedAt'], 'j F Y, H:i')) ?></span>
    </p>
    <p class="receipt-overview__store">
        <?= $overview['storeName'] !== null ? 'Store on the receipt: ' . e($overview['storeName']) : 'No store printed on the receipt' ?>
    </p>

    <ul class="item-list-view">
        <?php foreach ($overview['items'] as $item): ?>
            <?php $skipped = $item['outcome'] === 'skipped'; ?>
            <li<?= $skipped ? ' class="item-list-view__item--skipped"' : '' ?>>
                <span class="item-list-view__quantity"><?= e((string) $item['quantity']) ?> ×</span>
                <span class="item-list-view__text">
                    <?php if ($item['outcome'] === 'alternative'): ?>
                        <strong>Asked: <?= e($item['asked']) ?></strong>
                        <br><span>Taken: <?= e(implode(', ', array_column($item['lines'], 'name'))) ?></span>
                    <?php else: ?>
                        <strong><?= e($item['asked']) ?></strong>
                    <?php endif; ?>
                </span>
                <span class="badge badge--<?= e($outcomeBadge[$item['outcome']] ?? 'neutral') ?> item-list-view__outcome"><?= e($item['label']) ?></span>
                <?php if ($item['lines'] !== []): ?>
                    <!-- a row of its own, so every price ends at the card's right edge -->
                    <span class="receipt-lines">
                        <?php foreach ($item['lines'] as $line): ?>
                            <span class="receipt-line">
                                <span class="receipt-line__name"><?= e($line['name']) ?></span>
                                <span class="receipt-line__detail muted"><?= e($line['detail']) ?></span>
                                <span class="receipt-line__price"><?= e(euro($line['price'])) ?></span>
                            </span>
                        <?php endforeach; ?>
                    </span>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>

    <p class="receipt-total">
        <span class="receipt-total__label">Amount to repay</span>
        <strong class="receipt-total__amount"><?= e(euro($overview['total'])) ?></strong>
        <span class="receipt-total__note"><?= e($repayText) ?></span>
    </p>
</section>
