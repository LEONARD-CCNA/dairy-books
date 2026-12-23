<?php
declare(strict_types=1);

namespace DairyBooks;

/** Every figure here is worked out from the journal when it is asked for, so reports are never out of date. */
final class Reports
{
    public function __construct(private readonly Database $db)
    {
    }

    /** @return array{rows:list<array<string,mixed>>,debits:int,credits:int} */
    public function trialBalance(string $date): array
    {
        $rows = $this->balances('0000-01-01', $date);
        return [
            'rows' => $rows,
            'debits' => array_sum(array_map(fn ($r) => max(0, $r['balance']), $rows)),
            'credits' => -array_sum(array_map(fn ($r) => min(0, $r['balance']), $rows)),
        ];
    }

    /** @return array{income:list<array<string,mixed>>,expenses:list<array<string,mixed>>,gross_profit:int,profit:int} */
    public function incomeStatement(string $from, string $to): array
    {
        $rows = $this->balances($from, $to);
        $pick = fn (string $type, int $sign) => array_values(array_map(
            fn ($r) => [...$r, 'balance' => $sign * $r['balance']],
            array_filter($rows, fn ($r) => $r['type'] === $type),
        ));
        $income = $pick('income', -1);
        $expenses = $pick('expense', 1);
        $byCode = array_column([...$income, ...$expenses], 'balance', 'code');
        return [
            'income' => $income,
            'expenses' => $expenses,
            'gross_profit' => ($byCode[Ledger::SALES] ?? 0) - ($byCode[Ledger::COGS] ?? 0) - ($byCode[Ledger::SPOILAGE] ?? 0),
            'profit' => array_sum(array_column($income, 'balance')) - array_sum(array_column($expenses, 'balance')),
        ];
    }

    /** @return array{assets:list<array<string,mixed>>,liabilities:list<array<string,mixed>>,equity:list<array<string,mixed>>,total_assets:int,total_funding:int} */
    public function balanceSheet(string $date): array
    {
        $side = ['asset' => [], 'liability' => [], 'equity' => []];
        $profit = 0;
        foreach ($this->balances('0000-01-01', $date) as $r) {
            if (isset($side[$r['type']])) {
                $side[$r['type']][] = [...$r, 'balance' => $r['type'] === 'asset' ? $r['balance'] : -$r['balance']];
            } else {
                $profit -= $r['balance'];
            }
        }
        $side['equity'][] = ['code' => '', 'name' => 'Profit to date', 'type' => 'equity', 'balance' => $profit];
        $sum = fn (string $k) => array_sum(array_column($side[$k], 'balance'));
        return [
            'assets' => $side['asset'], 'liabilities' => $side['liability'], 'equity' => $side['equity'],
            'total_assets' => $sum('asset'), 'total_funding' => $sum('liability') + $sum('equity'),
        ];
    }

    /** VAT charged in each country over a period, in KES. @return list<array<string,mixed>> */
    public function vat(string $from, string $to): array
    {
        return $this->db->all(
            'SELECT l.country, COUNT(*) invoices, SUM(i.tax_base) tax FROM invoices i JOIN locations l ON l.id = i.location_id WHERE i.date BETWEEN ? AND ? GROUP BY l.country ORDER BY l.country',
            [$from, $to],
        );
    }

    /** @return list<array{code:string,name:string,type:string,balance:int}> */
    private function balances(string $from, string $to): array
    {
        return $this->db->all(
            'SELECT a.code, a.name, a.type, SUM(l.base) balance FROM journal_lines l JOIN journal j ON j.id = l.journal_id JOIN accounts a ON a.code = l.account
             WHERE j.date BETWEEN ? AND ? GROUP BY a.code HAVING SUM(l.base) <> 0 ORDER BY a.code',
            [$from, $to],
        );
    }
}
