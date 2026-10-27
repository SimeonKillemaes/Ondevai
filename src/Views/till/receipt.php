<?php
/** @var array<string, mixed> $receipt */
?>
<div class="card card--narrow till">
    <p class="till__label">Continente till – simulation</p>
    <h1>Payment registered</h1>

    <dl class="details receipt">
        <dt>Amount</dt>
        <dd class="receipt__amount"><?= e(euro($receipt['amount'])) ?></dd>

        <dt>Store</dt>
        <dd><?= e($receipt['store_name']) ?></dd>

        <dt>Request code</dt>
        <dd><span class="code"><?= e($receipt['request_code']) ?></span></dd>

        <dt>Card</dt>
        <dd>ending in <?= e(substr((string) $receipt['card_number'], -4)) ?></dd>

        <dt>Paid at</dt>
        <dd><?= e(local_time($receipt['paid_at'], 'l j F Y, H:i')) ?></dd>
    </dl>

    <p class="verified">✓ The amount is verified by Continente.</p>
    <a class="button" href="/tasks/<?= e((string) $receipt['request_id']) ?>">Back to your task</a>
</div>
