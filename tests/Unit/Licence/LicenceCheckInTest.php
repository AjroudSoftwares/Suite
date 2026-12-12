<?php

declare(strict_types=1);

namespace App\Tests\Unit\Licence;

use App\Licence\Licence;
use App\Licence\LicenceCheckIn;
use App\Licence\LicenceStatus;
use App\Licence\LicenceVerifier;
use App\Module\Modules;
use App\Suite;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** The install's side of the daily check-in: what it sends, which answers it trusts, what a revocation changes. */
class LicenceCheckInTest extends KernelTestCase
{
    private string $dir;
    private LicenceVerifier $verifier;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/licence-check-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/var/data', 0777, true);
        $this->verifier = new LicenceVerifier([base64_encode(sodium_crypto_sign_publickey_from_secretkey((string) base64_decode(TestLicences::SECRET_KEY, true)))]);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/var/data/*') ?: []);
        rmdir($this->dir . '/var/data');
        rmdir($this->dir . '/var');
        rmdir($this->dir);
        parent::tearDown();
    }

    public function testCommunitySendsOnlyItsVersion(): void
    {
        $sent = null;
        $checkIn = $this->checkIn(null, function (string $method, string $url, array $options) use (&$sent): MockResponse {
            $sent = json_decode($options['body'], true);
            $this->assertSame('https://licences.example/api/licence/check', $url);

            return $this->answer(['licence' => null, 'status' => 'none', 'latest' => '9.0.0']);
        });

        $saved = $checkIn->run();
        $this->assertSame(['version' => Suite::VERSION], $sent);
        $this->assertSame('none', $saved['status']);
        $this->assertSame('9.0.0', $checkIn->newerRelease());
        $this->assertFalse($checkIn->isDue(), 'once a day');
    }

    public function testARevokedLicenceBringsTheWarningBack(): void
    {
        $key = TestLicences::key(new Licence('l1', 'ACME', ['*'], new \DateTimeImmutable('2099-01-01')));
        $sent = null;
        $checkIn = $this->checkIn($key, function (string $method, string $url, array $options) use (&$sent): MockResponse {
            $sent = json_decode($options['body'], true);

            return $this->answer(['licence' => 'l1', 'status' => 'revoked', 'latest' => Suite::VERSION]);
        }, $status);

        $this->assertFalse($status->isRevoked());
        $checkIn->run();
        $this->assertSame($key, $sent['key']);
        $this->assertArrayHasKey('url', $sent);
        $this->assertTrue($status->isRevoked());
        $this->assertNull($checkIn->newerRelease());
    }

    public function testAnswersNotSignedByUsOrAboutAnotherLicenceAreIgnored(): void
    {
        $key = TestLicences::key(new Licence('l1', 'ACME', ['*'], new \DateTimeImmutable('2099-01-01')));
        $forger = base64_encode(sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair()));
        foreach ([$this->answer(['licence' => 'l1', 'status' => 'revoked'], $forger), $this->answer(['licence' => 'other', 'status' => 'revoked']), new MockResponse('down', ['http_code' => 500])] as $response) {
            $checkIn = $this->checkIn($key, static fn () => $response, $status);
            $this->assertArrayHasKey('error', $checkIn->run());
            $this->assertFalse($status->isRevoked());
        }
    }

    /** @param-out LicenceStatus $status */
    private function checkIn(?string $key, callable $server, ?LicenceStatus &$status = null): LicenceCheckIn
    {
        $modules = static::getContainer()->get(Modules::class);
        $status = new LicenceStatus($this->verifier, $modules, $key, $this->dir);

        return new LicenceCheckIn(new MockHttpClient($server), $status, $this->verifier, $modules, $this->dir, ['website' => 'https://acme.example'], 'https://licences.example', '1');
    }

    /** @param array<string, mixed> $data */
    private function answer(array $data, string $secretKey = TestLicences::SECRET_KEY): MockResponse
    {
        $payload = json_encode($data + ['checked' => (new \DateTimeImmutable())->format(\DATE_ATOM)], JSON_THROW_ON_ERROR);
        $token = TestLicences::encode($payload) . '.' . TestLicences::encode(sodium_crypto_sign_detached($payload, (string) base64_decode($secretKey, true)));

        return new MockResponse(json_encode(['answer' => $token], JSON_THROW_ON_ERROR));
    }
}
