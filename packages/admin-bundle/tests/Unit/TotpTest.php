<?php

declare(strict_types=1);

namespace AjroudSoftwares\AdminBundle\Tests\Unit;

use AjroudSoftwares\AdminBundle\TwoFactor\QrCode;
use AjroudSoftwares\AdminBundle\TwoFactor\Totp;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class TotpTest extends TestCase
{
    /** "12345678901234567890", the key of RFC 6238, in base 32. */
    private const string KEY = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    #[DataProvider('codes')]
    public function testCodesOfTheStandard(int $time, string $code): void
    {
        $this->assertSame($code, Totp::code(self::KEY, Totp::step($time)));
    }

    /** @return iterable<array{int, string}> RFC 6238, appendix B, last six digits */
    public static function codes(): iterable
    {
        yield [59, '287082'];
        yield [1111111109, '081804'];
        yield [1111111111, '050471'];
        yield [1234567890, '005924'];
        yield [2000000000, '279037'];
        yield [20000000000, '353130'];
    }

    public function testClocksMayDifferByOneStep(): void
    {
        $this->assertSame(1, Totp::match(self::KEY, '287082', 59 + 30));
        $this->assertSame(1, Totp::match(self::KEY, '287082', 59 - 30));
        $this->assertNull(Totp::match(self::KEY, '287082', 59 + 60));
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', Totp::secret());
    }

    public function testCorrectionOfTheStandardsExample(): void
    {
        $data = [32, 91, 11, 120, 209, 114, 220, 77, 67, 64, 236, 17, 236, 17, 236, 17];
        $this->assertSame([196, 35, 39, 119, 235, 215, 231, 226, 93, 23], QrCode::correction($data, 10));
    }

    /** Hashes of the matrices another encoder (npm's qrcode-terminal) draws for the same texts and mask. */
    #[DataProvider('texts')]
    public function testSameMatrixAsAnotherEncoder(int $length, int $size, string $hash): void
    {
        $rows = QrCode::matrix(substr(str_repeat('otpauth://totp/Admin:', 14), 0, $length)) ?? [];
        $this->assertCount($size, $rows);
        $this->assertSame($hash, md5(implode('', array_map(static fn (array $row): string => implode('', array_map(intval(...), $row)), $rows))));
    }

    /** @return iterable<array{int, int, string}> */
    public static function texts(): iterable
    {
        yield [17, 21, '08e18f2f69ade7cd40de33d1ef51c87a'];
        yield [30, 25, '3aa6736b871939015b2e464c6e695742'];
        yield [50, 29, '47beb254620fbe1757d262682e70e7d0'];
        yield [70, 33, 'c4cc06b5c9ed0ba104204727e8cea589'];
        yield [100, 37, '3987ed715f944321ad1fc5dede27818b'];
        yield [130, 41, '8fb73acf28b9e0685fd9f4dbd1c7aaca'];
        yield [150, 45, 'd3fecc7976b74735fcb25ea28d9cb0aa'];
        yield [190, 49, 'f2d3b0f82cb907e6c330a16c3df74f27'];
        yield [230, 53, '6019b0e92c44c819cde575dea7689805'];
        yield [271, 57, 'a405378efe7fad0a081e1ac7eb603ce1'];
    }

    public function testATextTooLongHasNoImage(): void
    {
        $this->assertNull(QrCode::svg(str_repeat('a', 272), ''));
    }
}
