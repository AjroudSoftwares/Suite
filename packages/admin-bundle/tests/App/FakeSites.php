<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\App;

use Symfony\Component\HttpClient\Response\MockResponse;

/** The internet of the tests: what each address answers, and which were asked. */
final class FakeSites
{
    /** @var array<string, array{string, array<string, mixed>}> body and response info by address */
    public static array $pages = [];
    /** @var list<string> */
    public static array $asked = [];

    /** @param array<string, mixed> $options */
    public static function answer(string $method, string $url, array $options): MockResponse
    {
        self::$asked[] = $url;
        [$body, $info] = self::$pages[$url] ?? ['', ['http_code' => 404]];

        return new MockResponse($body, $info);
    }

    public static function clear(): void
    {
        self::$pages = self::$asked = [];
    }
}
