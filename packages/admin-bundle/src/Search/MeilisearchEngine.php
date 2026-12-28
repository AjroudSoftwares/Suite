<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Search;

use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Meilisearch, through its HTTP API. It works through what it receives in the background: a change is found a moment
 * after put().
 *
 * @internal
 */
final readonly class MeilisearchEngine implements SearchEngine
{
    /** Words kept around a match. */
    private const int EXTRACT = 30;

    /** Languages Meilisearch knows; it refuses the others, and finds them out by itself when none is named. */
    private const array LANGUAGES = ['af', 'ar', 'az', 'bg', 'bn', 'ca', 'cs', 'da', 'de', 'el', 'en', 'es', 'et', 'fa', 'fi', 'fr', 'he', 'hi', 'hr', 'hu', 'hy', 'id', 'it', 'ja', 'ka', 'ko', 'lt', 'lv', 'nl', 'pl', 'pt', 'ro', 'ru', 'sk', 'sl', 'sr', 'sv', 'ta', 'th', 'tr', 'uk', 'ur', 'vi', 'zh'];

    /** Signs it would take for letters: "new" must be found in "<b>new</b>" and "size=new". */
    private const array SEPARATORS = ['<', '>', '=', '^', '~', '|', '$', '°'];

    public function __construct(private HttpClientInterface $http, private string $url, #[\SensitiveParameter] private string $key, private string $prefix)
    {
    }

    public function configure(string $index, array $fields, string $locale): void
    {
        $this->send('PATCH', $index, '/settings', ['searchableAttributes' => $fields, 'separatorTokens' => self::SEPARATORS] + (self::languages($locale) !== [] ? ['localizedAttributes' => [['attributePatterns' => ['*'], 'locales' => self::languages($locale)]]] : []));
    }

    public function put(string $index, array $texts): void
    {
        $documents = [];
        foreach ($texts as $id => $fields) {
            $documents[] = ['_key' => self::key((string) $id), '_record' => (string) $id] + $fields;
        }
        $this->send('POST', $index, '/documents?primaryKey=_key', $documents);
    }

    public function remove(string $index, array $ids): void
    {
        $this->send('POST', $index, '/documents/delete-batch', array_map(self::key(...), $ids), missing: true);
    }

    public function clear(string $index): void
    {
        $this->send('DELETE', $index, '/documents', missing: true);
    }

    public function find(string $index, string $text, array $fields, string $locale, int $limit, int $offset): EngineResult
    {
        $answer = $this->send('POST', $index, '/search', [
            'q' => $text,
            'limit' => $limit,
            'offset' => $offset,
            'attributesToRetrieve' => ['_record', ...$fields],
            'attributesToHighlight' => $fields,
            'attributesToCrop' => $fields,
            'cropLength' => self::EXTRACT,
            'highlightPreTag' => EngineResult::MARK,
            'highlightPostTag' => EngineResult::UNMARK,
        ] + (self::languages($locale) !== [] ? ['locales' => self::languages($locale)] : []));
        $texts = [];
        foreach (\is_array($answer['hits'] ?? null) ? $answer['hits'] : [] as $hit) {
            $id = \is_array($hit) ? $hit['_record'] ?? null : null;
            if (\is_string($id)) {
                $texts[$id] = array_filter(array_intersect_key((array) ($hit['_formatted'] ?? []), array_flip($fields)), \is_string(...));
            }
        }

        return new EngineResult($texts, \is_int($answer['estimatedTotalHits'] ?? null) ? $answer['estimatedTotalHits'] : \count($texts));
    }

    /**
     * @param array<mixed>|null $json
     * @param bool              $missing an index that does not exist is fine
     *
     * @return array<mixed>
     */
    private function send(string $method, string $index, string $path, ?array $json = null, bool $missing = false): array
    {
        $url = rtrim($this->url, '/') . '/indexes/' . rawurlencode($this->prefix . $index) . $path;
        try {
            $response = $this->http->request($method, $url, ['timeout' => 5, 'max_redirects' => 0]
                + ($this->key !== '' ? ['auth_bearer' => $this->key] : [])
                + ($json !== null ? ['json' => $json] : []));
            $status = $response->getStatusCode();
            if ($status < 300) {
                return $response->toArray(false);
            }
            $error = json_decode($response->getContent(false), true);
        } catch (ExceptionInterface $e) {
            throw new SearchUnavailable(\sprintf('Meilisearch did not answer: %s', $e->getMessage()), previous: $e);
        }
        $code = \is_array($error) && \is_string($error['code'] ?? null) ? $error['code'] : 'no code';
        if ($missing && $code === 'index_not_found') {
            return [];
        }

        throw new SearchUnavailable(\sprintf('Meilisearch refused (HTTP %d, %s).%s', $status, $code, $code === 'index_not_found' ? ' Run admin:search:index once.' : ''));
    }

    /** Meilisearch accepts only letters, digits, - and _ in a key. */
    private static function key(string $id): string
    {
        return preg_match('/^[A-Za-z0-9-]{1,100}$/D', $id) === 1 ? $id : '_' . hash('sha256', $id);
    }

    /** @return list<string> */
    private static function languages(string $locale): array
    {
        return array_values(array_intersect([strtolower(substr($locale, 0, 2))], self::LANGUAGES));
    }
}
