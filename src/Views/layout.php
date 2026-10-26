<?php
/** @var string $content  HTML of the page, already escaped by the page template */
/** @var string|null $title */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e(isset($title) ? "$title – OndeVai" : 'OndeVai') ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;700&family=Libre+Baskerville:wght@400;700&display=swap">
    <link rel="stylesheet" href="/css/app.css">
</head>
<body>
    <a class="skip-link" href="#main">Skip to content</a>
    <header class="site-header">
        <a class="brand" href="/">OndeVai</a>
    </header>
    <main id="main" class="container">
        <?= $content ?>
    </main>
    <footer class="site-footer">
        <p>OndeVai – neighbours bringing groceries from Continente.</p>
    </footer>
</body>
</html>
