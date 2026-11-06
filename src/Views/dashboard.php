<?php
use OndeVai\Services\PointsService;

/** @var string $firstName */
/** @var int $balance */
/** @var array{average: ?string, count: int} $rating */

$today = (new DateTimeImmutable('now', new DateTimeZone('Europe/Lisbon')))->format('l j F');
?>
<div class="page-header">
    <p class="eyebrow"><?= e($today) ?></p>
    <h1>Hello, <?= e($firstName) ?></h1>
    <p class="muted">What would you like to do today?</p>
</div>

<div class="dashboard">
    <section class="action-tiles" aria-label="Main actions">
        <a class="action-tile action-tile--primary" href="/requests/new">
            <span class="action-tile__icon"><?= icon('basket') ?></span>
            <span class="action-tile__title">Need something from Continente?</span>
            <span class="action-tile__text">Post your shopping list and a neighbour who is going anyway brings it along.</span>
            <span class="action-tile__cta">New request <?= icon('arrow') ?></span>
        </a>
        <a class="action-tile" href="/bring-along">
            <span class="action-tile__icon"><?= icon('route') ?></span>
            <span class="action-tile__title">Going to Continente?</span>
            <span class="action-tile__text">Take a neighbour's list along and earn points for every verified delivery.</span>
            <span class="action-tile__cta">Bring along a list <?= icon('arrow') ?></span>
        </a>
    </section>

    <section class="dashboard__stats" aria-label="Your points and rating">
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
    </section>

    <nav class="dashboard__shortcuts" aria-labelledby="shortcuts-heading">
        <h2 id="shortcuts-heading" class="section-title">Shortcuts</h2>
        <ul class="shortcut-list">
            <li><a class="shortcut" href="/requests"><?= icon('list') ?><span class="shortcut__label">My requests</span><span class="shortcut__hint">Lists you posted</span></a></li>
            <li><a class="shortcut" href="/deliveries"><?= icon('box') ?><span class="shortcut__label">My deliveries</span><span class="shortcut__hint">Lists you bring along</span></a></li>
            <li><a class="shortcut" href="/rewards"><?= icon('star') ?><span class="shortcut__label">Rewards</span><span class="shortcut__hint">Points history</span></a></li>
            <li><a class="shortcut" href="/groups"><?= icon('people') ?><span class="shortcut__label">My groups</span><span class="shortcut__hint">Neighbours you trust</span></a></li>
            <li><a class="shortcut" href="/groups/search"><?= icon('search') ?><span class="shortcut__label">Find public groups</span><span class="shortcut__hint">Join a group by name</span></a></li>
        </ul>
    </nav>
</div>
