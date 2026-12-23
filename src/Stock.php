<?php
declare(strict_types=1);

namespace DairyBooks;

/**
 * Stock kept in batches. The oldest batch goes out first, at what that batch cost, and expired milk is never sold.
 * Quantities are in thousandths, so 12.5 litres is 12500.
 */
final class Stock
{
    public function __construct(private readonly Database $db, private readonly Ledger $ledger)
    {
    }

    public function rawMilkId(): int
    {
        return (int) ($this->db->value('SELECT id FROM products WHERE raw = 1') ?? throw new Problem('Add the raw milk product first.'));
    }

    public function receive(int $productId, int $locationId, string $date, int $qty, int $cost, string $kind): int
    {
        $days = (int) $this->db->value('SELECT shelf_days FROM products WHERE id = ?', [$productId]);
        $batch = $this->db->insert('stock_batches', [
            'product_id' => $productId, 'location_id' => $locationId, 'received_on' => $date,
            'expires_on' => Dates::addDays($date, $days), 'qty' => $qty, 'remaining' => $qty, 'remaining_cost' => $cost,
        ]);
        $this->db->insert('stock_moves', ['batch_id' => $batch, 'date' => $date, 'kind' => $kind, 'qty' => $qty, 'cost' => $cost]);
        return $batch;
    }

    /** What can still be sold or used on a date: not expired, and already received by then. */
    public function available(int $productId, int $locationId, string $date): int
    {
        return (int) $this->db->value(
            'SELECT COALESCE(SUM(remaining), 0) FROM stock_batches WHERE product_id = ? AND location_id = ? AND received_on <= ? AND expires_on >= ?',
            [$productId, $locationId, $date, $date],
        );
    }

    /**
     * Takes stock out, oldest batch first, and returns what it cost.
     * @return list<array{batch:int,qty:int,cost:int,expires_on:string,received_on:string}>
     */
    public function take(int $productId, int $locationId, string $date, int $qty, string $kind): array
    {
        $have = $this->available($productId, $locationId, $date);
        if ($qty <= 0 || $qty > $have) {
            $name = $this->db->value('SELECT name FROM products WHERE id = ?', [$productId]);
            throw new Problem($qty <= 0 ? 'Quantity must be above zero.' : "Only " . self::qty($have) . " of $name in date at this location, not " . self::qty($qty) . '.', 409);
        }
        $taken = [];
        $batches = $this->db->all(
            'SELECT * FROM stock_batches WHERE product_id = ? AND location_id = ? AND remaining > 0 AND received_on <= ? AND expires_on >= ? ORDER BY received_on, id',
            [$productId, $locationId, $date, $date],
        );
        foreach ($batches as $b) {
            if ($qty === 0) {
                break;
            }
            $n = min($qty, $b['remaining']);
            $taken[] = $this->remove($b, $n, $date, $kind);
            $qty -= $n;
        }
        return $taken;
    }

    /** @param array<string,mixed> $batch @return array{batch:int,qty:int,cost:int,expires_on:string,received_on:string} */
    private function remove(array $batch, int $qty, string $date, string $kind): array
    {
        // The last units out carry whatever cost is left, so a batch always ends at exactly zero.
        $cost = Money::mulDiv($batch['remaining_cost'], $qty, $batch['remaining']);
        $this->db->run('UPDATE stock_batches SET remaining = remaining - ?, remaining_cost = remaining_cost - ? WHERE id = ?', [$qty, $cost, $batch['id']]);
        $this->db->insert('stock_moves', ['batch_id' => $batch['id'], 'date' => $date, 'kind' => $kind, 'qty' => -$qty, 'cost' => -$cost]);
        return ['batch' => $batch['id'], 'qty' => $qty, 'cost' => $cost, 'expires_on' => $batch['expires_on'], 'received_on' => $batch['received_on']];
    }

    /** Turns raw milk into a product. The product's batch costs what its milk cost. */
    public function produce(int $productId, int $locationId, string $date, string $output, string $litres, ?int $userId = null): int
    {
        Dates::check($date);
        $out = Money::fixed($output, 3, 'quantity');
        $in = Money::fixed($litres, 3, 'number of litres');
        $product = $this->db->one('SELECT * FROM products WHERE id = ? AND raw = 0', [$productId]) ?? throw new Problem('Pick a finished product.', 404);
        if ($out === 0) {
            throw new Problem('Quantity must be above zero.');
        }
        return $this->db->atomic(function () use ($product, $productId, $locationId, $date, $out, $in, $userId): int {
            $cost = array_sum(array_column($this->take($this->rawMilkId(), $locationId, $date, $in, 'used'), 'cost'));
            $batch = $this->receive($productId, $locationId, $date, $out, $cost, 'produced');
            $this->ledger->post($date, 'Produced ' . self::qty($out) . " {$product['unit']} {$product['name']}", 'production', [
                [Ledger::FINISHED, $cost], [Ledger::RAW_MILK, -$cost],
            ], $userId);
            return $batch;
        });
    }

    /** Moves stock between sites. Each batch keeps its own cost and expiry date. */
    public function transfer(int $productId, int $from, int $to, string $date, string $quantity): void
    {
        if ($from === $to) {
            throw new Problem('Pick two different locations.');
        }
        $qty = Money::fixed($quantity, 3, 'quantity');
        $this->db->atomic(function () use ($productId, $from, $to, $date, $qty): void {
            foreach ($this->take($productId, $from, Dates::check($date), $qty, 'transfer-out') as $t) {
                $batch = $this->receive($productId, $to, $t['received_on'], $t['qty'], $t['cost'], 'transfer-in');
                $this->db->run('UPDATE stock_batches SET expires_on = ? WHERE id = ?', [$t['expires_on'], $batch]);
            }
        });
    }

    /** Batches that expire within $days of $date, or already have. @return list<array<string,mixed>> */
    public function alerts(string $date, int $days = 3): array
    {
        $rows = $this->db->all(
            'SELECT b.*, p.name, p.unit, l.name location FROM stock_batches b JOIN products p ON p.id = b.product_id JOIN locations l ON l.id = b.location_id
             WHERE remaining > 0 AND received_on <= ? AND expires_on <= ? ORDER BY expires_on, b.id',
            [$date, Dates::addDays($date, $days)],
        );
        return array_map(fn (array $r) => [...$r, 'days_left' => Dates::between($date, $r['expires_on'])], $rows);
    }

    /** Writes off every batch that has passed its date, and returns the loss. */
    public function writeOffExpired(string $date, ?int $userId = null): int
    {
        Dates::check($date);
        return $this->db->atomic(function () use ($date, $userId): int {
            $loss = [Ledger::RAW_MILK => 0, Ledger::FINISHED => 0];
            foreach ($this->db->all('SELECT b.*, p.raw FROM stock_batches b JOIN products p ON p.id = b.product_id WHERE remaining > 0 AND expires_on < ?', [$date]) as $b) {
                $loss[$b['raw'] ? Ledger::RAW_MILK : Ledger::FINISHED] += $this->remove($b, $b['remaining'], $date, 'spoiled')['cost'];
            }
            $total = array_sum($loss);
            if ($total > 0) {
                $this->ledger->post($date, 'Expired stock written off', 'spoilage', [
                    [Ledger::SPOILAGE, $total], [Ledger::RAW_MILK, -$loss[Ledger::RAW_MILK]], [Ledger::FINISHED, -$loss[Ledger::FINISHED]],
                ], $userId);
            }
            return $total;
        });
    }

    /** @return list<array<string,mixed>> */
    public function onHand(): array
    {
        return $this->db->all(
            'SELECT p.name, p.sku, p.unit, l.name location, SUM(remaining) qty, SUM(remaining_cost) cost, MIN(expires_on) next_expiry
             FROM stock_batches b JOIN products p ON p.id = b.product_id JOIN locations l ON l.id = b.location_id
             WHERE remaining > 0 GROUP BY p.id, l.id ORDER BY l.name, p.name',
        );
    }

    public static function qty(int $thousandths): string
    {
        $text = number_format(intdiv($thousandths, 1000)) . '.' . str_pad((string) ($thousandths % 1000), 3, '0', STR_PAD_LEFT);
        return rtrim(rtrim($text, '0'), '.');
    }
}
