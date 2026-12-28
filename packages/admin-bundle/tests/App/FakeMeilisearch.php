<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\App;

use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

/** Answers as Meilisearch does, as far as MeilisearchEngine uses it: finds documents containing the text. */
final class FakeMeilisearch
{
    /** @var array<string, array<string, array<string, string>>> index => key => document */
    public static array $indexes = [];
    /** @var array<string, array<mixed>> index => settings */
    public static array $settings = [];
    /** @var list<string> */
    public static array $authorizations = [];
    public static bool $isDown = false;

    public static function reset(): void
    {
        self::$indexes = self::$settings = self::$authorizations = [];
        self::$isDown = false;
    }

    /** @param array<string, mixed> $options */
    public static function answer(string $method, string $url, array $options): JsonMockResponse
    {
        if (self::$isDown) {
            throw new TransportException('Connection refused');
        }
        self::$authorizations = array_values(array_unique([...self::$authorizations, implode('', (array) (((array) ($options['normalized_headers'] ?? []))['authorization'] ?? []))]));
        preg_match('#^http://localhost:7700/indexes/(\w+)(/[^?]+)(\?.*)?$#D', $url, $parts);
        [, $index, $path] = $parts;
        /** @var array<mixed> $body */
        $body = \is_string($options['body'] ?? null) && $options['body'] !== '' ? json_decode($options['body'], true, flags: \JSON_THROW_ON_ERROR) : [];
        $task = new JsonMockResponse(['taskUid' => 1, 'status' => 'enqueued'], ['http_code' => 202]);
        if (!isset(self::$indexes[$index]) && !\in_array("$method $path", ['PATCH /settings', 'POST /documents'], true)) {
            return new JsonMockResponse(['message' => "Index `$index` not found.", 'code' => 'index_not_found', 'type' => 'invalid_request'], ['http_code' => 404]);
        }
        self::$indexes[$index] ??= [];
        switch ("$method $path") {
            case 'PATCH /settings':
                self::$settings[$index] = $body;

                return $task;
            case 'POST /documents':
                /** @var list<array<string, string>> $body */
                self::$indexes[$index] = array_column($body, null, '_key') + self::$indexes[$index];

                return $task;
            case 'POST /documents/delete-batch':
                /** @var list<string> $body */
                self::$indexes[$index] = array_diff_key(self::$indexes[$index], array_flip($body));

                return $task;
            case 'DELETE /documents':
                self::$indexes[$index] = [];

                return $task;
            case 'POST /search':
                return self::search(self::$indexes[$index], $body);
        }

        return new JsonMockResponse(['code' => 'not_found'], ['http_code' => 404]);
    }

    /**
     * @param array<string, array<string, string>> $documents
     * @param array<mixed>                         $query
     */
    private static function search(array $documents, array $query): JsonMockResponse
    {
        ['q' => $text, 'highlightPreTag' => $pre, 'highlightPostTag' => $post] = $query;
        \assert(\is_string($text) && \is_string($pre) && \is_string($post));
        $hits = [];
        foreach ($documents as $document) {
            $formatted = array_map(static fn (string $value): string => (string) preg_replace('/' . preg_quote($text, '/') . '/iu', $pre . '$0' . $post, $value), $document);
            if ($formatted !== $document) {
                $hits[] = $document + ['_formatted' => $formatted];
            }
        }

        return new JsonMockResponse(['hits' => $hits, 'estimatedTotalHits' => \count($hits)]);
    }
}
