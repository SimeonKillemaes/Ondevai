<?php
use OndeVai\Core\Csrf;
use OndeVai\Services\GroupRules;

/** @var array{name: string, type: string} $input */
/** @var array<string, string> $errors */
?>
<div class="card card--narrow">
    <h1>Create a group</h1>
    <p class="muted">A group is a circle you trust, such as your building or your running club. You can share requests with the group only.</p>

    <?php if ($errors !== []): ?>
        <p class="alert alert--error" role="alert">Please correct the fields marked below.</p>
    <?php endif; ?>

    <form method="post" action="/groups" class="form" novalidate>
        <?= Csrf::field() ?>

        <div class="field">
            <label for="name">Group name</label>
            <input id="name" name="name" type="text" maxlength="<?= GroupRules::NAME_MAX ?>" required
                   placeholder="e.g. My building, Rua Brito Capelo"
                   value="<?= e($input['name']) ?>"<?= error_attrs($errors, 'name') ?>>
            <p class="hint">At most <?= GroupRules::NAME_MAX ?> characters.</p>
            <?= field_error($errors, 'name') ?>
        </div>

        <fieldset class="form-section"<?= isset($errors['type']) ? ' aria-describedby="type-error"' : '' ?>>
            <legend>Type</legend>
            <p class="hint" id="type-hint">Private: only people with your invite link can join. Public: anyone can find the group by its name and join.</p>
            <div class="choices">
                <label class="choice">
                    <input type="radio" name="type" value="<?= GroupRules::TYPE_PRIVATE ?>" aria-describedby="type-hint"<?= $input['type'] === GroupRules::TYPE_PRIVATE ? ' checked' : '' ?>>
                    Private
                </label>
                <label class="choice">
                    <input type="radio" name="type" value="<?= GroupRules::TYPE_PUBLIC ?>" aria-describedby="type-hint"<?= $input['type'] === GroupRules::TYPE_PUBLIC ? ' checked' : '' ?>>
                    Public
                </label>
            </div>
            <?= field_error($errors, 'type') ?>
        </fieldset>

        <div class="actions">
            <button type="submit" class="button">Create group</button>
            <a class="button button--secondary" href="/groups">Back</a>
        </div>
    </form>
</div>
