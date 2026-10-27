<?php
/** @var string $firstName */
?>
<div class="page-header">
    <h1>Hello, <?= e($firstName) ?></h1>
    <p class="muted">Welcome to OndeVai.</p>
</div>

<section class="panel">
    <h2>Need something from Continente?</h2>
    <p>Post your shopping list and a neighbour who is going anyway can bring it along.</p>
    <div class="actions">
        <a class="button" href="/requests/new">New request</a>
        <a class="button button--secondary" href="/requests">My requests</a>
    </div>
</section>
