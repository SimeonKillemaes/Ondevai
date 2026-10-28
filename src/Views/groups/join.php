<?php
use OndeVai\Core\Csrf;
use OndeVai\Services\GroupRules;

/** @var array{id: int, name: string, type: string, member_count: int} $group */
/** @var string $code */
/** @var bool $isMember */
?>
<div class="card card--narrow">
    <p class="muted">You have been invited to</p>
    <h1><?= e($group['name']) ?></h1>
    <p>
        <span class="badge badge--<?= e($group['type']) ?>"><?= $group['type'] === GroupRules::TYPE_PRIVATE ? 'Private' : 'Public' ?></span>
        <?= e((string) $group['member_count']) ?> <?= (int) $group['member_count'] === 1 ? 'member' : 'members' ?>
    </p>

    <?php if ($isMember): ?>
        <p>You are already a member of this group.</p>
        <p class="actions"><a class="button" href="/groups/<?= e((string) $group['id']) ?>">Go to the group</a></p>
    <?php else: ?>
        <p>As a member you see the requests shared with this group and can share your own requests with it.</p>
        <form method="post" action="/join/<?= e($code) ?>" class="actions">
            <?= Csrf::field() ?>
            <button type="submit" class="button">Join group</button>
            <a class="button button--secondary" href="/groups">Not now</a>
        </form>
    <?php endif; ?>
</div>
