<?php

namespace App\Tests\Unit\Licence;

use App\Licence\InvalidLicence;
use App\Licence\Licence;
use App\Licence\LicenceVerifier;
use PHPUnit\Framework\TestCase;

class LicenceVerifierTest extends TestCase
{
    private LicenceVerifier $verifier;

    protected function setUp(): void
    {
        $public = base64_encode(sodium_crypto_sign_publickey_from_secretkey(base64_decode(TestLicences::SECRET_KEY, true) ?: ''));
        $this->verifier = new LicenceVerifier(['not-a-key', $public]);
    }

    public function testValidKey(): void
    {
        $licence = $this->verifier->verify(TestLicences::key(new Licence('l1', 'ACME', ['portal'], new \DateTimeImmutable('2030-01-01'), 2)));

        $this->assertSame('ACME', $licence->customer);
        $this->assertTrue($licence->covers('portal'));
        $this->assertFalse($licence->covers('cloud'));
        $this->assertSame(2, $licence->installs);
        $this->assertFalse($licence->isExpired(new \DateTimeImmutable('2029-12-31')));
        $this->assertTrue($licence->isExpired(new \DateTimeImmutable('2030-01-02')));
    }

    public function testStarCoversEveryModule(): void
    {
        $licence = $this->verifier->verify(TestLicences::key(new Licence('l2', 'ACME', ['*'], new \DateTimeImmutable('2030-01-01'))));

        $this->assertTrue($licence->covers('anything'));
    }

    public function testTamperedKeyIsRefused(): void
    {
        $key = TestLicences::key(new Licence('l3', 'ACME', ['portal'], new \DateTimeImmutable('2030-01-01')));
        [, $signature] = explode('.', $key);
        $forged = TestLicences::encode((string) json_encode(['id' => 'l3', 'customer' => 'ACME', 'modules' => ['*'], 'expires' => '2099-01-01', 'installs' => 99])) . '.' . $signature;

        $this->expectException(InvalidLicence::class);
        $this->verifier->verify($forged);
    }

    public function testKeyFromAnotherIssuerIsRefused(): void
    {
        $other = base64_encode(sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair()));

        $this->expectException(InvalidLicence::class);
        $this->expectExceptionMessage('not issued for Ajroud Suite');
        $this->verifier->verify(TestLicences::key(new Licence('l4', 'ACME', ['*'], new \DateTimeImmutable('2030-01-01')), $other));
    }

    public function testGarbageIsRefused(): void
    {
        $this->expectException(InvalidLicence::class);
        $this->verifier->verify('hello');
    }
}
