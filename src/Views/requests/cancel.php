<?php
use OndeVai\Core\Csrf;

/** @var array<string, mixed> $request */
$itemCount = count($request['items']);
?>
<div class="card card--narrow">
    <h1>Cancel this request?</h1>
    <p>
        Request <span class="code"><?= e($request['request_code']) ?></span> with <?= e((string) $itemCount) ?>
        <?= $itemCount === 1 ? 'item' : 'items' ?> will disappear for your neighbours. This cannot be undone.
    </p>

    <form method="post" action="/requests/<?= e((string) $request['id']) ?>/cancel" class="actions">
        <?= Csrf::field() ?>
        <button type="submit" class="button">Yes, cancel request</button>
        <a class="button button--secondary" href="/requests/<?= e((string) $request['id']) ?>">No, keep it</a>
    </form>
</div>
