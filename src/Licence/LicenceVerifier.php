<?php

declare(strict_types=1);

namespace App\Licence;

use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Checks a licence key offline against our public keys (config/packages/licence.yaml, several to allow rotation).
 * No phone-home: works on servers without internet access.
 */
final readonly class LicenceVerifier
{
    /** @param list<string> $publicKeys base64 Ed25519 public keys */
    public function __construct(
        #[Autowire('%app.licence_public_keys%')]
        private array $publicKeys,
    ) {
    }

    public function verify(string $key): Licence
    {
        $parts = explode('.', trim($key));
        if (\count($parts) !== 2) {
            throw new InvalidLicence('This is not a licence key.');
        }
        $payload = self::decode($parts[0]);
        $signature = self::decode($parts[1]);
        if ($payload === null || $signature === null || \strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES) {
            throw new InvalidLicence('This is not a licence key.');
        }
        if (!$this->isSigned($payload, $signature)) {
            throw new InvalidLicence('This licence key was not issued for Ajroud Suite.');
        }
        $data = json_decode($payload, true);
        if (!\is_array($data)) {
            throw new InvalidLicence('The licence content is unreadable.');
        }

        return Licence::fromArray($data);
    }

    /**
     * @param non-empty-string $payload
     * @param non-empty-string $signature
     */
    private function isSigned(string $payload, string $signature): bool
    {
        foreach ($this->publicKeys as $publicKey) {
            $raw = base64_decode($publicKey, true);
            if ($raw !== false && \strlen($raw) === SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES && sodium_crypto_sign_verify_detached($signature, $payload, $raw)) {
                return true;
            }
        }

        return false;
    }

    /** @return non-empty-string|null */
    private static function decode(string $part): ?string
    {
        $decoded = base64_decode(strtr($part, '-_', '+/'), true);

        return $decoded === false || $decoded === '' ? null : $decoded;
    }
}
