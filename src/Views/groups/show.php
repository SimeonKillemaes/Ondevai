<?php
use OndeVai\Services\FeedRules;
use OndeVai\Services\GroupRules;

/** @var array<string, mixed> $group with role and member_count */
/** @var list<array<string, mixed>> $members */
/** @var list<array<string, mixed>> $requests open requests shared with this group */
/** @var string|null $inviteUrl only for the admin of a private group */
/** @var int $userId */
$isPrivate = $group['type'] === GroupRules::TYPE_PRIVATE;
?>
<p class="back-link"><a href="/groups">← My groups</a></p>

<div class="page-header">
    <h1><?= e($group['name']) ?></h1>
    <p class="muted">
        <span class="badge badge--<?= e($group['type']) ?>"><?= $isPrivate ? 'Private' : 'Public' ?></span>
        <?= e((string) $group['member_count']) ?> <?= (int) $group['member_count'] === 1 ? 'member' : 'members' ?>
        · you are <?= $group['role'] === GroupRules::ROLE_ADMIN ? 'the admin' : 'a member' ?>
    </p>
</div>

<?php if ($inviteUrl !== null): ?>
    <section class="panel panel--highlight section-gap" aria-labelledby="invite-heading">
        <h2 id="invite-heading">Invite link</h2>
        <p>Send this link to the neighbours you want in the group. Anyone with the link can join.</p>
        <div class="invite">
            <div class="field invite__field">
                <label for="invite-url" class="visually-hidden">Invite link</label>
                <input id="invite-url" type="text" value="<?= e($inviteUrl) ?>" readonly data-copy-source>
            </div>
            <button type="button" class="button" data-copy-button="invite-url" hidden>Copy link</button>
        </div>
        <p class="hint" data-copy-status role="status"></p>
    </section>
<?php endif; ?>

<div class="detail-grid">
    <section aria-labelledby="requests-heading">
        <h2 id="requests-heading">Open requests</h2>
        <?php if ($requests === []): ?>
            <?= \OndeVai\Core\View::render('partials/empty-state', ['icon' => 'basket', 'title' => 'No open requests', 'text' => 'Nobody in this group needs anything from Continente right now.'], null) ?>
        <?php else: ?>
            <ul class="request-list">
                <?php foreach ($requests as $request): ?>
                    <?php $isOwn = (int) $request['requester_id'] === $userId; ?>
                    <li>
                        <a class="request-card" href="<?= $isOwn ? '/requests/' : '/bring-along/requests/' ?><?= e((string) $request['id']) ?>">
                            <span class="request-card__title">
                                <?= $isOwn ? 'Your request' : e($request['requester_first_name']) ?> ·
                                <?= e((string) $request['item_count']) ?> <?= (int) $request['item_count'] === 1 ? 'item' : 'items' ?> ·
                                <?= $request['estimated_total'] !== null ? 'about ' . e(euro($request['estimated_total'])) : 'no estimate' ?>
                            </span>
                            <span class="request-card__meta">Deadline <?= e(local_time($request['deadline'])) ?></span>
                            <span class="request-card__meta"><?= e((string) $request['store_names']) ?></span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        <p><a href="/bring-along?tab=<?= FeedRules::TAB_GROUPS ?>">See the requests of all your groups in Bring along</a></p>
    </section>

    <div class="stack">
        <section class="panel" aria-labelledby="members-heading">
            <h2 id="members-heading">Members</h2>
            <ul class="member-list">
                <?php foreach ($members as $member): ?>
                    <li class="member-list__item">
                        <span>
                            <span class="member-list__name"><?= e($member['first_name']) ?><?= (int) $member['user_id'] === $userId ? ' (you)' : '' ?></span>
                            <span class="rating"><?= e(rating_text($member['rating'], $member['rating_count'])) ?></span>
                        </span>
                        <span class="member-list__role"><?= $member['role'] === GroupRules::ROLE_ADMIN ? 'Admin' : 'Member' ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>

        <section class="panel" aria-labelledby="leave-heading">
            <h2 id="leave-heading">Leave this group</h2>
            <p>You will no longer see the group's requests. You get to confirm first.</p>
            <a class="button button--secondary" href="/groups/<?= e((string) $group['id']) ?>/leave">Leave group</a>
        </section>
    </div>
</div>
