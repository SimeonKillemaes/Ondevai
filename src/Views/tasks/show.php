<?php
use OndeVai\Core\Csrf;
use OndeVai\Services\ChecklistRules;
use OndeVai\Services\RequestStatus;
use OndeVai\Services\RequestValidator;

/** @var array<string, mixed> $task only for the helper who accepted it */
/** @var array<string, string> $errors */
/** @var array<string, string> $old */

$editable = $task['status'] === RequestStatus::ACCEPTED;
$handled = ChecklistRules::handledCount($task['items']);
$total = count($task['items']);
$firstName = explode(' ', $task['requester_name'])[0];
?>
<p class="back-link"><a href="/tasks">← My tasks</a></p>

<div class="page-header">
    <h1>Task for <?= e($firstName) ?></h1>
    <p><span class="badge badge--<?= e($task['status']) ?>"><?= e(RequestStatus::label($task['status'])) ?></span></p>
</div>

<div class="detail-grid">
    <section class="panel" aria-labelledby="checklist-heading">
        <h2 id="checklist-heading">Checklist</h2>
        <p class="muted"><?= e((string) $handled) ?> of <?= e((string) $total) ?> items handled</p>

        <?php if (isset($errors['checklist'])): ?>
            <p class="alert alert--error" role="alert"><?= e($errors['checklist']) ?></p>
        <?php endif; ?>

        <?php if ($editable): ?>
            <form method="post" action="/tasks/<?= e((string) $task['id']) ?>/checklist" class="form">
                <?= Csrf::field() ?>
                <?php foreach ($task['items'] as $index => $item): ?>
                    <fieldset class="checklist-item"<?= isset($errors["items.$index"]) ? ' aria-describedby="items.' . $index . '-error"' : '' ?>>
                        <legend>
                            <?= e((string) $item['quantity']) ?> × <?= e($item['product']) ?>
                            <span class="muted">
                                · <?php if ($item['brand'] === null): ?>any brand<?php else: ?><?= e($item['brand']) ?>, <?= $item['rule'] === RequestValidator::RULE_ONLY_THIS_BRAND ? 'only this brand' : 'other brand is fine' ?><?php endif; ?>
                            </span>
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
                <button type="submit" class="button button--secondary">Save checklist</button>
            </form>
        <?php else: ?>
            <ul class="item-list-view">
                <?php foreach ($task['items'] as $item): ?>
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

    <div class="stack">
        <section class="panel" aria-labelledby="deliver-heading">
            <h2 id="deliver-heading">Deliver to</h2>
            <p class="address">
                <strong><?= e($task['requester_name']) ?></strong><br>
                <?= e($task['requester_address']) ?><br>
                <?= e($task['requester_postcode']) ?>
            </p>
            <dl class="details">
                <dt>Request code (for the till)</dt>
                <dd><span class="code code--large"><?= e($task['request_code']) ?></span></dd>

                <dt>Deadline</dt>
                <dd><?= e(local_time($task['deadline'], 'l j F Y, H:i')) ?></dd>

                <dt>Buy at</dt>
                <dd><?= e(implode(', ', $task['stores'])) ?></dd>

                <dt>Estimated total</dt>
                <dd><?= $task['estimated_total'] !== null ? e(euro($task['estimated_total'])) : '<span class="muted">no estimate</span>' ?></dd>
            </dl>
        </section>

        <section class="panel" aria-labelledby="next-heading">
            <h2 id="next-heading">Next step</h2>

            <?php if ($task['status'] === RequestStatus::ACCEPTED && !$task['checklist_complete']): ?>
                <p>Mark every item as bought, other brand taken or skipped. Then you can pay.</p>

            <?php elseif ($task['status'] === RequestStatus::ACCEPTED && $task['helper_card'] !== null): ?>
                <p>Pay at the Continente till with your Cartão Continente. The till confirms the amount, so it is verified.</p>
                <a class="button" href="/till?code=<?= e($task['request_code']) ?>">Go to the till</a>

            <?php elseif ($task['status'] === RequestStatus::ACCEPTED): ?>
                <p>You have no Cartão Continente linked, so enter the amount you paid yourself.</p>
                <p class="alert alert--notice">Not verified – no points for this delivery.</p>
                <?php if (isset($errors['amount'])): ?>
                    <p class="alert alert--error" role="alert">Please correct the amount.</p>
                <?php endif; ?>
                <form method="post" action="/tasks/<?= e((string) $task['id']) ?>/amount" class="form" novalidate>
                    <?= Csrf::field() ?>
                    <div class="field">
                        <label for="amount">Amount paid in €</label>
                        <input id="amount" name="amount" type="text" inputmode="decimal" placeholder="e.g. 23,47" class="input--short"
                               value="<?= e($old['amount'] ?? '') ?>"<?= error_attrs($errors, 'amount') ?>>
                        <?= field_error($errors, 'amount') ?>
                    </div>
                    <button type="submit" class="button">Save amount</button>
                </form>

            <?php elseif ($task['status'] === RequestStatus::BOUGHT): ?>
                <p>
                    Paid <?= e(euro($task['amount'])) ?>
                    <?php if ($task['amount_verified']): ?>
                        <span class="verified">✓ verified by Continente</span>
                    <?php else: ?>
                        <span class="muted">– not verified, no points</span>
                    <?php endif; ?>
                </p>
                <p>Bring the shopping to <?= e($firstName) ?>, then mark it as delivered.</p>
                <form method="post" action="/tasks/<?= e((string) $task['id']) ?>/delivered">
                    <?= Csrf::field() ?>
                    <button type="submit" class="button">Mark as delivered</button>
                </form>

            <?php elseif ($task['status'] === RequestStatus::DELIVERED): ?>
                <p>Delivered on <?= e(local_time($task['delivered_at'], 'l j F, H:i')) ?>. Paid <?= e(euro($task['amount'])) ?><?= $task['amount_verified'] ? ' (verified by Continente)' : ' (not verified)' ?>.</p>
                <p class="muted"><?= e($firstName) ?> now pays you back by MB Way or in cash.</p>

            <?php else: ?>
                <p>This task is finished.</p>
            <?php endif; ?>
        </section>
    </div>
</div>
