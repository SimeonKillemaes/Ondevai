<?php
use OndeVai\Core\Csrf;
use OndeVai\Services\Distance;
use OndeVai\Services\RequestValidator;

/** @var array<string, mixed> $request as a helper sees it: no address */
$store = $request['from_store'];
$rating = rating_text($request['requester_rating'], $request['requester_rating_count']);
?>
<p class="back-link"><a href="/help?store=<?= e((string) $store['id']) ?>">← Back to the requests</a></p>

<div class="page-header">
    <h1>Request from <?= e($request['requester_first_name']) ?></h1>
    <p class="muted">
        <?= e(Distance::label($request['distance_km'])) ?> from <?= e($store['name']) ?>
        <?php if ($rating !== ''): ?> · <span class="rating"><?= e($rating) ?></span><?php endif; ?>
    </p>
</div>

<div class="detail-grid">
    <section class="panel" aria-labelledby="items-heading">
        <h2 id="items-heading">The whole list</h2>
        <ul class="item-list-view">
            <?php foreach ($request['items'] as $item): ?>
                <li>
                    <span class="item-list-view__quantity"><?= e((string) $item['quantity']) ?> ×</span>
                    <span>
                        <strong><?= e($item['product']) ?></strong><br>
                        <span class="muted">
                            <?php if ($item['brand'] === null): ?>
                                any brand
                            <?php else: ?>
                                <?= e($item['brand']) ?> · <?= $item['rule'] === RequestValidator::RULE_ONLY_THIS_BRAND ? 'only this brand' : 'other brand is fine' ?>
                            <?php endif; ?>
                        </span>
                    </span>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>

    <section class="panel" aria-labelledby="details-heading">
        <h2 id="details-heading">Details</h2>
        <dl class="details">
            <dt>Deadline</dt>
            <dd><?= e(local_time($request['deadline'], 'l j F Y, H:i')) ?></dd>

            <dt>Can be bought at</dt>
            <dd><?= e((string) $request['store_names']) ?></dd>

            <dt>Estimated total</dt>
            <dd><?= $request['estimated_total'] !== null ? e(euro($request['estimated_total'])) . ' <span class="muted">(you advance the money)</span>' : '<span class="muted">no estimate</span>' ?></dd>

            <dt>Where to deliver</dt>
            <dd><?= e(Distance::label($request['distance_km'])) ?> from <?= e($store['name']) ?>; you see the address after accepting.</dd>
        </dl>

        <form method="post" action="/help/requests/<?= e((string) $request['id']) ?>/accept">
            <?= Csrf::field() ?>
            <input type="hidden" name="store" value="<?= e((string) $store['id']) ?>">
            <p class="hint">By accepting you promise to buy the whole list before the deadline and bring it to <?= e($request['requester_first_name']) ?>.</p>
            <button type="submit" class="button">Accept whole list</button>
        </form>
    </section>
</div>
