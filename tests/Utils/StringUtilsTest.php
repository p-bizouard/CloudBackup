<?php

declare(strict_types=1);

namespace App\Tests\Utils;

use App\Utils\StringUtils;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class StringUtilsTest extends TestCase
{
    public function testNullSizeIsNotAvailable(): void
    {
        $this->assertSame('N/A', StringUtils::humanizeFileSize(null));
    }

    /**
     * @return iterable<string, array{int|string, int, string}>
     */
    public static function sizeProvider(): iterable
    {
        yield 'zero bytes' => [0, 0, '0B'];
        yield 'bytes' => [512, 0, '512B'];
        yield 'just under threshold stays in bytes' => [921, 0, '921B'];
        yield 'threshold switches to kB' => [922, 0, '1kB'];
        yield 'kilobytes' => [2048, 0, '2kB'];
        yield 'megabytes with precision' => [1572864, 1, '1.5MB'];
        yield 'gigabytes' => [1073741824, 0, '1GB'];
        yield 'terabytes with precision' => [1649267441664, 2, '1.5TB'];
        yield 'numeric string' => ['3145728', 0, '3MB'];
    }

    #[DataProvider('sizeProvider')]
    public function testHumanizeFileSize(int|string $size, int $precision, string $expected): void
    {
        $this->assertSame($expected, StringUtils::humanizeFileSize($size, $precision));
    }
}
