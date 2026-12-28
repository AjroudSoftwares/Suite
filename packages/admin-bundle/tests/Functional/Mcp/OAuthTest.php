<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Functional\Mcp;

use AjroudSoftwares\AdminBundle\Mcp\Entity\AgentClient;
use AjroudSoftwares\AdminBundle\Mcp\Entity\AgentGrant;
use AjroudSoftwares\AdminBundle\Tests\App\FakeSites;
use PHPUnit\Framework\Attributes\DataProvider;

/** How an AI app connects with only the address of the server, and how its tokens stop working. */
final class OAuthTest extends McpTestCase
{
    private const string DOCUMENT = 'https://app.example/mcp/client.json';

    public function testDiscoveryFromTheFirstRefusedCall(): void
    {
        $this->json('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list']);
        $this->assertResponseStatusCodeSame(401);
        $challenge = (string) $this->browser->getResponse()->headers->get('WWW-Authenticate');
        $this->assertSame('Bearer resource_metadata="http://localhost/.well-known/oauth-protected-resource/mcp", scope="mcp"', $challenge);

        $resource = $this->json('/.well-known/oauth-protected-resource/mcp');
        $this->assertSame(self::ENDPOINT, $resource['resource']);
        $server = $this->json('/.well-known/oauth-authorization-server');
        $this->assertSame($resource['authorization_servers'], [$server['issuer']]);
        $this->assertSame(['S256'], $server['code_challenge_methods_supported']);
        $this->assertTrue($server['client_id_metadata_document_supported']);
        $this->assertContains('none', $server['token_endpoint_auth_methods_supported']);
        foreach (['authorization_endpoint', 'token_endpoint', 'registration_endpoint', 'revocation_endpoint'] as $name) {
            $this->assertStringStartsWith('http://localhost/oauth/', $server[$name]);
        }
    }

    public function testAnAppThatRegistersConnectsAfterAPersonApproves(): void
    {
        $this->open(['article' => 'draft']);
        $client = $this->register();
        $this->authorize($client, user: '');
        $this->assertResponseStatusCodeSame(401, 'login first');
        $this->authorize($client, user: 'editor');
        $this->assertResponseStatusCodeSame(403, 'only the admin role approves');

        $page = $this->authorize($client);
        $this->assertResponseIsSuccessful();
        $text = $page->filter('form.admin-confirm')->text();
        foreach (['"Claude"', '(admin)', 'Nothing confirms this name', 'return to claude.ai', 'Articles: Read and write drafts'] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }
        $this->assertStringNotContainsString('Categories', $text);
        $this->assertResponseHeaderSame('X-Frame-Options', 'DENY');
        $this->assertStringContainsString("frame-ancestors 'none'", (string) $this->browser->getResponse()->headers->get('Content-Security-Policy'));

        $answer = $this->approve($client);
        $this->assertSame(['xyz', 'http://localhost'], [$answer['state'], $answer['iss']]);
        $tokens = $this->token(['grant_type' => 'authorization_code', 'code' => $answer['code'], 'client_id' => $client, 'resource' => self::ENDPOINT]);
        $this->assertSame(['Bearer', 3600], [$tokens['token_type'], $tokens['expires_in']]);
        $this->assertContains('article_list', $this->toolNames($tokens['access_token']));

        $stored = json_encode($this->em()->getConnection()->fetchAllAssociative('SELECT * FROM mcp_grant'), \JSON_THROW_ON_ERROR);
        foreach ([$answer['code'], $tokens['access_token'], $tokens['refresh_token']] as $secret) {
            $this->assertStringNotContainsString($secret, $stored);
        }
    }

    public function testAnAppKnownByItsMetadataDocumentConnectsWithoutRegistering(): void
    {
        $this->publish(['client_id' => self::DOCUMENT, 'client_name' => 'Example app', 'redirect_uris' => [self::REDIRECT, 'http://127.0.0.1/callback'], 'token_endpoint_auth_method' => 'none']);
        $this->authorize(self::DOCUMENT, user: '');
        $this->assertSame([], FakeSites::$asked, 'nobody makes the server send a request before logging in');

        $this->assertStringContainsString('confirmed by app.example', $this->authorize(self::DOCUMENT)->filter('form.admin-confirm')->text());
        $code = $this->approve(self::DOCUMENT, ['redirect_uri' => 'http://127.0.0.1:52113/callback'])['code'];
        $tokens = $this->token(['grant_type' => 'authorization_code', 'code' => $code, 'client_id' => self::DOCUMENT, 'redirect_uri' => 'http://127.0.0.1:52113/callback']);
        $this->assertResponseIsSuccessful();
        $this->assertArrayHasKey('result', $this->rpc($tokens['access_token'], 'ping'));
        $this->assertSame([self::DOCUMENT], FakeSites::$asked, 'read once a day');

        $this->em()->getConnection()->executeStatement("UPDATE mcp_client SET metadata_read_at = '2026-01-01 00:00:00'");
        $this->em()->clear();
        $this->publish(['client_id' => self::DOCUMENT, 'client_name' => 'Example app', 'redirect_uris' => ['https://app.example/new']]);
        $this->authorize(self::DOCUMENT);
        $this->assertResponseStatusCodeSame(400, 'an address the app no longer declares is refused');
    }

    /** @return iterable<string, array{string, array<string, mixed>|string, array<string, mixed>}> */
    public static function badDocuments(): iterable
    {
        $good = ['client_id' => self::DOCUMENT, 'client_name' => 'App', 'redirect_uris' => [self::REDIRECT]];
        yield 'another client_id' => [self::DOCUMENT, ['client_id' => 'https://other.example/c.json'] + $good, []];
        yield 'a secret' => [self::DOCUMENT, $good + ['token_endpoint_auth_method' => 'client_secret_post'], []];
        yield 'no name' => [self::DOCUMENT, ['client_name' => ' '] + $good, []];
        yield 'http address' => [self::DOCUMENT, ['redirect_uris' => ['http://evil.example/cb']] + $good, []];
        yield 'not JSON' => [self::DOCUMENT, '<html>', []];
        yield 'a redirect' => [self::DOCUMENT, $good, ['http_code' => 302, 'response_headers' => ['Location' => 'https://elsewhere.example/c.json']]];
        yield 'too large' => [self::DOCUMENT, $good + ['padding' => str_repeat('x', 20000)], []];
        yield 'timeout' => [self::DOCUMENT, $good, ['error' => 'timeout']];
        yield 'without a path' => ['https://app.example/', ['client_id' => 'https://app.example/'] + $good, []];
        yield 'dot segments' => ['https://app.example/a/../c.json', ['client_id' => 'https://app.example/a/../c.json'] + $good, []];
        yield 'user name' => ['https://claude.ai@app.example/c.json', ['client_id' => 'https://claude.ai@app.example/c.json'] + $good, []];
    }

    /**
     * @param array<string, mixed>|string $document
     * @param array<string, mixed>        $info
     */
    #[DataProvider('badDocuments')]
    public function testABadMetadataDocumentIsRefused(string $url, array|string $document, array $info): void
    {
        $this->publish($document, $info, $url);
        $this->authorize($url);
        $this->assertResponseStatusCodeSame(400);
        $this->assertFalse($this->browser->getResponse()->headers->has('Location'), 'nothing is sent to an app that is not trusted');
        $this->assertSame(0, $this->em()->getRepository(AgentClient::class)->count());
    }

    public function testRegistrationRefusesDangerousAddresses(): void
    {
        foreach (['http://evil.example/cb', 'javascript://x/%0aalert(1)', 'data://text/html,x', 'file://host/x', 'http://192.168.1.10/cb', 'https://a.example/cb#x', 'https://claude.ai\\@evil.example/cb', 'https://user@evil.example/cb', "https://a.example/\ncb"] as $uri) {
            $this->json('/oauth/register', ['redirect_uris' => [$uri]]);
            $this->assertResponseStatusCodeSame(400, $uri);
        }
    }

    public function testOnlyThePortOfThisComputerMayDiffer(): void
    {
        $client = new AgentClient('ports', null, 'App', ['http://127.0.0.1/callback', 'http://localhost/callback', 'https://app.example/cb']);
        $this->assertTrue($client->allowsRedirect('http://127.0.0.1:5000/callback'));
        $this->assertTrue($client->allowsRedirect('http://localhost:33418/callback'));
        foreach (['http://127.0.0.1:5000/other', 'https://127.0.0.1:5000/callback', 'http://127.0.0.1:80@evil.example/callback', 'http://127.0.0.1.evil.example/callback', 'http://localhost.evil.example/callback', "http://127.0.0.1:5000/callback\n", 'https://app.example:8443/cb', 'https://app.example/cb/', 'https://app.example/cb?x=1'] as $uri) {
            $this->assertFalse($client->allowsRedirect($uri), $uri);
        }
    }

    public function testTheRequestIsCheckedBeforeTheAppIsAnswered(): void
    {
        $client = $this->register();
        $this->authorize($client, ['redirect_uri' => 'https://evil.example/cb']);
        $this->assertResponseStatusCodeSame(400);
        $this->authorize('unknown');
        $this->assertResponseStatusCodeSame(400);
        foreach (['invalid_request' => ['code_challenge_method' => 'plain'], 'invalid_target' => ['resource' => 'https://other.example/mcp'], 'unsupported_response_type' => ['response_type' => 'token']] as $error => $change) {
            $this->authorize($client, $change);
            $this->assertStringStartsWith(self::REDIRECT . '?error=' . $error, (string) $this->browser->getResponse()->headers->get('Location'));
        }
        $this->authorize($client, ['code_challenge' => '']);
        $this->assertStringContainsString('error=invalid_request', (string) $this->browser->getResponse()->headers->get('Location'), 'PKCE is required');
        $this->assertSame('access_denied', $this->approve($client, decision: 'deny')['error']);
        $this->browser->request('POST', '/oauth/authorize', ['client_id' => $client, 'redirect_uri' => self::REDIRECT, 'response_type' => 'code', 'code_challenge' => self::challenge(self::VERIFIER), 'code_challenge_method' => 'S256', 'decision' => 'approve'], server: ['PHP_AUTH_USER' => 'admin', 'PHP_AUTH_PW' => 'admin']);
        $this->assertResponseStatusCodeSame(403, 'no approval without the CSRF token of the page');
        $this->assertSame(0, $this->em()->getRepository(AgentGrant::class)->count());
    }

    public function testACodeWorksOnceAndItsReuseClosesTheConnection(): void
    {
        $client = $this->register();
        $exchange = ['grant_type' => 'authorization_code', 'code' => $this->approve($client)['code'], 'client_id' => $client];
        $this->token($exchange + ['code_verifier' => str_repeat('w', 64)]);
        $this->assertResponseStatusCodeSame(400);
        $this->token($exchange + ['redirect_uri' => 'https://claude.ai/other']);
        $this->assertResponseStatusCodeSame(400);
        $this->assertSame('invalid_target', $this->token($exchange + ['resource' => 'https://other.example/mcp'])['error']);
        $this->assertSame('invalid_grant', $this->token(['client_id' => $this->register(name: 'Other')] + $exchange)['error']);
        $tokens = $this->token($exchange);
        $this->assertArrayHasKey('result', $this->rpc($tokens['access_token'], 'ping'));

        $this->assertSame('invalid_grant', $this->token($exchange)['error']);
        $this->rpc($tokens['access_token'], 'ping');
        $this->assertResponseStatusCodeSame(401, 'someone else has the code: its tokens stop too');
    }

    public function testAnExpiredCodeIsRefused(): void
    {
        $client = $this->register();
        $code = $this->approve($client)['code'];
        $this->em()->getConnection()->executeStatement("UPDATE mcp_grant SET expires = '2026-01-01 00:00:00'");
        $this->em()->clear();
        $this->assertSame('invalid_grant', $this->token(['grant_type' => 'authorization_code', 'code' => $code, 'client_id' => $client])['error']);
    }

    public function testRefreshTokensAreReplacedAndTheReuseOfAnOldOneIsTheft(): void
    {
        $first = $this->connect();
        $refresh = ['grant_type' => 'refresh_token', 'client_id' => $first['client']];
        $second = $this->token($refresh + ['refresh_token' => $first['refresh_token']]);
        $this->assertNotSame($first['refresh_token'], $second['refresh_token']);
        $this->rpc($first['access_token'], 'ping');
        $this->assertResponseStatusCodeSame(401);
        $this->assertStringContainsString('error="invalid_token"', (string) $this->browser->getResponse()->headers->get('WWW-Authenticate'));
        $third = $this->token($refresh + ['refresh_token' => $second['refresh_token']]);
        $this->assertArrayHasKey('result', $this->rpc($third['access_token'], 'ping'));

        $this->assertSame('invalid_grant', $this->token($refresh + ['refresh_token' => $first['refresh_token']])['error']);
        $this->rpc($third['access_token'], 'ping');
        $this->assertResponseStatusCodeSame(401);
        $this->assertSame('invalid_grant', $this->token($refresh + ['refresh_token' => $third['refresh_token']])['error']);
    }

    public function testAConnectionFromBeforeTokenFamiliesKeepsWorking(): void
    {
        $tokens = $this->connect();
        // As the Suite's module stored it: no server, no family, a refresh token in one part.
        $this->em()->getConnection()->executeStatement('UPDATE mcp_grant SET resource = NULL, family_hash = NULL, code_hash = NULL, code_used_at = NULL, refresh_hash = ?', [hash('sha256', 'an-old-refresh-token')]);
        $this->em()->clear();
        $this->assertArrayHasKey('result', $this->rpc($tokens['access_token'], 'ping'));
        $refresh = ['grant_type' => 'refresh_token', 'client_id' => $tokens['client']];
        $new = $this->token($refresh + ['refresh_token' => 'an-old-refresh-token']);
        $this->assertArrayHasKey('result', $this->rpc($new['access_token'], 'ping'));
        $newer = $this->token($refresh + ['refresh_token' => $new['refresh_token']]);
        $this->token($refresh + ['refresh_token' => $new['refresh_token']]);
        $this->rpc($newer['access_token'], 'ping');
        $this->assertResponseStatusCodeSame(401, 'protected against theft from its first refresh');
    }

    public function testExpiredRevokedAndForeignTokensAreRefused(): void
    {
        $token = $this->connect()['access_token'];
        $set = function (string $sql, string $why) use ($token): void {
            $this->em()->getConnection()->executeStatement('UPDATE mcp_grant SET ' . $sql);
            $this->em()->clear();
            $this->rpc($token, 'ping');
            $this->assertResponseStatusCodeSame(401, $why);
        };
        $set("resource = 'https://other.example/mcp'", 'issued for another server');
        $set("resource = NULL, access_expires = '2026-01-01 00:00:00'", 'expired');
        $set("access_expires = '2126-01-01 00:00:00', revoked_at = '2026-01-01 00:00:00'", 'revoked');
        $set("revoked_at = NULL, username = 'gone'", 'its user no longer exists');
        $this->rpc('unknown', 'ping');
        $this->assertResponseStatusCodeSame(401);
    }

    public function testAnAppRevokesItsOwnConnectionOnly(): void
    {
        $tokens = $this->connect();
        $this->browser->request('POST', '/oauth/revoke', ['client_id' => $this->register(name: 'Other'), 'token' => $tokens['access_token']]);
        $this->assertResponseIsSuccessful();
        $this->assertArrayHasKey('result', $this->rpc($tokens['access_token'], 'ping'));
        $this->browser->request('POST', '/oauth/revoke', ['client_id' => $tokens['client'], 'token' => $tokens['refresh_token']]);
        $this->rpc($tokens['access_token'], 'ping');
        $this->assertResponseStatusCodeSame(401);
    }

    /**
     * @param array<string, mixed>|string $document
     * @param array<string, mixed>        $info
     */
    private function publish(array|string $document, array $info = [], string $url = self::DOCUMENT): void
    {
        FakeSites::$pages[$url] = [\is_string($document) ? $document : json_encode($document, \JSON_THROW_ON_ERROR), $info];
    }
}
