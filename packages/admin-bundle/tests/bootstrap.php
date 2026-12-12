<?php

declare(strict_types=1);

// Works both inside the app that hosts the bundle during development (packages/admin-bundle) and as a standalone
// checkout with its own vendor/.
$autoload = array_find([__DIR__ . '/../vendor/autoload.php', __DIR__ . '/../../../vendor/autoload.php'], static fn (string $file): bool => is_file($file))
    ?? throw new RuntimeException('Run composer install first.');
$loader = require $autoload;
$loader->addPsr4('AjroudSoftwares\\AdminBundle\\Tests\\', __DIR__);
$loader->addPsr4('AjroudSoftwares\\AdminBundle\\Tools\\', dirname(__DIR__) . '/tools');
$loader->addPsr4('AjroudSoftwares\\AdminBundle\\', dirname(__DIR__) . '/src');
// The documented examples are written as app code (namespace App\) and run in the test app. Prepended: while the
// bundle lives inside an app, that app's own App\ classes (an App\Admin\ArticleAdmin…) must not shadow them.
$loader->addPsr4('App\\', dirname(__DIR__) . '/docs/examples/src', true);
