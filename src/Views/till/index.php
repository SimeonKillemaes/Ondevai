<?php
use OndeVai\Core\Csrf;

/** @var array{store: string, code: string, card_number: string, amount: string} $input */
/** @var array<string, string> $errors */
/** @var list<array{id: int, name: string}> $stores */
?>
<div class="card card--narrow till">
    <p class="till__label">Continente till – simulation</p>
    <h1>Pay at the till</h1>
    <p class="muted">This page plays the part of the till in a Continente store. OndeVai has no access to Continente's real systems.</p>

    <?php if ($errors !== []): ?>
        <p class="alert alert--error" role="alert">The till refused the payment. See the messages below.</p>
    <?php endif; ?>

    <form method="post" action="/till" class="form" novalidate>
        <?= Csrf::field() ?>

        <div class="field">
            <label for="store">Store</label>
            <select id="store" name="store"<?= error_attrs($errors, 'store') ?>>
                <option value="">Choose the store</option>
                <?php foreach ($stores as $store): ?>
                    <option value="<?= e((string) $store['id']) ?>"<?= $input['store'] === (string) $store['id'] ? ' selected' : '' ?>><?= e($store['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <?= field_error($errors, 'store') ?>
        </div>

        <div class="field">
            <label for="code">Request code</label>
            <input id="code" name="code" type="text" autocomplete="off" maxlength="12" class="input--short input--code"
                   value="<?= e($input['code']) ?>"<?= error_attrs($errors, 'code') ?>>
            <?= field_error($errors, 'code') ?>
        </div>

        <div class="field">
            <label for="card_number">Cartão Continente number</label>
            <input id="card_number" name="card_number" type="text" inputmode="numeric" autocomplete="off"
                   value="<?= e($input['card_number']) ?>"<?= error_attrs($errors, 'card_number') ?>>
            <?= field_error($errors, 'card_number') ?>
        </div>

        <div class="field">
            <label for="amount">Amount in €</label>
            <input id="amount" name="amount" type="text" inputmode="decimal" placeholder="e.g. 23,47" class="input--short"
                   value="<?= e($input['amount']) ?>"<?= error_attrs($errors, 'amount') ?>>
            <?= field_error($errors, 'amount') ?>
        </div>

        <button type="submit" class="button">Pay</button>
    </form>
</div>
