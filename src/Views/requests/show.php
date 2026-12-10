<?php
use OndeVai\Core\Csrf;
use OndeVai\Core\View;
use OndeVai\Services\ChecklistRules;
use OndeVai\Services\RequestStatus;
use OndeVai\Services\RequestValidator;

/** @var array<string, mixed> $request */
/** @var list<array{label: string, state: string}> $timeline */
/** @var list<array<string, mixed>> $ratings */
/** @var array<string, string> $errors rating errors */
/** @var array<string, string> $old */
/** @var array<string, mixed> $receipt see partials/receipt-check */
/** @var array<string, mixed>|null $overview a passed receipt check (partials/receipt-overview) */

$helperFirstName = $request['helper_name'] !== null ? explode(' ', $request['helper_name'])[0] : '';

$cancelReasons = [
    'by_requester' => 'You cancelled this request.',
    'no_visibility_left' => 'This request was cancelled because you left the only group it was shared with.',
    'nothing_available' => $helperFirstName . ' went to the store, but none of the items were available.',
];
?>
<p class="back-link"><a href="/requests">← My requests</a></p>

<div class="page-header">
    <?php $itemCount = count($request['items']); ?>
    <h1>Your request · <?= e((string) $itemCount) ?> <?= $itemCount === 1 ? 'item' : 'items' ?></h1>
    <p class="page-header__meta">
        <span class="badge badge--<?= e($request['status']) ?>"><?= e(RequestStatus::label($request['status'])) ?></span>
        <span class="request-code">Code: <span class="code"><?= e($request['request_code']) ?></span></span>
    </p>
</div>

<ol class="timeline" aria-label="Status of this request">
    <?php foreach ($timeline as $step): ?>
        <li class="timeline__step timeline__step--<?= e($step['state']) ?>"<?= $step['state'] === 'current' ? ' aria-current="step"' : '' ?>>
            <?= e($step['label']) ?>
            <?php if ($step['state'] === 'done'): ?><span class="visually-hidden">(done)</span><?php endif; ?>
            <?php if ($step['state'] === 'upcoming'): ?><span class="visually-hidden">(not yet)</span><?php endif; ?>
        </li>
    <?php endforeach; ?>
</ol>

<?php if ($request['status'] === RequestStatus::CANCELLED && isset($cancelReasons[$request['cancel_reason']])): ?>
    <p class="alert alert--notice"><?= e($cancelReasons[$request['cancel_reason']]) ?></p>
<?php elseif ($request['status'] === RequestStatus::EXPIRED): ?>
    <p class="alert alert--notice">Nobody accepted this request before the deadline.</p>
<?php endif; ?>

<?php if ($request['status'] === RequestStatus::ACCEPTED && $receipt['configured'] && $receipt['waiting']): ?>
    <div class="section-gap">
    <?= View::render('partials/receipt-check', [
        'receipt' => $receipt,
        'forHelper' => false,
        'checkAction' => '/requests/' . $request['id'] . '/receipt-check',
        'uploadAction' => null,
    ], null) ?>
    </div>
<?php endif; ?>

<?php if ($request['status'] === RequestStatus::DELIVERED): ?>
    <section class="panel panel--highlight" aria-labelledby="confirm-heading">
        <h2 id="confirm-heading">Your shopping is delivered</h2>
        <p>
            <?= e($helperFirstName) ?> paid <strong><?= e(euro($request['amount'])) ?></strong>
            <?php if ($request['amount_verified']): ?>
                <span class="verified">✓ <?= e(verified_text($request['verified_by'])) ?></span>
            <?php else: ?>
                <span class="muted">– not verified</span>
            <?php endif; ?>
        </p>
        <?php if ($request['requester_confirmed_at'] === null): ?>
            <p>Pay <?= e($helperFirstName) ?> back by MB Way or cash (description: <span class="code"><?= e($request['request_code']) ?></span>), then confirm:</p>
            <form method="post" action="/requests/<?= e((string) $request['id']) ?>/paid">
                <?= Csrf::field() ?>
                <button type="submit" class="button">I have paid and received my groceries</button>
            </form>
        <?php else: ?>
            <p>You confirmed on <?= e(local_time($request['requester_confirmed_at'], 'l j F, H:i')) ?>. Waiting for <?= e($helperFirstName) ?> to confirm that the payment arrived.</p>
        <?php endif; ?>
    </section>
<?php elseif ($request['status'] === RequestStatus::CLOSED && $request['helper_id'] !== null): ?>
    <div class="section-gap">
    <?= View::render('partials/rating', [
        'ratings' => $ratings,
        'viewerId' => (int) $request['requester_id'],
        'otherFirstName' => $helperFirstName,
        'action' => '/requests/' . $request['id'] . '/rating',
        'errors' => $errors,
        'old' => $old,
    ], null) ?>
    </div>
<?php endif; ?>

<div class="detail-grid">
    <?php
    // once bought, the requester sees what the helper did with each item instead of the wish list
    $bought = in_array($request['status'], [RequestStatus::BOUGHT, RequestStatus::DELIVERED, RequestStatus::CLOSED], true)
        || $request['cancel_reason'] === 'nothing_available';
    $outcomeClass = [ChecklistRules::BOUGHT => 'closed', ChecklistRules::OTHER_BRAND => 'accepted', ChecklistRules::SKIPPED => 'neutral'];
    ?>
    <?php if ($overview !== null): ?>
        <?php
        $repayText = match ($request['status']) {
            RequestStatus::BOUGHT => 'You pay ' . $helperFirstName . ' back after the delivery.',
            RequestStatus::DELIVERED => 'Pay ' . $helperFirstName . ' back by MB Way or cash.',
            default => 'This is what you paid ' . $helperFirstName . ' back.',
        };
        ?>
        <?= View::render('partials/receipt-overview', [
            'overview' => $overview,
            'heading' => 'What ' . $helperFirstName . ' bought',
            'repayText' => $repayText,
        ], null) ?>
    <?php else: ?>
    <section class="panel" aria-labelledby="items-heading">
        <?php $heading = $request['cancel_reason'] === 'nothing_available' ? 'What ' . $helperFirstName . ' looked for' : ($bought ? 'What ' . $helperFirstName . ' bought' : 'Items'); ?>
        <h2 id="items-heading"><?= e($heading) ?></h2>
        <ul class="item-list-view">
            <?php foreach ($request['items'] as $item): ?>
                <?php $skipped = $bought && $item['outcome'] === ChecklistRules::SKIPPED; ?>
                <li<?= $skipped ? ' class="item-list-view__item--skipped"' : '' ?>>
                    <span class="item-list-view__quantity"><?= e((string) $item['quantity']) ?> ×</span>
                    <span class="item-list-view__text">
                        <strong><?= e($item['product']) ?></strong>
                        <?php if ($item['brand'] !== null): ?>
                            <br><span class="muted"><?= e($item['brand']) ?> ·
                                <?= $item['rule'] === RequestValidator::RULE_ONLY_THIS_BRAND ? 'only this brand' : 'other brand is fine' ?></span>
                        <?php else: ?>
                            <br><span class="muted">any brand</span>
                        <?php endif; ?>
                    </span>
                    <?php if ($bought && isset($outcomeClass[$item['outcome']])): ?>
                        <span class="badge badge--<?= $outcomeClass[$item['outcome']] ?> item-list-view__outcome"><?= e(ChecklistRules::LABELS[$item['outcome']]) ?></span>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
    <?php endif; ?>

    <section class="panel" aria-labelledby="details-heading">
        <h2 id="details-heading">Details</h2>
        <dl class="details">
            <dt>Deadline</dt>
            <dd><?= e(local_time($request['deadline'], 'l j F Y, H:i')) ?></dd>

            <dt>Stores</dt>
            <dd><?= store_chips($request['stores'], $request['all_stores']) ?></dd>

            <?php if ($request['amount'] === null): ?>
                <!-- the estimate only until the payment is reported; then the amount paid replaces it -->
                <dt>Estimated total</dt>
                <dd><?= $request['estimated_total'] !== null ? e(euro($request['estimated_total'])) : '<span class="muted">not given</span>' ?></dd>
            <?php endif; ?>

            <?php if ($request['helper_name'] !== null): ?>
                <dt>Your helper</dt>
                <dd>
                    <?= e($request['helper_name']) ?>
                    <?php $helperRating = rating_text($request['helper_rating'], $request['helper_rating_count']); ?>
                    <span class="rating"><?= e($helperRating) ?></span>
                </dd>
            <?php endif; ?>

            <?php if ($request['amount'] !== null): ?>
                <dt>Amount paid</dt>
                <dd>
                    <?= e(euro($request['amount'])) ?>
                    <?php if ($request['amount_verified']): ?>
                        <span class="verified">✓ <?= e(verified_text($request['verified_by'])) ?></span>
                    <?php else: ?>
                        <span class="muted">– not verified, no points</span>
                    <?php endif; ?>
                </dd>
            <?php endif; ?>

            <dt>Who can see it</dt>
            <dd>
                <?php
                $audience = $request['visible_to_all'] ? ['Everyone'] : [];
                foreach ($request['groups'] as $groupName) {
                    $audience[] = 'Group: ' . $groupName;
                }
                ?>
                <?= e(implode(', ', $audience)) ?>
            </dd>
        </dl>

        <?php if ($request['status'] === RequestStatus::OPEN): ?>
            <div class="actions actions--split">
                <a class="button" href="/requests/<?= e((string) $request['id']) ?>/edit">Edit request</a>
                <!-- destructive, so quieter and apart from the main action -->
                <a class="button button--danger" href="/requests/<?= e((string) $request['id']) ?>/cancel">Cancel request</a>
            </div>
        <?php endif; ?>
    </section>
</div>
