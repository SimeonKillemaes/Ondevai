<?php
/** @var int $status */
/** @var string $message */
?>
<h1>Something went wrong</h1>
<p><?= e($message) ?></p>
<p class="muted">Error code <?= e((string) $status) ?></p>
<p><a class="button" href="/">Back to the home page</a></p>
