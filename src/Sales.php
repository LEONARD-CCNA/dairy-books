<?php
declare(strict_types=1);

namespace DairyBooks;

/** Invoices to shops and distributors, the money they pay back, and what is overdue. */
final class Sales
{
    public function __construct(
        private readonly Database $db,
        private readonly Money $money,
        private readonly Ledger $ledger,
        private readonly Stock $stock,
    ) {
    }

    /** @param list<array{sku:string,qty:string,price:string}> $lines */
    public function invoice(int $customerId, int $locationId, string $date, array $lines, ?int $userId = null): int
    {
        Dates::check($date);
        $customer = $this->db->one('SELECT * FROM customers WHERE id = ?', [$customerId]) ?? throw new Problem('There is no such customer.', 404);
        $location = $this->db->one('SELECT * FROM locations WHERE id = ?', [$locationId]) ?? throw new Problem('There is no such location.', 404);
        if (!$lines) {
            throw new Problem('An invoice needs at least one line.');
        }
        $currency = $customer['currency'];
        $rate = (int) $this->db->value('SELECT rate FROM tax_rates WHERE country = ?', [$location['country']]);

        return $this->db->atomic(function () use ($customer, $location, $date, $lines, $currency, $rate, $userId): int {
            $net = $tax = $cost = 0;
            $saved = [];
            foreach ($lines as $line) {
                $product = $this->db->one('SELECT * FROM products WHERE sku = ? AND raw = 0', [$line['sku']]) ?? throw new Problem("There is no product {$line['sku']}.", 404);
                $qty = Money::fixed($line['qty'], 3, 'quantity');
                $price = Money::parse($line['price'], $currency);
                $lineNet = Money::mulDiv($qty, $price, 1000);
                $lineCost = array_sum(array_column($this->stock->take($product['id'], $location['id'], $date, $qty, 'sold'), 'cost'));
                $net += $lineNet;
                $tax += $product['taxable'] ? Money::mulDiv($lineNet, $rate, 10_000) : 0;
                $cost += $lineCost;
                $saved[] = ['product_id' => $product['id'], 'qty' => $qty, 'price' => $price, 'net' => $lineNet, 'cost' => $lineCost];
            }
            if ($net === 0) {
                throw new Problem('The invoice total is zero.');
            }
            $totalBase = $this->money->toBase($net + $tax, $currency, $date);
            $taxBase = $this->money->toBase($tax, $currency, $date);
            $number = 'INV-' . str_pad((string) (1 + (int) $this->db->value('SELECT COUNT(*) FROM invoices')), 5, '0', STR_PAD_LEFT);
            $id = $this->db->insert('invoices', [
                'number' => $number, 'customer_id' => $customer['id'], 'location_id' => $location['id'], 'date' => $date,
                'due_on' => Dates::addDays($date, $customer['terms_days']), 'currency' => $currency, 'net' => $net, 'tax' => $tax,
                'tax_base' => $taxBase, 'outstanding' => $net + $tax, 'outstanding_base' => $totalBase,
            ]);
            foreach ($saved as $row) {
                $this->db->insert('invoice_lines', ['invoice_id' => $id, ...$row]);
            }
            $this->ledger->post($date, "$number to {$customer['name']}", 'invoice', [
                [Ledger::RECEIVABLES, $totalBase, $currency, $net + $tax],
                [Ledger::SALES, -($totalBase - $taxBase), $currency, -$net],
                [Ledger::VAT, -$taxBase, $currency, -$tax],
                [Ledger::COGS, $cost], [Ledger::FINISHED, -$cost],
            ], $userId, $number);
            return $id;
        });
    }

    /** Money received against an invoice. A change in the exchange rate since the invoice becomes a gain or a loss. */
    public function receive(int $invoiceId, string $date, string $amount, ?int $userId = null): void
    {
        Dates::check($date);
        $this->db->atomic(function () use ($invoiceId, $date, $amount, $userId): void {
            $inv = $this->db->one('SELECT * FROM invoices WHERE id = ?', [$invoiceId]) ?? throw new Problem('There is no such invoice.', 404);
            $minor = Money::parse($amount, $inv['currency']);
            if ($minor === 0 || $minor > $inv['outstanding']) {
                throw new Problem("{$inv['number']} has {$inv['currency']} " . Money::format($inv['outstanding'], $inv['currency']) . ' left to pay.');
            }
            if ($date < $inv['date']) {
                throw new Problem('The payment is dated before the invoice.');
            }
            $carried = Money::mulDiv($inv['outstanding_base'], $minor, $inv['outstanding']);
            $got = $this->money->toBase($minor, $inv['currency'], $date);
            $this->db->run('UPDATE invoices SET outstanding = outstanding - ?, outstanding_base = outstanding_base - ? WHERE id = ?', [$minor, $carried, $invoiceId]);
            $this->ledger->post($date, "Payment for {$inv['number']}", 'receipt', [
                [Ledger::BANK, $got, $inv['currency'], $minor],
                [Ledger::RECEIVABLES, -$carried, $inv['currency'], -$minor],
                [Ledger::FX, $carried - $got],
            ], $userId);
        });
    }

    /** Who owes what and how late it is, in KES. @return array<string,array<string,int>> */
    public function aged(string $date): array
    {
        $out = [];
        foreach ($this->db->all('SELECT i.*, c.name FROM invoices i JOIN customers c ON c.id = i.customer_id WHERE outstanding > 0 AND date <= ? ORDER BY c.name', [$date]) as $i) {
            $late = Dates::between($i['due_on'], $date);
            $bucket = match (true) { $late <= 0 => 'not due', $late <= 30 => '1-30', $late <= 60 => '31-60', $late <= 90 => '61-90', default => 'over 90' };
            $out[$i['name']] ??= array_fill_keys(['not due', '1-30', '31-60', '61-90', 'over 90', 'total'], 0);
            $out[$i['name']][$bucket] += $i['outstanding_base'];
            $out[$i['name']]['total'] += $i['outstanding_base'];
        }
        return $out;
    }
}
