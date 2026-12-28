<?php

declare(strict_types=1);

// Measures the pages of the admin on a table of 100,000 records, half of them with an Arabic translation:
//
//   php tools/performance.php             about a minute; exit 1 when a page is slower than its limit
//   php tools/performance.php 500000      another number of records
//
// The limits are about three times what a laptop needs, on SQLite: they catch a query that reads the whole table
// where it must not, not a few milliseconds. ADMIN_PERFORMANCE_FACTOR=2 doubles them on a slow machine.

use AjroudSoftwares\AdminBundle\Tests\App\DemoData;
use AjroudSoftwares\AdminBundle\Tests\App\Kernel;
use App\Entity\Article;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;

putenv('TEST_TOKEN=-performance');
require dirname(__DIR__) . '/tests/bootstrap.php';

$count = max(1000, (int) ($argv[1] ?? 100_000));
$factor = (float) (getenv('ADMIN_PERFORMANCE_FACTOR') ?: 1);

$kernel = new Kernel('test', false);
$kernel->boot();
$manager = $kernel->getContainer()->get('doctrine.orm.entity_manager');
assert($manager instanceof EntityManagerInterface);
DemoData::load($manager);
$connection = $manager->getConnection();
$connection->beginTransaction();
$article = $connection->prepare("INSERT INTO article (title, summary, content, status, featured, publishedAt, category_id) VALUES (?, ?, ?, ?, 0, ?, ?)");
$translation = $connection->prepare("INSERT INTO ext_translations (locale, object_class, field, foreign_key, content) VALUES ('ar', ?, 'title', ?, ?)");
for ($i = 100; $i < 100 + $count; ++$i) {
    foreach (["Record number $i", "Summary of record $i", '<p>' . str_repeat("Text $i. ", 40) . '</p>', $i % 4 === 0 ? 'draft' : 'published', date('Y-m-d H:i:s', 1_700_000_000 + $i * 60), 1 + $i % 3] as $position => $value) {
        $article->bindValue($position + 1, $value);
    }
    $article->executeStatement();
    if ($i % 2 === 0) {
        foreach ([Article::class, (string) $connection->lastInsertId(), "السِّجِلُّ رَقْمُ $i"] as $position => $value) {
            $translation->bindValue($position + 1, $value);
        }
        $translation->executeStatement();
    }
}
$connection->commit();
echo number_format($count), " records\n";

$last = 2 + intdiv($count, 20) - 1;
$failed = false;
foreach ([
    ['First page of the list', '/admin/article', 0.5],
    ['Last page of the list', "/admin/article?page=$last", 1.0],
    ['Sorted by title', '/admin/article?sort=title&dir=asc', 1.0],
    ['Filter by status', '/admin/article?f%5Bstatus%5D=draft', 0.75],
    ['Search, many results', '/admin/article?q=record', 1.5],
    ['Search, no result', '/admin/article?q=nothing-has-this', 1.5],
    ['Search in Arabic', '/admin/article?q=' . rawurlencode('سجل'), 6.0],
    ['Autocomplete', '/admin/article/autocomplete?q=99', 0.75],
    ['One record', "/admin/article/$count", 0.5],
    ['Edit form', "/admin/article/$count/edit", 0.75],
] as [$name, $url, $limit]) {
    $times = [];
    $status = 0;
    for ($run = 0; $run < 4; ++$run) {
        $kernel->shutdown();
        $kernel->boot();
        $request = Request::create($url, server: ['PHP_AUTH_USER' => 'admin', 'PHP_AUTH_PW' => 'admin']);
        $start = hrtime(true);
        $response = $kernel->handle($request);
        $times[] = (hrtime(true) - $start) / 1e9;
        $status = $response->getStatusCode();
    }
    array_shift($times); // compiled templates
    sort($times);
    $isBad = $status !== 200 || $times[1] > $limit * $factor;
    $failed = $failed || $isBad;
    printf("%s %-24s %6.0f ms (limit %5.0f)%s\n", $isBad ? 'FAIL' : 'ok  ', $name, $times[1] * 1000, $limit * $factor * 1000, $status !== 200 ? " HTTP $status" : '');
}
$memory = memory_get_peak_usage(true) / 1_048_576;
printf("%s %-24s %6.0f MB (limit   200)\n", $memory > 200 ? 'FAIL' : 'ok  ', 'Memory', $memory);
exit($failed || $memory > 200 ? 1 : 0);
