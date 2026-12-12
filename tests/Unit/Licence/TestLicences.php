<?php

namespace App\Tests\Unit\Licence;

use App\Licence\Licence;

/** Signs licences with the test-only key pair of config/packages/licence.yaml (when@test). */
final class TestLicences
{
    public const string SECRET_KEY = 'X6AH6Lyn3PLgSy3/CztLLY6mIItAluUXW0asBHAYIFNz5mPGIQSoC5yC4+0tQ1yOrqJnSUT08ArVhLkf7SJmXA==';

    public static function key(Licence $licence, string $secretKey = self::SECRET_KEY): string
    {
        $payload = json_encode($licence->toArray(), JSON_THROW_ON_ERROR);
        $signature = sodium_crypto_sign_detached($payload, base64_decode($secretKey, true) ?: '');

        return self::encode($payload) . '.' . self::encode($signature);
    }

    public static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
