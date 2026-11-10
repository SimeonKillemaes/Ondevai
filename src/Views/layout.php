<?php
use OndeVai\Core\Auth;
use OndeVai\Core\Csrf;
use OndeVai\Core\Session;

/** @var string $content  HTML of the page, already escaped by the page template */
/** @var string|null $title */
$flashes = Session::takeFlashes();

// The menu marks the section you are in (aria-current), e.g. /requests/12 is in "Requests"
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$navLink = function (string $href, string $label, string $class = '') use ($path): string {
    $current = $path === $href || str_starts_with($path, $href . '/');

    return '<a href="' . e($href) . '"' . ($class !== '' ? ' class="' . e($class) . '"' : '')
        . ($current ? ' aria-current="page"' : '') . '>' . e($label) . '</a>';
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(isset($title) ? "$title – OndeVai" : 'OndeVai') ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Libre+Baskerville:wght@400;700&display=swap">
    <?php
    // ?v=<time of the last change>: a changed file gets a new address, so browsers never keep using an old copy
    $version = static fn (string $file): string => (string) (@filemtime(__DIR__ . '/../../public' . $file) ?: 0);
    ?>
    <link rel="stylesheet" href="/css/app.css?v=<?= e($version('/css/app.css')) ?>">
    <script src="/js/app.js?v=<?= e($version('/js/app.js')) ?>" defer></script>
</head>
<body>
    <a class="skip-link" href="#main">Skip to content</a>
    <header class="site-header">
        <div class="site-header__inner<?= Auth::check() ? '' : ' site-header__inner--guest' ?>">
            <a class="brand" href="<?= Auth::check() ? '/dashboard' : '/' ?>">OndeVai</a>
            <nav class="site-nav" aria-label="Main">
                <?php if (Auth::check()): ?>
                    <?= $navLink('/requests', 'Requests') ?>
                    <?= $navLink('/bring-along', 'Bring along') ?>
                    <?= $navLink('/deliveries', 'Deliveries') ?>
                    <!-- not in the phone menu (it would need a third row); there via Dashboard and Profile -->
                    <?= $navLink('/groups', 'Groups', 'site-nav__wide') ?>
                    <?= $navLink('/profile', 'Profile') ?>
                <?php else: ?>
                    <a href="/login">Log in</a>
                    <a href="/register">Register</a>
                <?php endif; ?>
            </nav>
            <?php if (Auth::check()): ?>
                <!-- next to the logo on phones, at the end of the navigation on wider screens -->
                <form method="post" action="/logout" class="site-header__logout">
                    <?= Csrf::field() ?>
                    <button type="submit" class="button">Log out</button>
                </form>
            <?php endif; ?>
        </div>
    </header>
    <main id="main" class="container">
        <?php foreach ($flashes as $flash): ?>
            <?php $word = ['success' => 'Done', 'notice' => 'Note', 'error' => 'Error'][$flash['type']] ?? 'Note'; ?>
            <p class="alert alert--<?= e($flash['type']) ?>" role="status"><span class="visually-hidden"><?= e($word) ?>: </span><?= e($flash['message']) ?></p>
        <?php endforeach; ?>
        <?= $content ?>
    </main>
    <footer class="site-footer">
        <div class="site-footer__inner">
            <p class="site-footer__brand">OndeVai</p>
            <p>Neighbours bringing groceries from Continente. Till, card and points are simulated.</p>
        </div>
    </footer>
</body>
</html>
