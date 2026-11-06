<?php
use OndeVai\Core\Auth;

/** @var int $status */
/** @var string $message */

// A title that says what happened, instead of one "Something went wrong" for everything
$titles = [
    404 => "We can't find this page",
    405 => 'This action is not possible here',
    419 => 'This form has expired',
    503 => 'OndeVai is not available right now',
];
$heading = $titles[$status] ?? 'Something went wrong';
$home = Auth::check() ? ['/dashboard', 'Go to your dashboard'] : ['/', 'Back to the home page'];
?>
<div class="card card--narrow error-page">
    <span class="error-page__icon"><?= icon('compass') ?></span>
    <h1><?= e($heading) ?></h1>
    <p><?= e($message) ?></p>
    <p class="muted">Error code <?= e((string) $status) ?></p>
    <p class="actions"><a class="button" href="<?= e($home[0]) ?>"><?= e($home[1]) ?></a></p>
</div>
