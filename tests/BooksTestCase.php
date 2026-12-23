<?php
declare(strict_types=1);

namespace DairyBooks\Tests;

use DairyBooks\{Books, Database, Ledger, Problem};
use PHPUnit\Framework\TestCase;

abstract class BooksTestCase extends TestCase
{
    protected Books $b;
    protected int $plant;
    protected int $uganda;
    protected int $milk;
    protected int $yoghurt;
    protected int $maker;
    protected int $checker;

    protected function setUp(): void
    {
        $this->b = $b = new Books(new Database());
        $this->maker = $b->auth->addUser('Maker', 'maker@example.com', 'long-enough-1', 'accountant');
        $this->checker = $b->auth->addUser('Checker', 'checker@example.com', 'long-enough-2', 'manager');
        $this->plant = $b->db->insert('locations', ['name' => 'Plant', 'country' => 'KE', 'currency' => 'KES', 'kind' => 'plant']);
        $this->uganda = $b->db->insert('locations', ['name' => 'Mbarara', 'country' => 'UG', 'currency' => 'UGX', 'kind' => 'collection']);
        $b->db->insert('products', ['sku' => 'RAW', 'name' => 'Raw milk', 'unit' => 'litres', 'shelf_days' => 3, 'taxable' => 0, 'raw' => 1]);
        $this->milk = $b->db->insert('products', ['sku' => 'MILK', 'name' => 'Milk', 'unit' => 'packets', 'shelf_days' => 7, 'taxable' => 0]);
        $this->yoghurt = $b->db->insert('products', ['sku' => 'YOG', 'name' => 'Yoghurt', 'unit' => 'cups', 'shelf_days' => 21, 'taxable' => 1]);
        $b->db->insert('tax_rates', ['country' => 'KE', 'rate' => 1600]);
        $b->money->setRate('UGX', '2026-01-01', '0.035');
        $b->farmers->setPrice('KES', 'A', '2026-01-01', '50');
        $b->farmers->setPrice('KES', 'B', '2026-01-01', '45');
        $b->farmers->setPrice('UGX', 'A', '2026-01-01', '1400');
        $b->farmers->add('F1', 'Wanjiru', '+254700000001', $this->plant);
        $b->farmers->add('F2', 'Otieno', '+254700000002', $this->plant);
        $b->farmers->add('U1', 'Nakato', '+256700000001', $this->uganda);
    }

    /** Whatever a test did, the ledger must balance and agree with the stock and the debts it stands for. */
    protected function tearDown(): void
    {
        $l = $this->b->ledger;
        self::assertSame(0, (int) $this->b->db->value('SELECT COALESCE(SUM(base), 0) FROM journal_lines'), 'ledger balances');
        foreach ([1 => Ledger::RAW_MILK, 0 => Ledger::FINISHED] as $raw => $account) {
            $cost = (int) $this->b->db->value('SELECT COALESCE(SUM(remaining_cost), 0) FROM stock_batches b JOIN products p ON p.id = b.product_id WHERE raw = ?', [$raw]);
            self::assertSame($cost, $l->balance($account), "account $account matches the stock");
        }
        self::assertSame((int) $this->b->db->value('SELECT COALESCE(SUM(outstanding_base), 0) FROM invoices'), $l->balance(Ledger::RECEIVABLES), 'receivables match the invoices');
        self::assertSame((int) $this->b->db->value('SELECT COALESCE(SUM(remaining_base), 0) FROM advances'), $l->balance(Ledger::ADVANCES), 'advances match');
        $owed = (int) $this->b->db->value("SELECT COALESCE(SUM(base), 0) FROM deliveries d LEFT JOIN payment_batches b ON b.id = d.payment_batch_id WHERE b.status IS NULL OR b.status <> 'paid'");
        self::assertSame(-$owed, $l->balance(Ledger::FARMERS), 'the debt to farmers matches the unpaid milk');
        $sheet = $this->b->reports->balanceSheet('9999-12-31');
        self::assertSame($sheet['total_assets'], $sheet['total_funding'], 'balance sheet balances');
    }

    protected function assertProblem(string $part, callable $work): void
    {
        try {
            $work();
        } catch (Problem $e) {
            self::assertStringContainsString($part, $e->getMessage());
            return;
        }
        self::fail("Expected a problem mentioning \"$part\".");
    }
}
