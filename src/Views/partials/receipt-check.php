<?php
use OndeVai\Core\Csrf;

/**
 * The receipt card (US-34, US-35, US-37) on the helper's task page and the requester's request page.
 *
 * @var array{configured: bool, accepted: bool, waiting: bool, expired: bool, refusal: ?string, refusalTodo: ?string} $receipt
 * @var bool $forHelper
 * @var string $checkAction POST address of "Check again"
 * @var string|null $uploadAction POST address of "Upload receipt" (helper only)
 * @var string|null $uploadError message after a failed "Upload receipt"
 */

$uploadError ??= null;
// The requester only sees the card while a receipt is on its way
if (!$receipt['configured'] || !$receipt['accepted'] || (!$forHelper && !$receipt['waiting'])) {
    return;
}
?>
<section class="panel" aria-labelledby="receipt-heading">
    <h2 id="receipt-heading">Receipt</h2>

    <?php if ($receipt['waiting']): ?>
        <p class="alert alert--notice" role="status"><span class="visually-hidden">Note: </span>Waiting for the receipt from Distill.</p>
    <?php elseif ($forHelper && $receipt['refusal'] !== null): ?>
        <p class="alert alert--error"><span class="visually-hidden">Error: </span>OndeVai did not accept the receipt. <?= e($receipt['refusal']) ?> <?= e((string) $receipt['refusalTodo']) ?></p>
    <?php elseif ($forHelper && $receipt['expired']): ?>
        <p class="alert alert--notice"><span class="visually-hidden">Note: </span>The receipt session ran out. Upload the receipt again.</p>
    <?php else: ?>
        <p>Scan your receipt in Distill. You have 10 minutes; the photo is deleted afterwards. Only the items for this request are sent.</p>
    <?php endif; ?>

    <?php if ($uploadError !== null): ?>
        <p class="alert alert--error" role="alert" id="receipt-upload-error"><span class="visually-hidden">Error: </span><?= e($uploadError) ?></p>
    <?php endif; ?>

    <div class="actions">
        <?php if ($forHelper && $uploadAction !== null): ?>
            <form method="post" action="<?= e($uploadAction) ?>">
                <?= Csrf::field() ?>
                <button type="submit" class="button<?= $receipt['waiting'] ? ' button--secondary' : '' ?>"<?= $uploadError !== null ? ' aria-describedby="receipt-upload-error"' : '' ?>>Upload receipt</button>
            </form>
        <?php endif; ?>
        <form method="post" action="<?= e($checkAction) ?>">
            <?= Csrf::field() ?>
            <button type="submit" class="button<?= $receipt['waiting'] && !$forHelper ? '' : ' button--secondary' ?>">Check again</button>
        </form>
    </div>

    <?php if ($forHelper): ?>
        <p class="hint">No receipt? Report the payment in Next step.</p>
    <?php endif; ?>
</section>
