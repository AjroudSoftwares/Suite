<?php

declare(strict_types=1);

// Preview of the demo app: php -S 127.0.0.1:8098 -t tests/App/public tests/App/public/index.php
// Log in as admin/admin (HTTP basic). The admin is at /admin/.
use AjroudSoftwares\AdminBundle\Tests\App\Kernel;
use Symfony\Component\HttpFoundation\Request;

require dirname(__DIR__, 2) . '/bootstrap.php';

$kernel = new Kernel('dev', true);
$kernel->boot();
if (!is_file($kernel->getCacheDir() . '/app.db') || isset($_GET['reset-demo'])) {
    $em = $kernel->getContainer()->get('doctrine')->getManager();
    \AjroudSoftwares\AdminBundle\Tests\App\DemoData::load($em);
}
$request = Request::createFromGlobals();
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
