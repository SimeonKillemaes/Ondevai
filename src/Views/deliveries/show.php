<?php
use OndeVai\Core\Csrf;
use OndeVai\Core\View;
use OndeVai\Services\ChecklistRules;
use OndeVai\Services\PointsService;
use OndeVai\Services\RequestStatus;
use OndeVai\Services\RequestValidator;
use OndeVai\Services\SimulatedContinenteGateway;

/** @var array<string, mixed> $delivery only for the helper who accepted it */
/** @var array<string, string> $errors */
/** @var array<string, string> $old */
/** @var list<array<string, mixed>> $ratings */
/** @var array<string, mixed> $receipt see partials/receipt-check */
/** @var string|null $receiptError */
/** @var array<string, mixed>|null $overview a passed receipt check (partials/receipt-overview) */

$editable = $delivery['status'] === RequestStatus::ACCEPTED;
$handled = ChecklistRules::handledCount($delivery['items']);
$total = count($delivery['items']);
$firstName = explode(' ', $delivery['requester_name'])[0];
$hasCard = $delivery['helper_card'] !== null;
// with one store there is nothing to choose
$chosenStore = $old['store'] ?? (count($delivery['stores']) === 1 ? (string) $delivery['stores'][0]['id'] : '');
?>
<p class="back-link"><a href="/deliveries">← My deliveries</a></p>

<div class="page-header">
    <h1>Delivery for <?= e($firstName) ?></h1>
    <p class="page-header__meta"><span class="badge badge--<?= e($delivery['status']) ?>"><?= e(RequestStatus::label($delivery['status'])) ?></span></p>
</div>

<!-- on phones the address card is at the bottom, so the essentials are repeated here -->
<p class="deliver-summary"><?= icon('pin') ?><span>Deliver to <strong><?= e($delivery['requester_name']) ?></strong> · <?= e($delivery['requester_address']) ?>, <?= e($delivery['requester_postcode']) ?></span></p>

<div class="detail-grid">
    <?php if ($overview !== null): ?>
        <?= View::render('partials/receipt-overview', [
            'overview' => $overview,
            'heading' => 'What you bought',
            'repayText' => $firstName . ' will repay ' . euro($overview['total']) . '.',
        ], null) ?>
    <?php else: ?>
    <section class="panel" aria-labelledby="checklist-heading">
        <h2 id="checklist-heading">Checklist</h2>
        <p class="muted"><?= e((string) $handled) ?> of <?= e((string) $total) ?> items handled</p>

        <?php if (isset($errors['checklist'])): ?>
            <p class="alert alert--error" role="alert"><?= e($errors['checklist']) ?></p>
        <?php endif; ?>

        <?php if ($editable): ?>
            <form method="post" action="/deliveries/<?= e((string) $delivery['id']) ?>/checklist" class="form">
                <?= Csrf::field() ?>
                <?php foreach ($delivery['items'] as $index => $item): ?>
                    <fieldset class="checklist-item"<?= isset($errors["items.$index"]) ? ' aria-describedby="items.' . $index . '-error"' : '' ?>>
                        <legend>
                            <span class="checklist-item__product"><?= e((string) $item['quantity']) ?> × <?= e($item['product']) ?></span>
                            <span class="checklist-item__meta"><?php if ($item['brand'] === null): ?>any brand<?php else: ?><?= e($item['brand']) ?> · <?= $item['rule'] === RequestValidator::RULE_ONLY_THIS_BRAND ? 'only this brand' : 'other brand is fine' ?><?php endif; ?></span>
                        </legend>
                        <div class="choices choices--inline">
                            <?php foreach (ChecklistRules::allowedOutcomes($item) as $outcome): ?>
                                <label class="choice">
                                    <input type="radio" name="outcome[<?= e((string) $index) ?>]" value="<?= e($outcome) ?>"<?= $item['outcome'] === $outcome ? ' checked' : '' ?>>
                                    <?= e(ChecklistRules::LABELS[$outcome]) ?>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <?= field_error($errors, "items.$index") ?>
                    </fieldset>
                <?php endforeach; ?>
                <!-- the main action until every item is handled; after that, reporting the payment is -->
                <button type="submit" class="button<?= $delivery['checklist_complete'] ? ' button--secondary' : '' ?>">Save checklist</button>
            </form>
        <?php else: ?>
            <ul class="item-list-view">
                <?php foreach ($delivery['items'] as $item): ?>
                    <li>
                        <span class="item-list-view__quantity"><?= e((string) $item['quantity']) ?> ×</span>
                        <span>
                            <strong><?= e($item['product']) ?></strong>
                            <?= $item['brand'] !== null ? '<span class="muted">(' . e($item['brand']) . ')</span>' : '' ?><br>
                            <span class="muted"><?= e(ChecklistRules::LABELS[$item['outcome']]) ?></span>
                        </span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <div class="stack">
        <?php
        // the card is highlighted when the helper has something to do in it now
        $actionNeeded = ($delivery['status'] === RequestStatus::ACCEPTED && $delivery['checklist_complete'])
            || $delivery['status'] === RequestStatus::BOUGHT
            || ($delivery['status'] === RequestStatus::DELIVERED && $delivery['requester_confirmed_at'] !== null);
        ?>
        <?= View::render('partials/receipt-check', [
            'receipt' => $receipt,
            'forHelper' => true,
            'checkAction' => '/deliveries/' . $delivery['id'] . '/receipt-check',
            'uploadAction' => '/deliveries/' . $delivery['id'] . '/receipt-upload',
            'uploadError' => $receiptError,
        ], null) ?>

        <section class="panel<?= $actionNeeded ? ' panel--highlight' : '' ?>" aria-labelledby="next-heading">
            <h2 id="next-heading">Next step</h2>

            <?php if ($delivery['status'] === RequestStatus::ACCEPTED && !$delivery['checklist_complete']): ?>
                <p>Mark every item, then pay at the till and report the payment here.</p>

            <?php elseif ($delivery['status'] === RequestStatus::ACCEPTED && $delivery['nothing_available']): ?>
                <p>Every item is skipped: the store had nothing from the list. There is nothing to pay or deliver.</p>
                <form method="post" action="/deliveries/<?= e((string) $delivery['id']) ?>/nothing-available">
                    <?= Csrf::field() ?>
                    <button type="submit" class="button">Close: nothing was available</button>
                </form>
                <p class="hint">Bought something after all? Change the checklist above.</p>

            <?php elseif ($delivery['status'] === RequestStatus::ACCEPTED): ?>
                <?php if ($hasCard): ?>
                    <p class="sim-label"><?= e(SimulatedContinenteGateway::LABEL) ?></p>
                    <p>Scan your Cartão Continente (…<?= e(substr((string) $delivery['helper_card'], -4)) ?>) at the till, then report the payment.</p>
                <?php else: ?>
                    <p>Pay at the till, then report the payment here.</p>
                    <p class="alert alert--notice">You have no Cartão Continente linked: not verified – no points for this delivery.</p>
                <?php endif; ?>

                <?php if ($errors !== [] && !isset($errors['checklist'])): ?>
                    <p class="alert alert--error" role="alert"><?= e($errors['payment'] ?? 'Please correct the fields marked below.') ?></p>
                <?php endif; ?>

                <form method="post" action="/deliveries/<?= e((string) $delivery['id']) ?>/payment" class="form" novalidate>
                    <?= Csrf::field() ?>
                    <div class="field">
                        <label for="store">Store where you paid</label>
                        <select id="store" name="store"<?= error_attrs($errors, 'store') ?>>
                            <?php if (count($delivery['stores']) > 1): ?>
                                <option value="">Choose the store</option>
                            <?php endif; ?>
                            <?php foreach ($delivery['stores'] as $store): ?>
                                <option value="<?= e((string) $store['id']) ?>"<?= $chosenStore === (string) $store['id'] ? ' selected' : '' ?>><?= e($store['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <?= field_error($errors, 'store') ?>
                    </div>

                    <div class="field">
                        <label for="amount">Amount paid in €</label>
                        <input id="amount" name="amount" type="text" inputmode="decimal" placeholder="e.g. 23,47" class="input--short"
                               value="<?= e($old['amount'] ?? '') ?>"<?= error_attrs($errors, 'amount') ?>>
                        <?= field_error($errors, 'amount') ?>
                    </div>

                    <?php if ($hasCard): ?>
                        <fieldset class="form-section"<?= isset($errors['card_scanned']) ? ' aria-describedby="card_scanned-error"' : '' ?>>
                            <legend class="legend--plain">Did you scan your Cartão Continente at the till?</legend>
                            <div class="choices choices--inline">
                                <label class="choice">
                                    <input type="radio" name="card_scanned" value="yes"<?= ($old['card_scanned'] ?? '') === 'yes' ? ' checked' : '' ?>> Yes
                                </label>
                                <label class="choice">
                                    <input type="radio" name="card_scanned" value="no"<?= ($old['card_scanned'] ?? '') === 'no' ? ' checked' : '' ?>> No, I forgot
                                </label>
                            </div>
                            <?= field_error($errors, 'card_scanned') ?>
                        </fieldset>
                    <?php endif; ?>

                    <button type="submit" class="button">Report payment</button>
                </form>

            <?php elseif ($delivery['status'] === RequestStatus::BOUGHT): ?>
                <p>
                    Paid <?= e(euro($delivery['amount'])) ?>
                    <?php if ($delivery['amount_verified']): ?>
                        <span class="verified">✓ <?= e(verified_text($delivery['verified_by'])) ?></span>
                    <?php else: ?>
                        <span class="muted">– not verified, no points</span>
                    <?php endif; ?>
                </p>
                <p>Bring the shopping to <?= e($firstName) ?>, then mark it as delivered.</p>
                <form method="post" action="/deliveries/<?= e((string) $delivery['id']) ?>/delivered">
                    <?= Csrf::field() ?>
                    <button type="submit" class="button">Mark as delivered</button>
                </form>

            <?php elseif ($delivery['status'] === RequestStatus::DELIVERED): ?>
                <p>Delivered on <?= e(local_time($delivery['delivered_at'], 'l j F, H:i')) ?>. Paid <?= e(euro($delivery['amount'])) ?><?= e($delivery['amount_verified'] ? ' (' . verified_text($delivery['verified_by']) . ')' : ' (not verified)') ?>.</p>
                <?php if ($delivery['requester_confirmed_at'] === null): ?>
                    <p class="muted"><?= e($firstName) ?> now pays you back. After that, you confirm here.</p>
                <?php else: ?>
                    <p><?= e($firstName) ?> confirmed paying you <?= e(euro($delivery['amount'])) ?>. Did the payment arrive?</p>
                    <form method="post" action="/deliveries/<?= e((string) $delivery['id']) ?>/payment-received">
                        <?= Csrf::field() ?>
                        <button type="submit" class="button">Payment received</button>
                    </form>
                <?php endif; ?>

            <?php elseif ($delivery['status'] === RequestStatus::CLOSED): ?>
                <p>Closed: <?= e($firstName) ?> paid you back.</p>
                <?php if ($delivery['points_result'] !== null): ?>
                    <p class="points-result<?= $delivery['points_result'] === PointsService::CREDITED ? ' points-result--credited' : '' ?>">
                        <?= e(PointsService::message($delivery['points_result'], $firstName)) ?>
                    </p>
                <?php endif; ?>
                <a href="/rewards">See your rewards</a>

            <?php elseif ($delivery['status'] === RequestStatus::CANCELLED && ($delivery['cancel_reason'] ?? null) === 'nothing_available'): ?>
                <p>Closed: nothing was available. No payment and no points.</p>

            <?php else: ?>
                <p>This delivery is finished.</p>
            <?php endif; ?>
        </section>

        <?php if ($delivery['status'] === RequestStatus::CLOSED): ?>
            <?= View::render('partials/rating', [
                'ratings' => $ratings,
                'viewerId' => (int) $delivery['helper_id'],
                'otherFirstName' => $firstName,
                'action' => '/deliveries/' . $delivery['id'] . '/rating',
                'errors' => $errors,
                'old' => $old,
            ], null) ?>
        <?php endif; ?>

        <section class="panel" aria-labelledby="deliver-heading">
            <h2 id="deliver-heading">Deliver to</h2>
            <p class="address">
                <strong><?= e($delivery['requester_name']) ?></strong>
                <span class="rating"><?= e(rating_text($delivery['requester_rating'], $delivery['requester_rating_count'])) ?></span><br>
                <?= e($delivery['requester_address']) ?><br>
                <?= e($delivery['requester_postcode']) ?>
            </p>
            <dl class="details">
                <dt>Request code</dt>
                <dd><span class="code"><?= e($delivery['request_code']) ?></span> <span class="muted">(MB Way description)</span></dd>

                <dt>Deadline</dt>
                <dd><?= e(local_time($delivery['deadline'], 'l j F Y, H:i')) ?></dd>

                <dt>Buy at</dt>
                <dd><?= store_chips(array_column($delivery['stores'], 'name'), $delivery['all_stores']) ?></dd>

                <?php if ($delivery['amount'] === null): ?>
                    <!-- the estimate helps while shopping; after paying, the amount paid replaces it -->
                    <dt>Estimated total</dt>
                    <dd><?= $delivery['estimated_total'] !== null ? e(euro($delivery['estimated_total'])) : '<span class="muted">no estimate</span>' ?></dd>
                <?php else: ?>
                    <dt>Amount paid</dt>
                    <dd>
                        <?= e(euro($delivery['amount'])) ?>
                        <?= $delivery['amount_verified'] ? '<span class="verified">✓ ' . e(verified_text($delivery['verified_by'])) . '</span>' : '<span class="muted">– not verified</span>' ?>
                    </dd>
                <?php endif; ?>
            </dl>
        </section>
    </div>
</div>
