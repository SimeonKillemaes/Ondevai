<?php
use OndeVai\Core\Csrf;
?>
<div class="card card--narrow">
    <h1>Disconnect Distill?</h1>
    <p>Distill will no longer see your accepted requests or send receipt lines for you.</p>
    <p class="muted">You can connect again from within Distill.</p>

    <form method="post" action="/profile/distill/disconnect" class="actions">
        <?= Csrf::field() ?>
        <button type="submit" class="button button--danger">Yes, disconnect</button>
        <a class="button button--secondary" href="/profile">No, stay connected</a>
    </form>
</div>
