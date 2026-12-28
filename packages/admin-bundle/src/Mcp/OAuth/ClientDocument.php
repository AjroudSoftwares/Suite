<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Mcp\OAuth;

use AjroudSoftwares\AdminBundle\Mcp\McpSettings;
use AjroudSoftwares\AdminBundle\Mcp\McpUrls;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Reads the document describing an app whose client_id is an https address (Client ID Metadata Documents). The
 * address comes from the browser, so the request is limited: https, public addresses only (the client passed is a
 * NoPrivateNetworkHttpClient), no redirect, 16 KB, 5 seconds.
 *
 * @internal
 */
final readonly class ClientDocument
{
    private const int MAX_BYTES = 16384;
    private const int SECONDS = 5;

    public function __construct(private McpSettings $settings, private McpUrls $urls, private ?HttpClientInterface $http = null)
    {
    }

    /** Whether this server reads such documents (symfony/http-client is installed). */
    public function isSupported(): bool
    {
        return $this->http !== null;
    }

    public static function isAddress(string $clientId): bool
    {
        return str_starts_with($clientId, 'https://');
    }

    /**
     * @return array{name: string, redirectUris: list<string>}
     *
     * @throws InvalidClient
     */
    public function read(string $url): array
    {
        $this->assertAddress($url);
        $data = json_decode($this->fetch($url), true);
        if (!\is_array($data)) {
            throw new InvalidClient('The app\'s metadata document is not a JSON object.');
        }
        if (($data['client_id'] ?? null) !== $url) {
            throw new InvalidClient('The client_id in the app\'s metadata document is not its own address.');
        }
        if (($data['token_endpoint_auth_method'] ?? 'none') !== 'none' || isset($data['client_secret'])) {
            throw new InvalidClient('The app\'s metadata document must use token_endpoint_auth_method "none".');
        }
        $name = \is_string($data['client_name'] ?? null) ? trim($data['client_name']) : '';
        $redirectUris = RedirectUris::validate($data['redirect_uris'] ?? null, $this->settings->redirectSchemes);
        if ($name === '' || $redirectUris === null) {
            throw new InvalidClient('The app\'s metadata document needs a client_name and 1 to 10 redirect_uris (https, or http on localhost).');
        }

        return ['name' => mb_substr($name, 0, 100), 'redirectUris' => $redirectUris];
    }

    private function assertAddress(string $url): void
    {
        $parts = parse_url($url);
        $path = \is_array($parts) ? $parts['path'] ?? '/' : '/';
        if (!self::isAddress($url) || !\is_array($parts) || \strlen($url) > 500 || !isset($parts['host']) || isset($parts['user']) || isset($parts['pass'])
            || preg_match('/[#\\\\\x00-\x20\x7F]/', $url) === 1 || $path === '/' || preg_match('#/\.{1,2}(/|$)#', $path) === 1) {
            throw new InvalidClient('The client_id must be the https address of a document, without fragment, user name or "..".');
        }
        if (str_starts_with($url, $this->urls->issuer() . '/')) {
            throw new InvalidClient('The client_id cannot be an address of this site.');
        }
    }

    private function fetch(string $url): string
    {
        if ($this->http === null) {
            throw new InvalidClient('This server does not read metadata documents: the app must register first.');
        }
        try {
            $response = $this->http->request('GET', $url, [
                'headers' => ['Accept' => 'application/json'],
                'max_redirects' => 0,
                'timeout' => self::SECONDS,
                'max_duration' => self::SECONDS,
                'buffer' => false,
            ]);
            if ($response->getStatusCode() !== 200) {
                $response->cancel();
                throw new InvalidClient(\sprintf('The app\'s metadata document answered with status %d.', $response->getStatusCode()));
            }
            $body = '';
            foreach ($this->http->stream($response, self::SECONDS) as $chunk) {
                $body .= $chunk->getContent();
                if (\strlen($body) > self::MAX_BYTES) {
                    $response->cancel();
                    throw new InvalidClient(\sprintf('The app\'s metadata document is larger than %d bytes.', self::MAX_BYTES));
                }
            }

            return $body;
        } catch (ExceptionInterface $e) {
            throw new InvalidClient('The app\'s metadata document could not be read.', 0, $e);
        }
    }
}
