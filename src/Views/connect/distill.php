<?php
use OndeVai\Core\Csrf;

/** @var string $email the logged-in user's email */
/** @var string $state from Distill, passed back unchanged */
/** @var string $returnUrl Distill's callback page (already checked) */
?>
<div class="card card--narrow">
    <p class="eyebrow">Distill</p>
    <h1>Connect your Distill account?</h1>
    <p>You are logged in as <strong><?= e($email) ?></strong>.</p>

    <p>Distill will be able to:</p>
    <ul>
        <li>see the requests you have accepted as a helper;</li>
        <li>send the receipt lines for those requests to OndeVai.</li>
    </ul>
    <p class="muted">You can disconnect at any time on your profile.</p>

    <form method="post" action="/connect/distill" class="actions">
        <?= Csrf::field() ?>
        <input type="hidden" name="state" value="<?= e($state) ?>">
        <input type="hidden" name="returnUrl" value="<?= e($returnUrl) ?>">
        <button type="submit" name="decision" value="confirm" class="button">Confirm</button>
        <button type="submit" name="decision" value="cancel" class="button button--secondary">Cancel</button>
    </form>
</div>
