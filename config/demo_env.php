<?php

/*
 * The public demo needs no App Settings: on an App Service whose name contains "demo" (WEBSITE_SITE_NAME, set by
 * Azure), these defaults apply before .env.local.php, and any App Setting still wins. SUITE_DEMO=0 turns it off.
 * bin/startup.sh prepares /home/data (secret, first install, demo data) on the same condition.
 * Loaded by public/index.php and bin/console, before the Symfony runtime.
 */

(static function (): void {
    $setting = static fn (string $name): ?string => \is_string($value = $_SERVER[$name] ?? $_ENV[$name] ?? getenv($name)) ? $value : null;
    if (!str_contains(strtolower($setting('WEBSITE_SITE_NAME') ?? ''), 'demo') || $setting('SUITE_DEMO') === '0') {
        return;
    }
    $data = '/home/data';
    $secret = is_readable($data . '/.secret') ? trim((string) file_get_contents($data . '/.secret')) : '';
    if ($secret === '' && is_writable($data) && ($file = @fopen($data . '/.secret', 'x')) !== false) {
        fwrite($file, $secret = bin2hex(random_bytes(32)));
        fclose($file);
    }
    $defaults = [
        'SUITE_DEMO' => '1',
        'DATABASE_URL' => 'sqlite:///' . $data . '/db.sqlite',
        'MAILER_DSN' => 'null://null', // a demo never sends email
        'SUITE_LICENCE_CHECK' => '0',
        'MEDIA_STORAGE' => 'local',
        // Our own site and licence server are not part of the product: the demo shows the simple site, and its home
        // is the Products page (modules/products, DemoHome).
        'SUITE_MODULES_OFF' => 'website,licensing',
        // Generated once into /home/data; until that folder exists, a value private to this App Service, never .env's.
        'APP_SECRET' => $secret !== '' ? $secret : hash('sha256', __DIR__ . ($setting('WEBSITE_OWNER_NAME') ?? '') . ($setting('WEBSITE_SITE_NAME') ?? '')),
    ];
    foreach ($defaults as $name => $value) {
        if ($setting($name) === null) {
            $_SERVER[$name] = $_ENV[$name] = $value;
            putenv($name . '=' . $value);
        }
    }
})();
