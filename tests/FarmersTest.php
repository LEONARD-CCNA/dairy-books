<?php
declare(strict_types=1);

namespace DairyBooks\Tests;

use DairyBooks\Ledger;

final class FarmersTest extends BooksTestCase
{
    private function paid(string $currency, string $from, string $to, string $on): int
    {
        $run = $this->b->farmers->prepare($currency, $from, $to, $this->maker);
        $this->b->farmers->approve($run, $this->checker);
        $this->b->farmers->pay($run, $on, $this->maker);
        return $run;
    }

    public function testADeliveryBecomesStockAndADebt(): void
    {
        $this->b->farmers->deliver('F1', '2026-01-05', '12.5', 'A');
        self::assertSame(62500, $this->b->ledger->balance(Ledger::RAW_MILK));
        self::assertSame(-62500, $this->b->ledger->balance(Ledger::FARMERS));
        $this->assertProblem('no farmer F9', fn () => $this->b->farmers->deliver('F9', '2026-01-05', '1', 'A'));
        $this->assertProblem('no UGX price for grade B', fn () => $this->b->farmers->deliver('U1', '2026-01-05', '1', 'B'));
        $this->assertProblem('above zero', fn () => $this->b->farmers->deliver('F1', '2026-01-05', '0', 'A'));
    }

    public function testThePriceIsTheOneInForceOnTheDay(): void
    {
        $this->b->farmers->setPrice('KES', 'A', '2026-02-01', '55');
        $this->b->farmers->deliver('F1', '2026-01-31', '10', 'A');
        $this->b->farmers->deliver('F1', '2026-02-01', '10', 'A');
        self::assertSame([50000, 55000], array_column($this->b->db->all('SELECT amount FROM deliveries ORDER BY id'), 'amount'));
    }

    public function testACsvGoesInWholeOrNotAtAll(): void
    {
        $this->assertProblem('Row 3', fn () => $this->b->farmers->importCsv("ref,farmer,date,litres,grade\nW1,F1,2026-01-05,10,A\nW2,F9,2026-01-05,10,A\n"));
        self::assertSame(0, (int) $this->b->db->value('SELECT COUNT(*) FROM deliveries'));
        self::assertSame(2, $this->b->farmers->importCsv("ref,farmer,date,litres,grade\nW1,F1,2026-01-05,10,A\nW2,F2,2026-01-05,10,B\n"));
        $this->assertProblem('already recorded', fn () => $this->b->farmers->importCsv("ref,farmer,date,litres,grade\nW2,F2,2026-01-05,10,B\n"));
    }

    public function testARunPaysEachFarmerOnceForThePeriod(): void
    {
        $this->b->farmers->deliver('F1', '2026-01-05', '10', 'A');
        $this->b->farmers->deliver('F1', '2026-01-06', '20', 'B');
        $this->b->farmers->deliver('F2', '2026-01-06', '10', 'A');
        $this->b->farmers->deliver('F2', '2026-02-02', '10', 'A');
        $run = $this->paid('KES', '2026-01-01', '2026-01-31', '2026-02-01');
        self::assertSame([['F1', 140000], ['F2', 50000]], array_map(fn ($l) => [$l['code'], $l['net']], $this->b->farmers->lines($run)));
        self::assertSame(-190000, $this->b->ledger->balance(Ledger::BANK));
        $this->assertProblem('No unpaid KES', fn () => $this->b->farmers->prepare('KES', '2026-01-01', '2026-01-31', $this->maker));
        $this->assertProblem('is paid, not approved', fn () => $this->b->farmers->pay($run, '2026-02-01'));
    }

    public function testWhoeverPreparesARunCannotApproveIt(): void
    {
        $this->b->farmers->deliver('F1', '2026-01-05', '10', 'A');
        $run = $this->b->farmers->prepare('KES', '2026-01-01', '2026-01-31', $this->maker);
        $this->assertProblem('Someone other than', fn () => $this->b->farmers->approve($run, $this->maker));
        $this->assertProblem('is draft, not approved', fn () => $this->b->farmers->pay($run, '2026-02-01'));
        $this->assertProblem('once the run is approved', fn () => $this->b->farmers->paymentFile($run));
    }

    public function testAdvancesComeOffButNeverMoreThanHalf(): void
    {
        $this->b->farmers->advance(1, '2026-01-02', '800');
        $this->b->farmers->deliver('F1', '2026-01-05', '10', 'A');
        $this->b->farmers->deliver('F1', '2026-02-05', '40', 'A');
        $first = $this->paid('KES', '2026-01-01', '2026-01-31', '2026-02-01');
        self::assertSame(25000, $this->b->farmers->lines($first)[0]['deduction']);
        $second = $this->paid('KES', '2026-02-01', '2026-02-28', '2026-03-01');
        self::assertSame(55000, $this->b->farmers->lines($second)[0]['deduction']);
        self::assertSame(0, $this->b->ledger->balance(Ledger::ADVANCES));
    }

    public function testTwoOpenRunsDoNotTakeTheSameAdvanceTwice(): void
    {
        $this->b->farmers->advance(1, '2026-01-02', '300');
        $this->b->farmers->deliver('F1', '2026-01-05', '10', 'A');
        $this->b->farmers->deliver('F1', '2026-02-05', '10', 'A');
        $a = $this->b->farmers->prepare('KES', '2026-01-01', '2026-01-31', $this->maker);
        $b = $this->b->farmers->prepare('KES', '2026-02-01', '2026-02-28', $this->maker);
        self::assertSame([25000, 5000], [$this->b->farmers->lines($a)[0]['deduction'], $this->b->farmers->lines($b)[0]['deduction']]);
        foreach ([$a, $b] as $run) {
            $this->b->farmers->approve($run, $this->checker);
            $this->b->farmers->pay($run, '2026-03-01');
        }
    }

    public function testACancelledRunFreesItsDeliveries(): void
    {
        $this->b->farmers->deliver('F1', '2026-01-05', '10', 'A');
        $run = $this->b->farmers->prepare('KES', '2026-01-01', '2026-01-31', $this->maker);
        $this->b->farmers->cancel($run);
        $this->paid('KES', '2026-01-01', '2026-01-31', '2026-02-01');
        self::assertSame(-50000, $this->b->ledger->balance(Ledger::BANK));
    }

    public function testAForeignRunBooksTheChangeInTheRate(): void
    {
        $this->b->farmers->advance(3, '2026-01-02', '20000');
        $this->b->farmers->deliver('U1', '2026-01-05', '100', 'A');
        $this->b->money->setRate('UGX', '2026-02-01', '0.036');
        $this->paid('UGX', '2026-01-01', '2026-01-31', '2026-02-01');
        // 140,000 UGX was owed (KES 4,900.00). 20,000 came off the advance and 120,000 was paid at 0.036, KES 4,320.00
        // against the 4,200.00 it was booked at: a loss of KES 120.00.
        self::assertSame(12000, $this->b->ledger->balance(Ledger::FX));
        self::assertSame(0, $this->b->ledger->balance(Ledger::FARMERS));
    }

    public function testThePaymentFileIsSafeToOpenInASpreadsheet(): void
    {
        $this->b->farmers->add('F3', '=HYPERLINK("http://x")', '+254700000003', $this->plant);
        $this->b->farmers->deliver('F3', '2026-01-05', '10', 'A');
        $run = $this->b->farmers->prepare('KES', '2026-01-01', '2026-01-31', $this->maker);
        $this->b->farmers->approve($run, $this->checker);
        self::assertSame("reference,name,phone,currency,amount\nRUN1-F3,\"'=HYPERLINK(\"\"http://x\"\")\",+254700000003,KES,500.00\n", $this->b->farmers->paymentFile($run));
    }
}
