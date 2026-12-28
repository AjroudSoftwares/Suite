<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Functional\Mcp;

use AjroudSoftwares\AdminBundle\Mcp\AgentPermissions;
use AjroudSoftwares\AdminBundle\Tests\App\DemoData;
use AjroudSoftwares\AdminBundle\Tests\App\FakeSites;
use App\Entity\Article;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/** An AI app (an HTTP client without cookies) and the person who approves it, against the test app with the module on. */
abstract class McpTestCase extends WebTestCase
{
    protected const string ENDPOINT = 'http://localhost/mcp';
    protected const string REDIRECT = 'https://claude.ai/api/mcp/auth_callback';
    protected const string ENVIRONMENT = 'test_mcp';
    protected const string VERIFIER = 'a-verifier-of-at-least-forty-three-characters-long';

    protected KernelBrowser $browser;

    protected function setUp(): void
    {
        FakeSites::clear();
        $this->browser = static::createClient(['environment' => static::ENVIRONMENT]);
        $this->browser->disableReboot();
        DemoData::load($this->em());
    }

    protected function em(): EntityManagerInterface
    {
        $manager = static::getContainer()->get(EntityManagerInterface::class);
        \assert($manager instanceof EntityManagerInterface);

        return $manager;
    }

    /** @param array<string, string> $levels */
    protected function open(array $levels): void
    {
        $permissions = static::getContainer()->get(AgentPermissions::class);
        \assert($permissions instanceof AgentPermissions);
        $permissions->save($levels);
    }

    /** @param list<string> $redirects */
    protected function register(array $redirects = [self::REDIRECT], string $name = 'Claude'): string
    {
        return $this->json('/oauth/register', ['client_name' => $name, 'redirect_uris' => $redirects, 'token_endpoint_auth_method' => 'none'])['client_id'];
    }

    /**
     * The consent page as a person sees it.
     *
     * @param array<string, string> $changes
     */
    protected function authorize(string $client, array $changes = [], string $user = 'admin'): \Symfony\Component\DomCrawler\Crawler
    {
        $query = array_filter($changes + [
            'response_type' => 'code', 'client_id' => $client, 'redirect_uri' => self::REDIRECT, 'state' => 'xyz', 'resource' => self::ENDPOINT,
            'code_challenge' => self::challenge(self::VERIFIER), 'code_challenge_method' => 'S256',
        ], static fn (string $value): bool => $value !== '');

        return $this->browser->request('GET', '/oauth/authorize?' . http_build_query($query), server: $user !== '' ? ['PHP_AUTH_USER' => $user, 'PHP_AUTH_PW' => $user] : []);
    }

    /**
     * @param array<string, string> $changes
     *
     * @return array<string, string> what the app receives at its address
     */
    protected function approve(string $client, array $changes = [], string $decision = 'approve'): array
    {
        $form = $this->authorize($client, $changes)->filter('button[value="' . $decision . '"]')->form();
        $this->browser->submit($form, serverParameters: ['PHP_AUTH_USER' => 'admin', 'PHP_AUTH_PW' => 'admin']);
        $location = (string) $this->browser->getResponse()->headers->get('Location');
        $this->assertStringStartsWith(($changes['redirect_uri'] ?? self::REDIRECT) . '?', $location);
        parse_str((string) parse_url($location, \PHP_URL_QUERY), $answer);

        return array_filter($answer, \is_string(...));
    }

    /**
     * @param array<string, string> $changes
     *
     * @return array<string, mixed>
     */
    protected function token(array $changes): array
    {
        $this->browser->request('POST', '/oauth/token', array_filter($changes + ['redirect_uri' => self::REDIRECT, 'code_verifier' => self::VERIFIER]));

        return $this->answer();
    }

    /** @return array{client: string, access_token: string, refresh_token: string} */
    protected function connect(): array
    {
        $client = $this->register();
        $tokens = $this->token(['grant_type' => 'authorization_code', 'code' => $this->approve($client)['code'], 'client_id' => $client]);
        $this->assertResponseIsSuccessful();

        return ['client' => $client] + $tokens;
    }

    /**
     * One MCP message; the whole JSON-RPC answer.
     *
     * @param array<string, mixed>  $params
     * @param array<string, string> $headers
     *
     * @return array<string, mixed>
     */
    protected function rpc(string $token, string $method, array $params = [], array $headers = []): array
    {
        $this->browser->getCookieJar()->clear();
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer ' . $token];
        foreach ($headers as $name => $value) {
            $server['HTTP_' . strtoupper(str_replace('-', '_', $name))] = $value;
        }
        $this->browser->request('POST', '/mcp', server: $server, content: json_encode(['jsonrpc' => '2.0', 'id' => 1, 'method' => $method] + ($params !== [] ? ['params' => $params] : []), \JSON_THROW_ON_ERROR));

        return $this->answer();
    }

    /**
     * What a tool answers; ['error' => …] when it refuses.
     *
     * @param array<string, mixed> $arguments
     *
     * @return array<string, mixed>
     */
    protected function tool(string $token, string $name, array $arguments = []): array
    {
        $answer = $this->rpc($token, 'tools/call', ['name' => $name, 'arguments' => $arguments]);
        $result = $answer['result'] ?? null;
        if ($result === null) {
            return ['error' => $answer['error']['message'] ?? json_encode($answer), 'closed' => true];
        }
        $this->assertSame(isset($result['structuredContent']['error']), $result['isError']);

        return $result['structuredContent'] ?? [];
    }

    /** @return list<string> */
    protected function toolNames(string $token): array
    {
        return array_column($this->rpc($token, 'tools/list')['result']['tools'], 'name');
    }

    /** Loaded again from the database. */
    protected function article(string $title): Article
    {
        $this->em()->clear();
        $article = $this->em()->getRepository(Article::class)->findOneBy(['title' => $title]);
        $this->assertNotNull($article, $title);

        return $article;
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array<string, mixed>
     */
    protected function json(string $path, ?array $data = null): array
    {
        $this->browser->request($data === null ? 'GET' : 'POST', $path, server: ['CONTENT_TYPE' => 'application/json'], content: $data !== null ? json_encode($data, \JSON_THROW_ON_ERROR) : null);

        return $this->answer();
    }

    protected static function challenge(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    /** @return array<string, mixed> */
    private function answer(): array
    {
        $data = json_decode((string) $this->browser->getResponse()->getContent(), true);

        return \is_array($data) ? $data : [];
    }
}
