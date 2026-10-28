<?php
use OndeVai\Core\Csrf;
use OndeVai\Services\RatingRules;

/*
 * Mutual rating (US-25) on a closed request: the form, or the rating you gave,
 * plus the rating you received. Used on the request page and the delivery page.
 */
/** @var list<array<string, mixed>> $ratings both ratings of this request (0, 1 or 2) */
/** @var int $viewerId */
/** @var string $otherFirstName the person the viewer rates */
/** @var string $action where the form posts to */
/** @var array<string, string> $errors */
/** @var array<string, string> $old */

$given = null;
$received = null;
foreach ($ratings as $rating) {
    if ((int) $rating['from_user_id'] === $viewerId) {
        $given = $rating;
    } else {
        $received = $rating;
    }
}

$starsText = fn (int $stars): string => str_repeat('★', $stars) . str_repeat('☆', 5 - $stars);
?>
<section class="panel" aria-labelledby="rating-heading">
    <h2 id="rating-heading">Rating</h2>

    <?php if ($given === null): ?>
        <?php if (isset($errors['rating'])): ?>
            <p class="alert alert--error" role="alert"><?= e($errors['rating']) ?></p>
        <?php endif; ?>
        <form method="post" action="<?= e($action) ?>" class="form" novalidate>
            <?= Csrf::field() ?>
            <fieldset class="form-section"<?= isset($errors['stars']) ? ' aria-describedby="stars-error"' : '' ?>>
                <legend class="legend--plain">How was it with <?= e($otherFirstName) ?>?</legend>
                <div class="choices star-choices">
                    <?php foreach (array_reverse(RatingRules::STAR_LABELS, true) as $value => $label): ?>
                        <label class="choice">
                            <input type="radio" name="stars" value="<?= e((string) $value) ?>"<?= ($old['stars'] ?? '') === (string) $value ? ' checked' : '' ?>>
                            <span class="stars" aria-hidden="true"><?= e($starsText($value)) ?></span>
                            <?= e($label) ?>
                        </label>
                    <?php endforeach; ?>
                </div>
                <?= field_error($errors, 'stars') ?>
            </fieldset>

            <div class="field">
                <label for="comment">Comment (optional)</label>
                <textarea id="comment" name="comment" rows="3" maxlength="<?= RatingRules::COMMENT_MAX ?>"<?= error_attrs($errors, 'comment') ?>><?= e($old['comment'] ?? '') ?></textarea>
                <?= field_error($errors, 'comment') ?>
            </div>

            <button type="submit" class="button">Send rating</button>
        </form>
    <?php else: ?>
        <p>
            You rated <?= e($otherFirstName) ?>
            <span class="stars" aria-hidden="true"><?= e($starsText((int) $given['stars'])) ?></span>
            <span class="visually-hidden"><?= e((string) $given['stars']) ?> of 5 stars</span>
            <?php if ($given['comment'] !== null): ?><br><span class="muted">“<?= e($given['comment']) ?>”</span><?php endif; ?>
        </p>
    <?php endif; ?>

    <?php if ($received !== null): ?>
        <p>
            <?= e($received['from_first_name']) ?> rated you
            <span class="stars" aria-hidden="true"><?= e($starsText((int) $received['stars'])) ?></span>
            <span class="visually-hidden"><?= e((string) $received['stars']) ?> of 5 stars</span>
            <?php if ($received['comment'] !== null): ?><br><span class="muted">“<?= e($received['comment']) ?>”</span><?php endif; ?>
        </p>
    <?php else: ?>
        <p class="muted"><?= e($otherFirstName) ?> has not rated you yet.</p>
    <?php endif; ?>
</section>
