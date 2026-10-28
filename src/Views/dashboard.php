<?php
use OndeVai\Services\PointsService;

/** @var string $firstName */
/** @var int $balance */
/** @var array{average: ?string, count: int} $rating */
?>
<div class="page-header">
    <h1>Hello, <?= e($firstName) ?></h1>
    <p class="muted">Welcome to OndeVai.</p>
</div>

<div class="stats">
    <a class="stat" href="/rewards">
        <span class="stat__label">Your points</span>
        <span class="stat__value"><?= e(number_format($balance)) ?></span>
        <span class="stat__note">= <?= e(PointsService::inEuros($balance)) ?> discount (simulation)</span>
    </a>
    <a class="stat" href="/profile">
        <span class="stat__label">Your rating</span>
        <span class="stat__value"><?= $rating['average'] !== null ? '★ ' . e(number_format((float) $rating['average'], 1)) : '–' ?></span>
        <span class="stat__note"><?= $rating['count'] === 0 ? 'no ratings yet' : e((string) $rating['count']) . ($rating['count'] === 1 ? ' rating' : ' ratings') ?></span>
    </a>
</div>

<div class="profile-grid">
    <section class="panel">
        <h2>Need something from Continente?</h2>
        <p>Post your shopping list and a neighbour who is going anyway can bring it along.</p>
        <div class="actions">
            <a class="button" href="/requests/new">New request</a>
            <a class="button button--secondary" href="/requests">My requests</a>
        </div>
    </section>

    <section class="panel">
        <h2>Going to Continente?</h2>
        <p>Take a neighbour's list along and earn points.</p>
        <div class="actions">
            <a class="button" href="/bring-along">Bring along a list</a>
            <a class="button button--secondary" href="/deliveries">My deliveries</a>
            <a class="button button--secondary" href="/rewards">Rewards</a>
        </div>
    </section>

    <section class="panel panel--full">
        <h2>Your groups</h2>
        <p>Share requests only with neighbours you trust: your building, your street or your club.</p>
        <div class="actions">
            <a class="button" href="/groups">My groups</a>
            <a class="button button--secondary" href="/groups/search">Find public groups</a>
        </div>
    </section>
</div>
