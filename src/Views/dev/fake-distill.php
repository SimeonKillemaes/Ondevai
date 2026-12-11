<?php
use OndeVai\Core\Csrf;

/** @var array<string, mixed> $session */
/** @var list<array<string, mixed>> $requests in the shape of 3.1 */
?>
<div class="page-header">
    <p class="eyebrow">Fake Distill – development only</p>
    <h1>Upload receipt (pretend)</h1>
    <p class="page-header__meta">This page stands in for Distill's guest page. It only exists with DISTILL_CLIENT=fake.</p>
</div>

<section class="panel" aria-labelledby="fake-heading">
    <h2 id="fake-heading">Session <span class="code"><?= e($session['session_id']) ?></span></h2>

    <?php if ($requests === []): ?>
        <p>None of the requests in this session is still accepted.</p>
    <?php else: ?>
        <p>"Send" sends a pretend receipt for the request you came from: item 1 bought, item 2 another brand (or bought by weight), the rest not available.</p>
        <ul>
            <?php foreach ($requests as $request): ?>
                <li><span class="code"><?= e($request['code']) ?></span> for <?= e($request['requesterFirstName']) ?> · <?= e((string) count($request['items'])) ?> items</li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <form method="post" action="/dev/fake-distill/guest/<?= e($session['session_id']) ?>" class="actions">
        <?= Csrf::field() ?>
        <button type="submit" name="action" value="send" class="button">Send</button>
        <button type="submit" name="action" value="not_accepted" class="button button--secondary">Send a receipt from before acceptance</button>
        <button type="submit" name="action" value="expire" class="button button--secondary">Let time run out</button>
        <button type="submit" name="action" value="cancel" class="button button--ghost">Leave (back button)</button>
    </form>
</section>
