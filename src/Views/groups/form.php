<?php
use OndeVai\Core\Csrf;
use OndeVai\Services\GroupRules;

/** @var array{name: string, type: string} $input */
/** @var array<string, string> $errors */
?>
<div class="card card--narrow">
    <h1>Create a group</h1>
    <p class="muted">Share requests only with people you trust, like your building or club.</p>

    <?= error_summary($errors) ?>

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
            <p class="hint" id="type-hint">Private: only with your invite link. Public: anyone can find and join it.</p>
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
