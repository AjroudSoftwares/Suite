<?php

declare(strict_types=1);

// Opens the pages of the demo app in Chrome, Chromium or Edge, in English and Arabic, light and dark, on a computer
// and on a phone. Saves a picture of each, and fails when a page is wider than its window or a text too pale to read:
//
//   php tools/screenshots.php                        pictures in var/screenshots
//   php tools/screenshots.php --compare=DIRECTORY    also fails when a picture changed from the one in DIRECTORY
//   php tools/screenshots.php --only=/admin/article  one page
//
// CHROME=/path/to/chrome when it is not found. Pictures compare only on the same computer: fonts differ elsewhere.

require dirname(__DIR__) . '/tests/bootstrap.php';

const ADDRESS = '127.0.0.1:8097';
const PARALLEL = 6;
const CHANGED = 0.001; // part of the pixels that may differ

$options = getopt('', ['compare:', 'only:']);
$compare = is_string($options['compare'] ?? null) ? $options['compare'] : null;
$root = dirname(__DIR__);
$output = $root . '/var/screenshots';
@mkdir($output, 0777, true);
$chrome = array_find([(string) getenv('CHROME'), '/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser', '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome', 'C:\Program Files\Google\Chrome\Application\chrome.exe', 'C:\Program Files (x86)\Microsoft\Edge\Application\msedge.exe'], static fn (string $path): bool => is_file($path))
    ?? exit("No Chrome, Chromium or Edge found: set CHROME to its path.\n");

$environment = ['TEST_TOKEN' => '-screenshots', 'APP_PREVIEW_ENV' => 'publishing_mcp', 'ADMIN_LAYOUT_CHECK' => '1'] + getenv();
$server = proc_open([PHP_BINARY, '-S', ADDRESS, '-t', "$root/tests/App/public", "$root/tests/App/public/index.php"], [['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'r'], ['file', "$output/server.log", 'w'], ['file', "$output/server.log", 'a']], $pipes, $root, $environment);
$profiles = sys_get_temp_dir() . '/ajroud-admin-screenshots-' . getmypid();
register_shutdown_function(static function () use ($server, $profiles): void {
    if (is_resource($server)) {
        proc_terminate($server);
    }
    new Symfony\Component\Filesystem\Filesystem()->remove($profiles);
});
$context = stream_context_create(['http' => ['header' => 'Authorization: Basic ' . base64_encode('admin:admin'), 'timeout' => 60]]);
for ($try = 0; @file_get_contents('http://' . ADDRESS . '/admin/?reset-demo=1', false, $context) === false; ++$try) {
    $try < 40 || exit("The demo app does not start: see $output/server.log\n");
    usleep(250_000);
}

$jobs = [];
foreach (['/admin/', '/admin/article', '/admin/article/1', '/admin/article/1/edit', '/admin/guide/1', '/admin/guide/1/edit', '/admin/guide-comment', '/admin/media-library', '/admin/two-factor'] as $page) {
    foreach (isset($options['only']) && $options['only'] !== $page ? [] : ['en', 'ar'] as $locale) {
        foreach ([['light', '1280,900'], ['dark', '1280,900'], ['light', '500,900']] as [$theme, $size]) {
            $name = trim(str_replace('/', '-', substr($page, 6)), '-') ?: 'dashboard';
            $jobs["$name.$locale.$theme." . strtok($size, ',')] = ["http://admin:admin@" . ADDRESS . "$page?_locale=$locale&_theme=$theme", $size];
        }
    }
}

$problems = [];
$running = [];
$todo = $jobs;
while ($todo !== [] || $running !== []) {
    while ($todo !== [] && count($running) < PARALLEL) {
        $name = (string) array_key_first($todo);
        [$url, $size] = array_shift($todo);
        @unlink("$output/$name.png");
        // One run gives the picture and the page, with what layout-check.js wrote in it.
        $command = [$chrome, '--headless=new', '--disable-gpu', '--no-first-run', '--hide-scrollbars', '--force-device-scale-factor=1', "--window-size=$size", "--user-data-dir=$profiles/$name", '--virtual-time-budget=5000', "--screenshot=$output/$name.png", '--dump-dom', $url];
        $running[$name] = proc_open(getenv('CI') !== false ? [...$command, '--no-sandbox'] : $command, [['pipe', 'r'], ['file', "$output/$name.html", 'w'], ['file', "$output/server.log", 'a']], $pipes);
    }
    usleep(50_000);
    foreach ($running as $name => $process) {
        if (is_resource($process) && proc_get_status($process)['running']) {
            continue;
        }
        unset($running[$name]);
        $html = (string) file_get_contents("$output/$name.html");
        unlink("$output/$name.html");
        $found = preg_match('/data-layout-problems="([^"]*)"/', $html, $match) === 1 ? json_decode(html_entity_decode($match[1]), true) : ['the page did not load'];
        $found = is_array($found) ? $found : [];
        if (!is_file("$output/$name.png")) {
            $found[] = 'no picture';
        } elseif ($compare !== null) {
            $found = [...$found, ...difference("$compare/$name.png", "$output/$name.png")];
        }
        foreach (array_filter($found, is_string(...)) as $problem) {
            $problems[] = "$name: $problem";
        }
    }
}
echo count($jobs), " pictures in $output\n", implode("\n", $problems), $problems === [] ? "No problem found.\n" : "\n";
exit($problems === [] ? 0 : 1);

/** @return list<string> */
function difference(string $before, string $after): array
{
    $old = is_file($before) ? imagecreatefrompng($before) : false;
    $new = imagecreatefrompng($after);
    if ($old === false || $new === false) {
        return ['no picture to compare with'];
    }
    [$width, $height] = [imagesx($new), imagesy($new)];
    if ([$width, $height] !== [imagesx($old), imagesy($old)]) {
        return ['the size of the picture changed'];
    }
    $changed = 0;
    for ($y = 0; $y < $height; ++$y) {
        for ($x = 0; $x < $width; ++$x) {
            $changed += imagecolorat($old, $x, $y) === imagecolorat($new, $x, $y) ? 0 : 1;
        }
    }

    return $changed > CHANGED * $width * $height ? [sprintf('%.1f%% of the picture changed', 100 * $changed / ($width * $height))] : [];
}
