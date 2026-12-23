<?php
declare(strict_types=1);

namespace DairyBooks\Tests;

use DairyBooks\Ledger;

final class SalesAndAssetsTest extends BooksTestCase
{
    private int $shop;
    private int $kampala;

    protected function setUp(): void
    {
        parent::setUp();
        $this->shop = $this->b->db->insert('customers', ['name' => 'Shop', 'currency' => 'KES', 'terms_days' => 30]);
        $this->kampala = $this->b->db->insert('customers', ['name' => 'Kampala', 'currency' => 'UGX', 'terms_days' => 30]);
        $this->b->farmers->deliver('F1', '2026-01-05', '100', 'A');
        $this->b->stock->produce($this->milk, $this->plant, '2026-01-05', '100', '50');
        $this->b->stock->produce($this->yoghurt, $this->plant, '2026-01-05', '200', '50');
    }

    public function testASaleBooksIncomeVatAndCost(): void
    {
        $id = $this->b->sales->invoice($this->shop, $this->plant, '2026-01-06', [
            ['sku' => 'MILK', 'qty' => '10', 'price' => '60'], ['sku' => 'YOG', 'qty' => '20', 'price' => '40'],
        ]);
        $inv = $this->b->db->one('SELECT * FROM invoices WHERE id = ?', [$id]);
        self::assertSame([140000, 12800, '2026-02-05'], [$inv['net'], $inv['tax'], $inv['due_on']]); // VAT on the yoghurt only
        self::assertSame(-12800, $this->b->ledger->balance(Ledger::VAT));
        self::assertSame(50000, $this->b->ledger->balance(Ledger::COGS)); // 10 at 25.00 and 20 at 12.50
    }

    public function testNothingIsSavedWhenOneLineCannotBeFilled(): void
    {
        $this->assertProblem('Only 100 of Milk', fn () => $this->b->sales->invoice($this->shop, $this->plant, '2026-01-06', [
            ['sku' => 'YOG', 'qty' => '20', 'price' => '40'], ['sku' => 'MILK', 'qty' => '101', 'price' => '60'],
        ]));
        self::assertSame(200000, $this->b->stock->available($this->yoghurt, $this->plant, '2026-01-06'));
        self::assertSame(0, (int) $this->b->db->value('SELECT COUNT(*) FROM invoices'));
    }

    public function testPartPaymentsAndTheExchangeRate(): void
    {
        $id = $this->b->sales->invoice($this->kampala, $this->plant, '2026-01-06', [['sku' => 'MILK', 'qty' => '100', 'price' => '2000']]);
        $this->b->money->setRate('UGX', '2026-02-01', '0.034');
        $this->b->sales->receive($id, '2026-02-01', '50000');
        self::assertSame(5000, $this->b->ledger->balance(Ledger::FX)); // 50,000 at 0.035 became 0.034: KES 50 lost
        $this->assertProblem('UGX 150,000 left', fn () => $this->b->sales->receive($id, '2026-02-01', '150001'));
        $this->b->sales->receive($id, '2026-02-01', '150000');
        self::assertSame(0, $this->b->ledger->balance(Ledger::RECEIVABLES));
        self::assertSame([], $this->b->sales->aged('2026-02-01'));
    }

    public function testDebtsAreSortedByHowLateTheyAre(): void
    {
        $this->b->sales->invoice($this->shop, $this->plant, '2026-01-06', [['sku' => 'MILK', 'qty' => '10', 'price' => '60']]);
        self::assertSame(60000, $this->b->sales->aged('2026-02-05')['Shop']['not due']);
        self::assertSame(60000, $this->b->sales->aged('2026-02-06')['Shop']['1-30']);
        self::assertSame(60000, $this->b->sales->aged('2026-06-30')['Shop']['over 90']);
    }

    public function testStraightLineStopsAtTheResidualValue(): void
    {
        $this->b->assets->buy('Tank', '2026-01-10', '1000', '100', 'straight', '3');
        self::assertSame(30000, $this->b->assets->depreciate('2026-01'));
        self::assertSame(0, $this->b->assets->depreciate('2026-01'), 'a month is charged once');
        $this->b->assets->depreciate('2026-02');
        $this->b->assets->depreciate('2026-03');
        self::assertSame(0, $this->b->assets->depreciate('2026-04'));
        self::assertSame(-90000, $this->b->ledger->balance(Ledger::ACCUMULATED));
    }

    public function testReducingBalanceShrinksEachMonth(): void
    {
        $this->b->assets->buy('Truck', '2026-01-10', '12000', '', 'reducing', '25');
        self::assertSame([25000, 24479], [$this->b->assets->depreciate('2026-01'), $this->b->assets->depreciate('2026-02')]);
        $this->assertProblem('between 0 and 100', fn () => $this->b->assets->buy('X', '2026-01-10', '100', '', 'reducing', '100'));
        $this->assertProblem('below the cost', fn () => $this->b->assets->buy('X', '2026-01-10', '100', '100', 'straight', '12'));
    }

    public function testTheIncomeStatementCoversOnlyItsPeriod(): void
    {
        $this->b->sales->invoice($this->shop, $this->plant, '2026-01-06', [['sku' => 'MILK', 'qty' => '10', 'price' => '60']]);
        $this->b->sales->invoice($this->shop, $this->plant, '2026-01-07', [['sku' => 'MILK', 'qty' => '10', 'price' => '70']]);
        $is = $this->b->reports->incomeStatement('2026-01-07', '2026-01-31');
        self::assertSame([45000, 45000], [$is['gross_profit'], $is['profit']]);
    }
}
