<?php
use OndeVai\Core\Csrf;

/** @var list<array{id: int, name: string}> $stores */
/** @var array<string, string> $old */
/** @var array<string, string> $errors */
?>
<div class="card card--narrow">
    <h1>Create an account</h1>
    <p class="muted card__intro">Ask for groceries or bring them along for your neighbours.</p>

    <?= error_summary($errors, ['name', 'email', 'password', 'address', 'postcode', 'home_store_id']) ?>

    <form method="post" action="/register" class="form" novalidate>
        <?= Csrf::field() ?>

        <div class="field">
            <label for="name">Name</label>
            <input id="name" name="name" type="text" autocomplete="name" required
                   value="<?= e($old['name'] ?? '') ?>"<?= error_attrs($errors, 'name') ?>>
            <?= field_error($errors, 'name') ?>
        </div>

        <div class="field">
            <label for="email">Email</label>
            <input id="email" name="email" type="email" autocomplete="email" required
                   value="<?= e($old['email'] ?? '') ?>"<?= error_attrs($errors, 'email') ?>>
            <?= field_error($errors, 'email') ?>
        </div>

        <div class="field">
            <label for="password">Password (at least 5 characters)</label>
            <input id="password" name="password" type="password" autocomplete="new-password" required minlength="5"
                   <?= error_attrs($errors, 'password') ?>>
            <?= field_error($errors, 'password') ?>
        </div>

        <div class="field">
            <label for="address">Street address</label>
            <input id="address" name="address" type="text" autocomplete="street-address" required
                   value="<?= e($old['address'] ?? '') ?>"<?= error_attrs($errors, 'address') ?>>
            <p class="hint">Only the neighbour who accepts your request will see it.</p>
            <?= field_error($errors, 'address') ?>
        </div>

        <div class="field-row">
            <div class="field">
                <label for="postcode">Postcode</label>
                <input id="postcode" name="postcode" type="text" autocomplete="postal-code" inputmode="numeric"
                       placeholder="4450-068" maxlength="8" data-postcode required class="input--short"
                       value="<?= e($old['postcode'] ?? '') ?>"<?= error_attrs($errors, 'postcode') ?>>
                <?= field_error($errors, 'postcode') ?>
            </div>

            <div class="field">
                <label for="home_store_id">My usual Continente</label>
                <select id="home_store_id" name="home_store_id" required<?= error_attrs($errors, 'home_store_id') ?>>
                    <option value="">Choose a store</option>
                    <?php foreach ($stores as $store): ?>
                        <option value="<?= e((string) $store['id']) ?>"<?= ($old['home_store_id'] ?? '') === (string) $store['id'] ? ' selected' : '' ?>>
                            <?= e($store['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?= field_error($errors, 'home_store_id') ?>
            </div>
        </div>

        <button type="submit" class="button">Create account</button>
    </form>

    <p class="card__footer">Already have an account? <a href="/login">Log in</a></p>
</div>
