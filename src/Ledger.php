<?php
declare(strict_types=1);

namespace DairyBooks;

/** The general ledger. Everything that touches money ends up here as a balanced entry. */
final class Ledger
{
    public const BANK = '1000';
    public const RECEIVABLES = '1100';
    public const ADVANCES = '1150';
    public const RAW_MILK = '1200';
    public const FINISHED = '1210';
    public const ASSETS = '1500';
    public const ACCUMULATED = '1590';
    public const FARMERS = '2000';
    public const VAT = '2100';
    public const CAPITAL = '3000';
    public const SALES = '4000';
    public const FX = '4900';
    public const COGS = '5000';
    public const SPOILAGE = '5100';
    public const DEPRECIATION = '6100';

    public const CHART = [
        [self::BANK, 'Bank', 'asset'],
        [self::RECEIVABLES, 'Trade receivables', 'asset'],
        [self::ADVANCES, 'Advances to farmers', 'asset'],
        [self::RAW_MILK, 'Raw milk stock', 'asset'],
        [self::FINISHED, 'Finished goods stock', 'asset'],
        [self::ASSETS, 'Plant and vehicles', 'asset'],
        [self::ACCUMULATED, 'Accumulated depreciation', 'asset'],
        [self::FARMERS, 'Owed to farmers', 'liability'],
        [self::VAT, 'VAT payable', 'liability'],
        [self::CAPITAL, 'Capital', 'equity'],
        [self::SALES, 'Sales', 'income'],
        [self::FX, 'Exchange gains and losses', 'income'],
        [self::COGS, 'Cost of goods sold', 'expense'],
        [self::SPOILAGE, 'Spoiled stock', 'expense'],
        ['6000', 'Salaries and wages', 'expense'],
        ['6010', 'Transport and fuel', 'expense'],
        ['6020', 'Electricity and water', 'expense'],
        [self::DEPRECIATION, 'Depreciation', 'expense'],
        ['6900', 'Other expenses', 'expense'],
    ];

    /** Accounts kept by the other modules. Typing entries into them would put them out of step with farmers, invoices and stock. */
    public const CONTROLLED = [self::RECEIVABLES, self::ADVANCES, self::RAW_MILK, self::FINISHED, self::ASSETS, self::ACCUMULATED, self::FARMERS];

    public function __construct(private readonly Database $db)
    {
    }

    /**
     * Posts one entry. Debits are positive and credits negative, in KES cents, and they must add up to zero.
     *
     * @param list<array{0:string,1:int,2?:string,3?:int}> $lines account, base amount, currency, amount in that currency
     */
    public function post(string $date, string $memo, string $source, array $lines, ?int $userId = null, ?string $ref = null, ?int $reverses = null): int
    {
        Dates::check($date);
        $lines = array_values(array_filter($lines, fn (array $l) => $l[1] !== 0));
        $total = array_sum(array_column($lines, 1));
        if ($total !== 0) {
            throw new Problem('Debits and credits differ by KES ' . Money::format(abs($total)) . '.');
        }
        if (count($lines) < 2) {
            throw new Problem('An entry needs at least two lines.');
        }
        return $this->db->atomic(function () use ($date, $memo, $source, $lines, $userId, $ref, $reverses): int {
            if ($ref !== null && $this->db->value('SELECT 1 FROM journal WHERE ref = ?', [$ref])) {
                throw new Problem("Entry $ref is already in the books.", 409);
            }
            $id = $this->db->insert('journal', ['date' => $date, 'memo' => $memo, 'source' => $source, 'ref' => $ref, 'user_id' => $userId, 'reverses' => $reverses]);
            foreach ($lines as $line) {
                if (!$this->db->value('SELECT 1 FROM accounts WHERE code = ?', [$line[0]])) {
                    throw new Problem("There is no account {$line[0]}.");
                }
                $this->db->insert('journal_lines', [
                    'journal_id' => $id, 'account' => $line[0], 'base' => $line[1],
                    'currency' => $line[2] ?? Money::BASE, 'amount' => $line[3] ?? $line[1],
                ]);
            }
            return $id;
        });
    }

    /** @param list<array{0:string,1:int}> $lines */
    public function manual(string $date, string $memo, array $lines, ?int $userId = null): int
    {
        foreach ($lines as [$account, $base]) {
            if ($base !== 0 && in_array($account, self::CONTROLLED, true)) {
                throw new Problem("Account $account is kept by the stock, farmers, sales and assets pages, so it can't be typed into.");
            }
        }
        return $this->post($date, $memo, 'manual', $lines, $userId);
    }

    /** Cancels a manual entry with its mirror image. Entries made by other modules are undone there, not here. */
    public function reverse(int $id, string $date, ?int $userId = null): int
    {
        $entry = $this->db->one('SELECT * FROM journal WHERE id = ?', [$id]) ?? throw new Problem("There is no entry $id.", 404);
        if ($entry['source'] !== 'manual') {
            throw new Problem('Only entries typed in by hand can be reversed here.');
        }
        if ($this->db->value('SELECT 1 FROM journal WHERE reverses = ?', [$id])) {
            throw new Problem("Entry $id has already been reversed.", 409);
        }
        $lines = array_map(
            fn (array $l) => [$l['account'], -$l['base'], $l['currency'], -$l['amount']],
            $this->db->all('SELECT * FROM journal_lines WHERE journal_id = ? ORDER BY id', [$id]),
        );
        return $this->post($date, "Reversal of entry $id: {$entry['memo']}", 'reversal', $lines, $userId, null, $id);
    }

    /** Balance of one account up to and including a date, debit positive. */
    public function balance(string $account, string $upTo = '9999-12-31'): int
    {
        return (int) $this->db->value(
            'SELECT COALESCE(SUM(base), 0) FROM journal_lines l JOIN journal j ON j.id = l.journal_id WHERE account = ? AND date <= ?',
            [$account, $upTo],
        );
    }
}
