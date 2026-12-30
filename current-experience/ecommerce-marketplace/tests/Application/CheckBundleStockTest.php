<?php

declare(strict_types=1);

namespace Portfolio\Commerce\Tests\Application;

use InvalidArgumentException;
use OverflowException;
use PHPUnit\Framework\TestCase;
use Portfolio\Commerce\Application\CheckBundleStock;

final class CheckBundleStockTest extends TestCase
{
    private const ORDER = [
        ['quantity' => 2, 'parts' => ['cup' => 2, 'tea' => 1]],
        ['quantity' => 1, 'parts' => ['cup' => 1]],
    ];

    public function testTwoBundlesCompeteForTheSameStock(): void
    {
        $check = new CheckBundleStock();
        self::assertSame(['cup' => 1], $check->shortages(self::ORDER, ['cup' => 4, 'tea' => 2]));
        self::assertSame([], $check->shortages(self::ORDER, ['cup' => 5, 'tea' => 2]));
    }

    public function testNumericSkuDoesNotConsumeStockOfZeroPaddedSku(): void
    {
        $lines = [
            ['quantity' => 2, 'parts' => ['12345' => 1, '0012345' => 1]],
            ['quantity' => 1, 'parts' => ['12345' => 2]],
        ];
        $check = new CheckBundleStock();
        self::assertSame([12345 => 1], $check->shortages($lines, ['12345' => 3, '0012345' => 2]));
        self::assertSame(['0012345' => 2], $check->shortages($lines, [12345 => 4, '0012345' => 0]));
    }

    public function testUnknownStockIsDifferentFromZero(): void
    {
        $missing = (new CheckBundleStock())->shortages(self::ORDER, ['cup' => 0]);
        self::assertSame(['cup' => 5, 'tea' => null], $missing);
    }

    public function testInvalidLineCannotOffsetAnotherLine(): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new CheckBundleStock())->shortages([['quantity' => -1, 'parts' => ['cup' => 1]]], []);
    }

    public function testOverflowDoesNotSilentlyRoundDemand(): void
    {
        $this->expectException(OverflowException::class);
        (new CheckBundleStock())->shortages([['quantity' => PHP_INT_MAX, 'parts' => ['cup' => 2]]], []);
    }
}
