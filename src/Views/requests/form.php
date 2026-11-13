<?php
use OndeVai\Core\Csrf;
use OndeVai\Services\RequestValidator;

/*
 * The request form, used for a new request and for changing an open one (US-28).
 */
/** @var array<string, mixed>|null $request the request being edited, null for a new one */
/** @var array{items: list<array<string, string>>, stores: list<string>, deadline_date: string, deadline_time: string, estimated_total: string, everyone: bool, groups: list<string>} $input */
/** @var array<string, string> $errors */
/** @var list<array{id: int, name: string}> $stores */
/** @var list<array{id: int, name: string}> $groups */
$isEdit = $request !== null;

/**
 * One item row. Also used with "__INDEX__" for the <template> that JavaScript copies
 * when "Add item" is pressed.
 */
$itemRow = function (string $index, string $number, array $row) use ($errors): void {
    $key = "items.$index";
    $id = "items-$index";
    ?>
    <fieldset class="item-row" data-item-row>
        <legend>Item <span data-item-number><?= e($number) ?></span></legend>
        <div class="item-row__fields">
            <div class="field item-row__product">
                <label for="<?= e("$id-product") ?>">Product</label>
                <input id="<?= e("$id-product") ?>" name="items[<?= e($index) ?>][product]" type="text"
                       maxlength="<?= RequestValidator::PRODUCT_MAX ?>" placeholder="e.g. Leite meio-gordo 1 L"
                       value="<?= e($row['product']) ?>"<?= error_attrs($errors, "$key.product") ?>>
                <?= field_error($errors, "$key.product") ?>
            </div>
            <div class="field item-row__brand">
                <label for="<?= e("$id-brand") ?>">Brand (optional)</label>
                <input id="<?= e("$id-brand") ?>" name="items[<?= e($index) ?>][brand]" type="text" data-brand-input
                       maxlength="<?= RequestValidator::BRAND_MAX ?>" placeholder="any brand"
                       value="<?= e($row['brand']) ?>"<?= error_attrs($errors, "$key.brand") ?>>
                <?= field_error($errors, "$key.brand") ?>
            </div>
            <div class="field item-row__quantity">
                <label for="<?= e("$id-quantity") ?>">Quantity</label>
                <input id="<?= e("$id-quantity") ?>" name="items[<?= e($index) ?>][quantity]" type="number"
                       min="1" max="<?= RequestValidator::QUANTITY_MAX ?>" inputmode="numeric"
                       value="<?= e($row['quantity']) ?>"<?= error_attrs($errors, "$key.quantity") ?>>
                <?= field_error($errors, "$key.quantity") ?>
            </div>
            <div class="field item-row__rule" data-rule-field>
                <label for="<?= e("$id-rule") ?>">If this brand is not available</label>
                <select id="<?= e("$id-rule") ?>" name="items[<?= e($index) ?>][rule]"<?= error_attrs($errors, "$key.rule") ?>>
                    <option value="<?= RequestValidator::RULE_OTHER_BRAND_OK ?>"<?= $row['rule'] !== RequestValidator::RULE_ONLY_THIS_BRAND ? ' selected' : '' ?>>Other brand is fine</option>
                    <option value="<?= RequestValidator::RULE_ONLY_THIS_BRAND ?>"<?= $row['rule'] === RequestValidator::RULE_ONLY_THIS_BRAND ? ' selected' : '' ?>>Only this brand</option>
                </select>
                <?= field_error($errors, "$key.rule") ?>
            </div>
        </div>
        <button type="button" class="button button--small button--secondary" data-remove-item hidden>Remove</button>
    </fieldset>
    <?php
};
?>
<div class="card card--medium">
    <?php if ($isEdit): ?>
        <h1>Edit request <span class="code"><?= e($request['request_code']) ?></span></h1>
        <p class="muted">You can change your request until a neighbour accepts it.</p>
    <?php else: ?>
        <h1>New request</h1>
    <?php endif; ?>

    <?= error_summary($errors) ?>

    <form method="post" action="<?= $isEdit ? '/requests/' . e((string) $request['id']) . '/edit' : '/requests' ?>" class="form" novalidate>
        <?= Csrf::field() ?>

        <fieldset class="form-section"<?= isset($errors['items']) ? ' aria-describedby="items-error"' : '' ?>>
            <legend>What do you need?</legend>
            <p class="hint">Add a brand only if it matters to you.</p>
            <?= field_error($errors, 'items') ?>

            <div class="item-list" data-item-list>
                <?php foreach ($input['items'] as $index => $row): ?>
                    <?php $itemRow((string) $index, (string) ($index + 1), $row) ?>
                <?php endforeach; ?>
            </div>

            <template data-item-template>
                <?php $itemRow('__INDEX__', '__NUMBER__', ['product' => '', 'brand' => '', 'quantity' => '1', 'rule' => RequestValidator::RULE_OTHER_BRAND_OK]) ?>
            </template>

            <button type="button" class="button button--ghost button--add" data-add-item hidden>+ Add item</button>
        </fieldset>

        <fieldset class="form-section"<?= isset($errors['stores']) ? ' aria-describedby="stores-error"' : '' ?>>
            <legend>Continente stores</legend>
            <p class="hint">Your helper may shop at any of them.</p>
            <!-- "Every store" only checks all the boxes (JavaScript); without JavaScript it stays hidden -->
            <label class="choice choice--box choice--all" hidden data-select-all>
                <input type="checkbox">
                Every store
            </label>
            <div class="choices choices--boxes" data-select-all-group>
                <?php foreach ($stores as $store): ?>
                    <label class="choice choice--box">
                        <input type="checkbox" name="stores[]" value="<?= e((string) $store['id']) ?>"
                            <?= in_array((string) $store['id'], $input['stores'], true) ? ' checked' : '' ?>>
                        <span><?= store_name($store['name']) ?></span>
                    </label>
                <?php endforeach; ?>
            </div>
            <?= field_error($errors, 'stores') ?>
        </fieldset>

        <fieldset class="form-section">
            <legend>When and how much</legend>
            <div class="field-row field-row--equal">
                <div class="field">
                    <label for="deadline_date">Deadline date (dd/mm/yyyy)</label>
                    <input id="deadline_date" name="deadline_date" type="text" inputmode="numeric" autocomplete="off"
                           placeholder="e.g. 02/11/2026" maxlength="10" data-date-input required
                           value="<?= e($input['deadline_date']) ?>"<?= error_attrs($errors, 'deadline_date') ?>>
                    <?= field_error($errors, 'deadline_date') ?>
                </div>
                <div class="field">
                    <label for="deadline_time">Time (hh:mm)</label>
                    <input id="deadline_time" name="deadline_time" type="text" inputmode="numeric" autocomplete="off"
                           placeholder="e.g. 18:00" maxlength="5" data-time-input required
                           value="<?= e($input['deadline_time']) ?>"<?= error_attrs($errors, 'deadline_time') ?>>
                    <?= field_error($errors, 'deadline_time') ?>
                </div>
            </div>
            <p class="hint">Lisbon time, 24-hour clock, at most <?= RequestValidator::MAX_DAYS_AHEAD ?> days from now.</p>

            <div class="field">
                <label for="estimated_total">Estimated total in € (optional)</label>
                <input id="estimated_total" name="estimated_total" type="text" inputmode="decimal" placeholder="e.g. 25,50"
                       class="input--short"
                       value="<?= e($input['estimated_total']) ?>"<?= error_attrs($errors, 'estimated_total') ?>>
                <p class="hint">Roughly, so your helper knows how much to advance.</p>
                <?= field_error($errors, 'estimated_total') ?>
            </div>
        </fieldset>

        <fieldset class="form-section"<?= isset($errors['visibility']) ? ' aria-describedby="visibility-error"' : '' ?>>
            <legend>Who can see this?</legend>
            <div class="choices">
                <label class="choice">
                    <input type="checkbox" name="everyone" value="1"<?= $input['everyone'] ? ' checked' : '' ?>>
                    Everyone
                </label>
                <?php foreach ($groups as $group): ?>
                    <label class="choice">
                        <input type="checkbox" name="groups[]" value="<?= e((string) $group['id']) ?>"
                            <?= in_array((string) $group['id'], $input['groups'], true) ? ' checked' : '' ?>>
                        Group: <?= e($group['name']) ?>
                    </label>
                <?php endforeach; ?>
            </div>
            <?php if ($groups === []): ?>
                <p class="hint">You are not in any group yet, so only "Everyone" is possible.</p>
            <?php endif; ?>
            <?= field_error($errors, 'visibility') ?>
        </fieldset>

        <!-- stays visible at the bottom of the screen on phones while filling in the long form -->
        <div class="actions form-actions--sticky">
            <button type="submit" class="button"><?= $isEdit ? 'Save changes' : 'Post request' ?></button>
            <a class="button button--secondary" href="<?= $isEdit ? '/requests/' . e((string) $request['id']) : '/requests' ?>">Back</a>
        </div>
    </form>
</div>
