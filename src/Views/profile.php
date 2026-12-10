<?php
use OndeVai\Core\Csrf;
use OndeVai\Services\PointsService;

/** @var array<string, mixed> $user */
/** @var array{average: ?string, count: int} $rating */
/** @var int $balance */
/** @var list<array{id: int, name: string}> $stores */
/** @var array<string, string> $old */
/** @var array<string, string> $errors */
/** @var array<string, string> $cardOld */
/** @var array<string, string> $cardErrors */
/** @var array{connection_id: string, created_at: string}|null $distill the Distill connection (US-29/30) */
?>
<div class="page-header">
    <h1>Your profile</h1>
    <p class="muted">Logged in as <?= e($user['email']) ?></p>
    <ul class="chips" aria-label="Your activity">
        <li class="chip"><?= icon('star') ?><span>Your rating: <?= e(rating_text($rating['average'], $rating['count'])) ?></span></li>
        <li><a class="chip chip--link" href="/rewards"><?= icon('basket') ?><?= e(number_format($balance)) ?> points (<?= e(PointsService::inEuros($balance)) ?>)</a></li>
        <li><a class="chip chip--link" href="/groups"><?= icon('people') ?>My groups</a></li>
    </ul>
</div>

<div class="profile-grid">
<section class="panel" aria-labelledby="details-heading">
    <h2 id="details-heading">Your details</h2>

    <?= error_summary($errors, ['name', 'address', 'postcode', 'home_store_id']) ?>

    <form method="post" action="/profile" class="form" novalidate>
        <?= Csrf::field() ?>

        <div class="field">
            <label for="name">Name</label>
            <input id="name" name="name" type="text" autocomplete="name" required
                   value="<?= e($old['name'] ?? '') ?>"<?= error_attrs($errors, 'name') ?>>
            <?= field_error($errors, 'name') ?>
        </div>

        <div class="field">
            <label for="address">Street address</label>
            <input id="address" name="address" type="text" autocomplete="street-address" required
                   value="<?= e($old['address'] ?? '') ?>"<?= error_attrs($errors, 'address') ?>>
            <p class="hint">Only your helper sees it.</p>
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
                    <?php foreach ($stores as $store): ?>
                        <option value="<?= e((string) $store['id']) ?>"<?= ($old['home_store_id'] ?? '') === (string) $store['id'] ? ' selected' : '' ?>>
                            <?= e($store['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <?= field_error($errors, 'home_store_id') ?>
            </div>
        </div>

        <button type="submit" class="button">Save details</button>
    </form>
</section>

<section class="panel" aria-labelledby="card-heading">
    <h2 id="card-heading">Cartão Continente</h2>

    <?php if ($user['card_number'] !== null): ?>
        <!-- a loyalty card, not a bank card: shown in full (only to its owner), in groups of four so it is easy to check -->
        <p>Linked: card <strong class="card-number"><?= e(trim(chunk_split((string) $user['card_number'], 4, ' '))) ?></strong>, phone <?= e($user['phone']) ?>.</p>
        <p class="muted">Verified purchases with this card earn you points.</p>
        <form method="post" action="/profile/card/remove">
            <?= Csrf::field() ?>
            <button type="submit" class="button button--secondary">Remove card</button>
        </form>
    <?php else: ?>
        <p class="muted">Link your card to earn points for verified deliveries.</p>

        <?= error_summary($cardErrors) ?>

        <form method="post" action="/profile/card" class="form" novalidate>
            <?= Csrf::field() ?>

            <div class="field">
                <label for="card_number">Card number (13 digits)</label>
                <input id="card_number" name="card_number" type="text" inputmode="numeric" autocomplete="off" required
                       value="<?= e($cardOld['card_number'] ?? '') ?>"<?= error_attrs($cardErrors, 'card_number') ?>>
                <?= field_error($cardErrors, 'card_number') ?>
            </div>

            <div class="field">
                <label for="phone">Phone number (with country code)</label>
                <input id="phone" name="phone" type="tel" autocomplete="tel" required class="input--short"
                       placeholder="+351 912 345 678"
                       value="<?= e($cardOld['phone'] ?? '') ?>"<?= error_attrs($cardErrors, 'phone') ?>>
                <?= field_error($cardErrors, 'phone') ?>
            </div>

            <button type="submit" class="button">Link card</button>
        </form>
    <?php endif; ?>
</section>

<section class="panel" aria-labelledby="distill-heading">
    <h2 id="distill-heading">Distill</h2>

    <?php if ($distill !== null): ?>
        <p>Connected to Distill since <strong><?= e(local_time($distill['created_at'], 'j M Y')) ?></strong>.</p>
        <p class="muted">Distill can see the requests you accepted and send receipt lines for them.</p>
        <a class="button button--danger" href="/profile/distill/disconnect">Disconnect</a>
    <?php else: ?>
        <p class="muted">Not connected. You connect from within Distill: tap "Connect OndeVai" there.</p>
    <?php endif; ?>
</section>
</div>
