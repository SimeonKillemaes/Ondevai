<?php
use OndeVai\Services\GroupRules;

/** @var list<array{id: int, name: string, type: string, role: string, member_count: int, open_count: int}> $groups */
?>
<div class="page-header page-header--with-action">
    <h1>My groups</h1>
    <div class="actions">
        <a class="button" href="/groups/new">Create a group</a>
        <a class="button button--secondary" href="/groups/search">Find public groups</a>
    </div>
</div>

<?php if ($groups === []): ?>
    <?= \OndeVai\Core\View::render('partials/empty-state', ['icon' => 'people', 'title' => 'No groups yet', 'text' => 'Create one for your building or street, or find a public group with the buttons above.'], null) ?>
<?php else: ?>
    <ul class="request-list">
        <?php foreach ($groups as $group): ?>
            <li>
                <a class="request-card" href="/groups/<?= e((string) $group['id']) ?>">
                    <span class="request-card__top">
                        <span class="badge badge--<?= e($group['type']) ?>"><?= $group['type'] === GroupRules::TYPE_PRIVATE ? 'Private' : 'Public' ?></span>
                        <?php if ($group['role'] === GroupRules::ROLE_ADMIN): ?>
                            <span class="badge badge--neutral">Admin</span>
                        <?php endif; ?>
                    </span>
                    <span class="request-card__title"><?= e($group['name']) ?></span>
                    <?php $open = (int) $group['open_count']; ?>
                    <span class="request-card__meta">
                        <?= e((string) $group['member_count']) ?> <?= (int) $group['member_count'] === 1 ? 'member' : 'members' ?> ·
                        <?php if ($open === 0): ?>
                            nothing to bring along right now
                        <?php else: ?>
                            <strong class="open-count"><?= e((string) $open) ?> <?= $open === 1 ? 'request' : 'requests' ?> to bring along</strong>
                        <?php endif; ?>
                    </span>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
