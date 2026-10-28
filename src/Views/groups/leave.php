<?php
use OndeVai\Core\Csrf;
use OndeVai\Services\GroupRules;

/** @var array<string, mixed> $group with role and member_count */
/** @var list<array<string, mixed>> $toCancel the user's open requests that only this group can see */
/** @var bool $isLastMember */
?>
<div class="card card--narrow">
    <h1>Leave "<?= e($group['name']) ?>"?</h1>
    <p>You will no longer see the requests shared with this group, and you cannot share your own requests with it any more.</p>

    <?php if ($toCancel !== []): ?>
        <div class="alert alert--notice">
            <p>
                <?= count($toCancel) === 1 ? 'This open request of yours is' : 'These open requests of yours are' ?>
                shared only with this group and will be <strong>cancelled</strong>:
            </p>
            <ul>
                <?php foreach ($toCancel as $request): ?>
                    <li>
                        <span class="code"><?= e($request['request_code']) ?></span> –
                        <?= e((string) $request['item_count']) ?> <?= (int) $request['item_count'] === 1 ? 'item' : 'items' ?>,
                        deadline <?= e(local_time($request['deadline'])) ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($isLastMember): ?>
        <p>You are the last member, so the group will be deleted.</p>
    <?php elseif ($group['role'] === GroupRules::ROLE_ADMIN): ?>
        <p>You are the admin. The member who has been in the group the longest becomes the new admin.</p>
    <?php endif; ?>

    <form method="post" action="/groups/<?= e((string) $group['id']) ?>/leave" class="actions">
        <?= Csrf::field() ?>
        <button type="submit" class="button">Yes, leave group</button>
        <a class="button button--secondary" href="/groups/<?= e((string) $group['id']) ?>">No, stay</a>
    </form>
</div>
