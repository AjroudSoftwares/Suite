<?php

declare(strict_types=1);

// Preview of the demo app: php -S 127.0.0.1:8098 -t tests/App/public tests/App/public/index.php
// Log in as admin/admin (HTTP basic). The admin is at /admin/.
use AjroudSoftwares\AdminBundle\Tests\App\Kernel;
use Symfony\Component\HttpFoundation\Request;

if (is_file(__DIR__ . '/' . ltrim(rawurldecode((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH)), '/')) && !str_ends_with((string) $_SERVER['REQUEST_URI'], '.php')) {
    return false; // an uploaded image
}
require dirname(__DIR__, 2) . '/bootstrap.php';

// With the MCP module: set APP_PREVIEW_ENV=mcp.
$kernel = new Kernel(getenv('APP_PREVIEW_ENV') ?: 'dev', getenv('ADMIN_LAYOUT_CHECK') === false);
$kernel->boot();
if (!is_file($kernel->getCacheDir() . '/app.db') || isset($_GET['reset-demo'])) {
    $em = $kernel->getContainer()->get('doctrine')->getManager();
    \AjroudSoftwares\AdminBundle\Tests\App\DemoData::load($em);
}
$request = Request::createFromGlobals();
$response = $kernel->handle($request);
if (getenv('ADMIN_LAYOUT_CHECK') !== false && str_contains((string) $response->getContent(), '</body>')) {
    // tools/screenshots.php
    $response->setContent(str_replace('</body>', '<script>' . file_get_contents(dirname(__DIR__, 3) . '/tools/layout-check.js') . '</script></body>', (string) $response->getContent()));
}
$response->send();
$kernel->terminate($request, $response);
