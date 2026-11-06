<?php
use OndeVai\Core\Csrf;
use OndeVai\Services\GroupRules;

/** @var string $query */
/** @var list<array{id: int, name: string, member_count: int, is_member: bool}> $results */
?>
<p class="back-link"><a href="/groups">← My groups</a></p>

<div class="page-header">
    <h1>Find public groups</h1>
    <p class="muted" id="q-hint">Part of the name is enough; capitals and accents do not matter. Private groups are never shown here: you join those with an invite link.</p>
</div>

<form method="get" action="/groups/search" class="toolbar" role="search">
    <div class="field">
        <label for="q">Group name</label>
        <input id="q" name="q" type="search" maxlength="<?= GroupRules::NAME_MAX ?>" value="<?= e($query) ?>"
               placeholder="e.g. runners" aria-describedby="q-hint">
    </div>
    <button type="submit" class="button">Search</button>
</form>

<?php if ($query === ''): ?>
    <?= \OndeVai\Core\View::render('partials/empty-state', ['icon' => 'search', 'title' => 'Search public groups', 'text' => 'Type part of a group\'s name to find it.'], null) ?>
<?php elseif ($results === []): ?>
    <?= \OndeVai\Core\View::render('partials/empty-state', ['icon' => 'search', 'title' => 'No public group found for "' . $query . '"', 'text' => 'Try a shorter or different word.'], null) ?>
<?php else: ?>
    <ul class="request-list" aria-label="Search results">
        <?php foreach ($results as $group): ?>
            <li class="request-card search-result">
                <span class="search-result__text">
                    <span class="request-card__title"><?= e($group['name']) ?></span>
                    <span class="request-card__meta"><?= e((string) $group['member_count']) ?> <?= (int) $group['member_count'] === 1 ? 'member' : 'members' ?><?= $group['is_member'] ? ' · you are a member' : '' ?></span>
                </span>
                <?php if ($group['is_member']): ?>
                    <a class="button button--secondary" href="/groups/<?= e((string) $group['id']) ?>" aria-label="Open <?= e($group['name']) ?> (you are a member)">Open</a>
                <?php else: ?>
                    <form method="post" action="/groups/<?= e((string) $group['id']) ?>/join">
                        <?= Csrf::field() ?>
                        <button type="submit" class="button" aria-label="Join <?= e($group['name']) ?>">Join</button>
                    </form>
                <?php endif; ?>
            </li>
        <?php endforeach; ?>
    </ul>
<?php endif; ?>
