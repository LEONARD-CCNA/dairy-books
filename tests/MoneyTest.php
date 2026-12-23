<?php
declare(strict_types=1);

namespace DairyBooks\Tests;

use DairyBooks\Money;

final class MoneyTest extends BooksTestCase
{
    public function testReadsAndWritesEachCurrencyWithItsOwnDecimals(): void
    {
        self::assertSame(125050, Money::parse('1,250.50', 'KES'));
        self::assertSame(1400, Money::parse('1400', 'UGX'));
        self::assertSame('1,250.50', Money::format(125050));
        self::assertSame('-0.05', Money::format(-5));
        self::assertSame('1,234,567', Money::format(1234567, 'UGX'));
        $this->assertProblem('not a valid', fn () => Money::parse('10.5', 'UGX'));
        $this->assertProblem('not a valid', fn () => Money::parse('1.999', 'KES'));
        $this->assertProblem('not a valid', fn () => Money::parse('-5', 'KES'));
        $this->assertProblem('Unknown currency', fn () => Money::parse('5', 'XXX'));
    }

    public function testConvertsAtTheLatestRateOnOrBeforeTheDay(): void
    {
        $this->b->money->setRate('UGX', '2026-02-01', '0.036');
        self::assertSame(3500, $this->b->money->toBase(1000, 'UGX', '2026-01-31'));
        self::assertSame(3600, $this->b->money->toBase(1000, 'UGX', '2026-02-01'));
        $this->assertProblem('no UGX exchange rate', fn () => $this->b->money->toBase(1000, 'UGX', '2025-12-31'));
        $this->assertProblem('no USD exchange rate', fn () => $this->b->money->toBase(1000, 'USD', '2026-02-01'));
    }

    public function testRoundsHalvesAwayFromZeroAndRefusesToOverflow(): void
    {
        self::assertSame(3, Money::mulDiv(5, 1, 2));
        self::assertSame(-3, Money::mulDiv(-5, 1, 2));
        $this->assertProblem('too large', fn () => Money::mulDiv(PHP_INT_MAX, 2, 1));
    }
}
