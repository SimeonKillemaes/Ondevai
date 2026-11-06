<?php
use OndeVai\Core\Csrf;

/** @var string $email */
/** @var string|null $error */
?>
<div class="card card--narrow">
    <h1>Log in</h1>
    <p class="muted card__intro">Welcome back, neighbour.</p>

    <?php if ($error !== null): ?>
        <p class="alert alert--error" role="alert" id="login-error"><?= e($error) ?></p>
    <?php endif; ?>

    <form method="post" action="/login" class="form" novalidate>
        <?= Csrf::field() ?>

        <div class="field">
            <label for="email">Email</label>
            <input id="email" name="email" type="email" autocomplete="email" required
                   value="<?= e($email) ?>"<?= $error !== null ? ' aria-describedby="login-error"' : '' ?>>
        </div>

        <div class="field">
            <label for="password">Password</label>
            <input id="password" name="password" type="password" autocomplete="current-password" required>
        </div>

        <button type="submit" class="button">Log in</button>
    </form>

    <p class="card__footer">New to OndeVai? <a href="/register">Create an account</a></p>
</div>
