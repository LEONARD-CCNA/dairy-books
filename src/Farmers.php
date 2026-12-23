<?php
declare(strict_types=1);

namespace DairyBooks;

/** Milk deliveries, advances, and paying many farmers in one run. */
final class Farmers
{
    /** Advances may take at most this share of what a farmer earned in the period. */
    public const MAX_DEDUCTION_PERCENT = 50;

    public function __construct(
        private readonly Database $db,
        private readonly Money $money,
        private readonly Ledger $ledger,
        private readonly Stock $stock,
    ) {
    }

    public function add(string $code, string $name, string $phone, int $locationId): int
    {
        if (trim($code) === '' || trim($name) === '') {
            throw new Problem('A farmer needs a code and a name.');
        }
        if ($this->db->value('SELECT 1 FROM farmers WHERE code = ?', [$code])) {
            throw new Problem("Farmer code $code is already in use.", 409);
        }
        return $this->db->insert('farmers', ['code' => $code, 'name' => $name, 'phone' => $phone, 'location_id' => $locationId]);
    }

    public function setPrice(string $currency, string $grade, string $from, string $perLitre): void
    {
        $this->db->run(
            'INSERT INTO milk_prices VALUES (?,?,?,?) ON CONFLICT DO UPDATE SET price = excluded.price',
            [$currency, $grade, Dates::check($from), Money::parse($perLitre, $currency)],
        );
    }

    /**
     * Records milk received: it goes into raw milk stock and the farmer is owed for it at the day's price.
     * A repeated $ref (for example the same line of a CSV sent twice) is refused.
     */
    public function deliver(string $farmerCode, string $date, string $litres, string $grade, ?int $userId = null, ?string $ref = null): int
    {
        Dates::check($date);
        $farmer = $this->db->one('SELECT f.*, l.currency FROM farmers f JOIN locations l ON l.id = f.location_id WHERE code = ?', [$farmerCode])
            ?? throw new Problem("There is no farmer $farmerCode.", 404);
        $qty = Money::fixed($litres, 3, 'number of litres');
        if ($qty === 0) {
            throw new Problem('Litres must be above zero.');
        }
        $currency = $farmer['currency'];
        $price = $this->db->value('SELECT price FROM milk_prices WHERE currency = ? AND grade = ? AND from_date <= ? ORDER BY from_date DESC LIMIT 1', [$currency, $grade, $date])
            ?? throw new Problem("There is no $currency price for grade $grade milk on $date.");
        $amount = Money::mulDiv($qty, (int) $price, 1000);
        $base = $this->money->toBase($amount, $currency, $date);

        return $this->db->atomic(function () use ($farmer, $date, $qty, $grade, $currency, $amount, $base, $userId, $ref): int {
            if ($ref !== null && $this->db->value('SELECT 1 FROM deliveries WHERE ref = ?', [$ref])) {
                throw new Problem("Delivery $ref is already recorded.", 409);
            }
            $id = $this->db->insert('deliveries', [
                'farmer_id' => $farmer['id'], 'date' => $date, 'litres' => $qty, 'grade' => $grade,
                'currency' => $currency, 'amount' => $amount, 'base' => $base, 'ref' => $ref,
            ]);
            $this->stock->receive($this->stock->rawMilkId(), (int) $farmer['location_id'], $date, $qty, $base, 'delivery');
            $this->ledger->post($date, "Milk from {$farmer['code']}", 'delivery', [
                [Ledger::RAW_MILK, $base, $currency, $amount],
                [Ledger::FARMERS, -$base, $currency, -$amount],
            ], $userId);
            return $id;
        });
    }

    /**
     * Loads deliveries from a CSV with the columns ref, farmer, date, litres, grade. All rows go in, or none do.
     */
    public function importCsv(string $csv, ?int $userId = null): int
    {
        $rows = array_values(array_filter(array_map(trim(...), explode("\n", $csv)), fn (string $r) => $r !== ''));
        $header = array_map(fn ($h) => strtolower(trim((string) $h)), str_getcsv(array_shift($rows) ?? '', escape: ''));
        if ($header !== ['ref', 'farmer', 'date', 'litres', 'grade']) {
            throw new Problem('The first row must be: ref,farmer,date,litres,grade');
        }
        return $this->db->atomic(function () use ($rows, $userId): int {
            foreach ($rows as $i => $row) {
                $cells = str_getcsv($row, escape: '');
                try {
                    if (count($cells) !== 5) {
                        throw new Problem('expected 5 columns.');
                    }
                    [$ref, $farmer, $date, $litres, $grade] = array_map(fn ($c) => trim((string) $c), $cells);
                    $this->deliver($farmer, $date, $litres, $grade, $userId, $ref);
                } catch (Problem $e) {
                    throw new Problem('Row ' . ($i + 2) . ': ' . $e->getMessage() . ' Nothing was imported.');
                }
            }
            return count($rows);
        });
    }

    public function advance(int $farmerId, string $date, string $amount, ?int $userId = null): int
    {
        $farmer = $this->db->one('SELECT f.*, l.currency FROM farmers f JOIN locations l ON l.id = f.location_id WHERE f.id = ?', [$farmerId])
            ?? throw new Problem('There is no such farmer.', 404);
        $currency = $farmer['currency'];
        $minor = Money::parse($amount, $currency);
        $base = $this->money->toBase($minor, $currency, Dates::check($date));
        return $this->db->atomic(function () use ($farmer, $date, $currency, $minor, $base, $userId): int {
            $this->ledger->post($date, "Advance to {$farmer['code']}", 'advance', [
                [Ledger::ADVANCES, $base, $currency, $minor],
                [Ledger::BANK, -$base, $currency, -$minor],
            ], $userId);
            return $this->db->insert('advances', [
                'farmer_id' => $farmer['id'], 'date' => $date, 'currency' => $currency,
                'amount' => $minor, 'remaining' => $minor, 'remaining_base' => $base,
            ]);
        });
    }

    /** Gathers every unpaid delivery in a period into one payment run, one line for each farmer. */
    public function prepare(string $currency, string $from, string $to, int $userId): int
    {
        Dates::check($from);
        Dates::check($to);
        return $this->db->atomic(function () use ($currency, $from, $to, $userId): int {
            $rows = $this->db->all(
                'SELECT farmer_id, SUM(litres) litres, SUM(amount) gross, SUM(base) gross_base FROM deliveries
                 WHERE payment_batch_id IS NULL AND currency = ? AND date BETWEEN ? AND ? GROUP BY farmer_id ORDER BY farmer_id',
                [$currency, $from, $to],
            );
            if (!$rows) {
                throw new Problem("No unpaid $currency deliveries from $from to $to.");
            }
            $batch = $this->db->insert('payment_batches', ['currency' => $currency, 'from_date' => $from, 'to_date' => $to, 'created_by' => $userId]);
            $this->db->run(
                'UPDATE deliveries SET payment_batch_id = ? WHERE payment_batch_id IS NULL AND currency = ? AND date BETWEEN ? AND ?',
                [$batch, $currency, $from, $to],
            );
            foreach ($rows as $row) {
                $owed = (int) $this->db->value('SELECT COALESCE(SUM(remaining), 0) FROM advances WHERE farmer_id = ?', [$row['farmer_id']]);
                // Advances already spoken for by another run that is not paid yet.
                $held = (int) $this->db->value(
                    "SELECT COALESCE(SUM(deduction), 0) FROM payment_lines p JOIN payment_batches b ON b.id = p.batch_id
                     WHERE p.farmer_id = ? AND b.status IN ('draft','approved')",
                    [$row['farmer_id']],
                );
                $deduction = max(0, min($owed - $held, intdiv($row['gross'] * self::MAX_DEDUCTION_PERCENT, 100)));
                $this->db->insert('payment_lines', ['batch_id' => $batch, ...$row, 'deduction' => $deduction, 'net' => $row['gross'] - $deduction]);
            }
            return $batch;
        });
    }

    /** A second person must approve: whoever prepared the run cannot. */
    public function approve(int $batchId, int $userId): void
    {
        $batch = $this->batch($batchId, 'draft');
        if ((int) $batch['created_by'] === $userId) {
            throw new Problem('Someone other than the person who prepared this run has to approve it.', 403);
        }
        $this->db->run("UPDATE payment_batches SET status = 'approved', approved_by = ? WHERE id = ?", [$userId, $batchId]);
    }

    public function cancel(int $batchId): void
    {
        $this->db->atomic(function () use ($batchId): void {
            $batch = $this->batch($batchId);
            if (!in_array($batch['status'], ['draft', 'approved'], true)) {
                throw new Problem("Run $batchId is already {$batch['status']}.", 409);
            }
            $this->db->run("UPDATE payment_batches SET status = 'cancelled' WHERE id = ?", [$batchId]);
            $this->db->run('UPDATE deliveries SET payment_batch_id = NULL WHERE payment_batch_id = ?', [$batchId]);
        });
    }

    /**
     * Records that the bank has paid the run. The debt was booked at the rate on the delivery days and is settled at
     * today's rate, so any difference is an exchange gain or loss.
     */
    public function pay(int $batchId, string $date, ?int $userId = null): void
    {
        Dates::check($date);
        $this->db->atomic(function () use ($batchId, $date, $userId): void {
            $batch = $this->batch($batchId, 'approved');
            if ($date < $batch['to_date']) {
                throw new Problem("Run $batchId covers milk up to {$batch['to_date']}, so it cannot be paid before then.");
            }
            $currency = $batch['currency'];
            $gross = $grossBase = $deducted = $deductedBase = $net = 0;
            foreach ($this->db->all('SELECT * FROM payment_lines WHERE batch_id = ?', [$batchId]) as $line) {
                $gross += $line['gross'];
                $grossBase += $line['gross_base'];
                $net += $line['net'];
                $deducted += $line['deduction'];
                $deductedBase += $this->recoverAdvance((int) $line['farmer_id'], (int) $line['deduction']);
            }
            $paidBase = $this->money->toBase($net, $currency, $date);
            $this->ledger->post($date, "Farmer payment run $batchId", 'farmer-payment', [
                [Ledger::FARMERS, $grossBase, $currency, $gross],
                [Ledger::ADVANCES, -$deductedBase, $currency, -$deducted],
                [Ledger::BANK, -$paidBase, $currency, -$net],
                [Ledger::FX, -($grossBase - $deductedBase - $paidBase)],
            ], $userId, "RUN-$batchId");
            $this->db->run("UPDATE payment_batches SET status = 'paid', paid_on = ? WHERE id = ?", [$date, $batchId]);
        });
    }

    /** Takes $amount off the farmer's oldest advances and returns its value in the books. */
    private function recoverAdvance(int $farmerId, int $amount): int
    {
        $base = 0;
        foreach ($this->db->all('SELECT * FROM advances WHERE farmer_id = ? AND remaining > 0 ORDER BY date, id', [$farmerId]) as $a) {
            if ($amount === 0) {
                break;
            }
            $take = min($amount, $a['remaining']);
            $takeBase = Money::mulDiv($a['remaining_base'], $take, $a['remaining']);
            $this->db->run('UPDATE advances SET remaining = remaining - ?, remaining_base = remaining_base - ? WHERE id = ?', [$take, $takeBase, $a['id']]);
            $amount -= $take;
            $base += $takeBase;
        }
        return $base;
    }

    /** The file a bank or mobile-money bulk payment page takes: one row for each farmer. */
    public function paymentFile(int $batchId): string
    {
        $batch = $this->batch($batchId);
        if (!in_array($batch['status'], ['approved', 'paid'], true)) {
            throw new Problem('The payment file is ready once the run is approved.');
        }
        $out = "reference,name,phone,currency,amount\n";
        foreach ($this->lines($batchId) as $l) {
            if ($l['net'] > 0) {
                $cells = ["RUN$batchId-{$l['code']}", $l['name'], $l['phone'], $batch['currency'], str_replace(',', '', Money::format($l['net'], $batch['currency']))];
                $out .= implode(',', array_map(self::cell(...), $cells)) . "\n";
            }
        }
        return $out;
    }

    /** Quotes a CSV cell, and stops a name that starts like a formula from running in a spreadsheet. */
    private static function cell(string $text): string
    {
        if (preg_match('/^[=@\t\r-]|^\+(?!\d+$)/', $text)) {
            $text = "'$text";
        }
        return preg_match('/[",\n]/', $text) ? '"' . str_replace('"', '""', $text) . '"' : $text;
    }

    /** @return list<array<string,mixed>> */
    public function lines(int $batchId): array
    {
        return $this->db->all('SELECT p.*, f.code, f.name, f.phone FROM payment_lines p JOIN farmers f ON f.id = p.farmer_id WHERE batch_id = ? ORDER BY f.code', [$batchId]);
    }

    /** @return array<string,mixed> */
    public function batch(int $id, ?string $mustBe = null): array
    {
        $batch = $this->db->one('SELECT * FROM payment_batches WHERE id = ?', [$id]) ?? throw new Problem("There is no payment run $id.", 404);
        if ($mustBe !== null && $batch['status'] !== $mustBe) {
            throw new Problem("Run $id is {$batch['status']}, not $mustBe.", 409);
        }
        return $batch;
    }
}
