<?php
declare(strict_types=1);

namespace DairyBooks\Tests;

use DairyBooks\Ledger;

final class StockTest extends BooksTestCase
{
    public function testTheOldestMilkIsUsedFirstAtItsOwnCost(): void
    {
        $this->b->farmers->deliver('F1', '2026-01-05', '10', 'A'); // 50 a litre
        $this->b->farmers->deliver('F2', '2026-01-06', '10', 'B'); // 45 a litre
        $this->b->stock->produce($this->milk, $this->plant, '2026-01-06', '30', '15');
        // 10 litres at 50 and 5 at 45
        self::assertSame(72500, $this->b->ledger->balance(Ledger::FINISHED));
        self::assertSame(22500, $this->b->ledger->balance(Ledger::RAW_MILK));
    }

    public function testExpiredStockIsNotUsed(): void
    {
        $this->b->farmers->deliver('F1', '2026-01-05', '10', 'A');
        $this->b->farmers->deliver('F1', '2026-01-08', '4', 'A');
        self::assertSame(14000, $this->b->stock->available($this->b->stock->rawMilkId(), $this->plant, '2026-01-08'));
        self::assertSame(4000, $this->b->stock->available($this->b->stock->rawMilkId(), $this->plant, '2026-01-09'));
        $this->assertProblem('Only 4 of Raw milk', fn () => $this->b->stock->produce($this->milk, $this->plant, '2026-01-09', '10', '5'));
    }

    public function testMilkCannotBeUsedBeforeItArrives(): void
    {
        $this->b->farmers->deliver('F1', '2026-01-05', '10', 'A');
        $this->assertProblem('Only 0', fn () => $this->b->stock->produce($this->milk, $this->plant, '2026-01-04', '10', '5'));
    }

    public function testAlertsAndWritingOff(): void
    {
        $this->b->farmers->deliver('F1', '2026-01-05', '10', 'A');
        self::assertSame([], $this->b->stock->alerts('2026-01-05', 2));
        self::assertSame(1, $this->b->stock->alerts('2026-01-07', 2)[0]['days_left']);
        self::assertSame(0, $this->b->stock->writeOffExpired('2026-01-08'));
        self::assertSame(-1, $this->b->stock->alerts('2026-01-09')[0]['days_left']);
        self::assertSame(50000, $this->b->stock->writeOffExpired('2026-01-09'));
        self::assertSame(50000, $this->b->ledger->balance(Ledger::SPOILAGE));
        self::assertSame(0, $this->b->stock->writeOffExpired('2026-01-09'));
    }

    public function testATransferKeepsCostAndExpiry(): void
    {
        $this->b->farmers->deliver('U1', '2026-01-05', '10', 'A');
        $raw = $this->b->stock->rawMilkId();
        $this->b->stock->transfer($raw, $this->uganda, $this->plant, '2026-01-06', '4');
        self::assertSame('2026-01-08', $this->b->db->value('SELECT expires_on FROM stock_batches WHERE location_id = ?', [$this->plant]));
        self::assertSame(6000, $this->b->stock->available($raw, $this->uganda, '2026-01-06'));
        $this->assertProblem('two different', fn () => $this->b->stock->transfer($raw, $this->plant, $this->plant, '2026-01-06', '1'));
    }

    public function testUsingABatchInOddAmountsLosesNoCents(): void
    {
        $this->b->farmers->deliver('F1', '2026-01-05', '1.001', 'A');
        foreach (['0.333', '0.333', '0.335'] as $litres) {
            $this->b->stock->produce($this->milk, $this->plant, '2026-01-05', '1', $litres);
        }
        self::assertSame(0, $this->b->ledger->balance(Ledger::RAW_MILK));
    }
}
