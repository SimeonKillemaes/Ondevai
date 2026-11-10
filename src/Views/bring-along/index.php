<?php
use OndeVai\Services\Distance;
use OndeVai\Services\FeedRules;

/** @var array<string, mixed> $store the store the helper is going to */
/** @var list<array{id: int, name: string}> $stores */
/** @var string $tab */
/** @var list<array<string, mixed>> $requests */
/** @var array<string, int> $counts */

$tabs = [
    FeedRules::TAB_GROUPS => 'My groups',
    FeedRules::TAB_ALL => 'All open requests',
];
$storeId = (string) $store['id'];
?>
<div class="page-header">
    <h1>Lists to bring along</h1>
    <p class="muted">Going to Continente anyway? Take a neighbour's list along.</p>
</div>

<form method="get" action="/bring-along" class="toolbar toolbar--card">
    <input type="hidden" name="tab" value="<?= e($tab) ?>">
    <div class="field">
        <label for="store">I am going to</label>
        <select id="store" name="store" data-auto-submit>
            <?php foreach ($stores as $option): ?>
                <option value="<?= e((string) $option['id']) ?>"<?= (string) $option['id'] === $storeId ? ' selected' : '' ?>><?= e($option['name']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <!-- only needed without JavaScript: with JavaScript the list updates as soon as a store is chosen -->
    <button type="submit" class="button button--secondary" data-hide-with-js>Show requests</button>
</form>

<nav class="tabs" aria-label="Which requests">
    <?php foreach ($tabs as $key => $label): ?>
        <a class="tabs__tab" href="/bring-along?store=<?= e($storeId) ?>&amp;tab=<?= e($key) ?>"<?= $key === $tab ? ' aria-current="page"' : '' ?>>
            <?= e($label) ?> <span class="tabs__count"><?= e((string) $counts[$key]) ?><span class="visually-hidden"> <?= $counts[$key] === 1 ? 'request' : 'requests' ?></span></span>
        </a>
    <?php endforeach; ?>
</nav>

<?php if ($requests === []): ?>
    <?= \OndeVai\Core\View::render('partials/empty-state', [
        'icon' => 'basket',
        'title' => 'Nothing to bring along here right now',
        'text' => ($tab === FeedRules::TAB_GROUPS
            ? 'No open requests from your groups for ' . $store['name'] . ' right now.'
            : 'No open requests for ' . $store['name'] . ' right now.') . ' Try another store.',
    ], null) ?>
<?php else: ?>
    <ul class="request-list">
        <?php foreach ($requests as $request): ?>
            <li>
                <a class="request-card" href="/bring-along/requests/<?= e((string) $request['id']) ?>?store=<?= e($storeId) ?>">
                    <span class="request-card__top">
                        <span class="request-card__distance"><?= icon('pin') ?><?= e(Distance::label($request['distance_km'])) ?> from <?= e($store['name']) ?></span>
                        <?php $rating = rating_text($request['requester_rating'], $request['requester_rating_count']); ?>
                        <span class="rating"><?= e($rating) ?></span>
                    </span>
                    <span class="request-card__title">
                        <?= e($request['requester_first_name']) ?> ·
                        <?= e((string) $request['item_count']) ?> <?= (int) $request['item_count'] === 1 ? 'item' : 'items' ?> ·
                        <?= $request['estimated_total'] !== null ? 'about ' . e(euro($request['estimated_total'])) : 'no estimate' ?>
                    </span>
                    <span class="request-card__meta"><?= icon('clock') ?>Deadline: <?= e(local_time($request['deadline'])) ?></span>
                    <span class="request-card__meta"><?= icon('store') ?><?= e((string) $request['store_names']) ?></span>
                    <?php if ($tab === FeedRules::TAB_GROUPS && $request['group_names'] !== []): ?>
                        <span class="request-card__groups">
                            <span class="visually-hidden"><?= count($request['group_names']) === 1 ? 'Group:' : 'Groups:' ?></span>
                            <?php foreach ($request['group_names'] as $name): ?>
                                <span class="group-chip"><?= e($name) ?></span>
                            <?php endforeach; ?>
                        </span>
                    <?php endif; ?>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
