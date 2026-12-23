<?php
declare(strict_types=1);

namespace DairyBooks;

/** Plant, vehicles and cooling tanks, and the depreciation charged on them each month. */
final class Assets
{
    public function __construct(private readonly Database $db, private readonly Ledger $ledger)
    {
    }

    /** $term is the life in months for the straight-line method, or the yearly percentage for reducing balance. */
    public function buy(string $name, string $date, string $cost, string $residual, string $method, string $term, ?int $userId = null): int
    {
        $costMinor = Money::parse($cost, Money::BASE);
        $residualMinor = Money::parse($residual === '' ? '0' : $residual, Money::BASE);
        if ($residualMinor >= $costMinor) {
            throw new Problem('The residual value has to be below the cost.');
        }
        $straight = $method === 'straight';
        $value = Money::fixed($term, $straight ? 0 : 2, $straight ? 'life in months' : 'yearly rate');
        if ($value === 0 || (!$straight && $value >= 10_000)) {
            throw new Problem('Give a life above zero months, or a rate between 0 and 100%.');
        }
        return $this->db->atomic(function () use ($name, $date, $costMinor, $residualMinor, $method, $straight, $value, $userId): int {
            $this->ledger->post($date, "Bought $name", 'asset', [[Ledger::ASSETS, $costMinor], [Ledger::BANK, -$costMinor]], $userId);
            return $this->db->insert('assets', [
                'name' => $name, 'bought_on' => $date, 'cost' => $costMinor, 'residual' => $residualMinor, 'method' => $method,
                'life_months' => $straight ? $value : null, 'yearly_rate' => $straight ? null : $value,
            ]);
        });
    }

    /** Charges one month ("2026-03") on every asset owned by then. Running the same month twice charges nothing more. */
    public function depreciate(string $month, ?int $userId = null): int
    {
        $start = Dates::check("$month-01");
        $end = (new \DateTimeImmutable($start))->format('Y-m-t');
        return $this->db->atomic(function () use ($month, $end, $userId): int {
            $total = 0;
            $due = $this->db->all('SELECT * FROM assets a WHERE bought_on <= ? AND NOT EXISTS (SELECT 1 FROM depreciation d WHERE d.asset_id = a.id AND d.month = ?)', [$end, $month]);
            foreach ($due as $a) {
                $left = $a['cost'] - $a['residual'] - $a['depreciated'];
                $charge = $a['method'] === 'straight'
                    ? Money::mulDiv($a['cost'] - $a['residual'], 1, $a['life_months'])
                    : Money::mulDiv($a['cost'] - $a['depreciated'], $a['yearly_rate'], 120_000);
                $charge = min($charge, $left);
                if ($charge <= 0) {
                    continue;
                }
                $this->db->insert('depreciation', ['asset_id' => $a['id'], 'month' => $month, 'amount' => $charge]);
                $this->db->run('UPDATE assets SET depreciated = depreciated + ? WHERE id = ?', [$charge, $a['id']]);
                $total += $charge;
            }
            if ($total > 0) {
                $this->ledger->post($end, "Depreciation for $month", 'depreciation', [[Ledger::DEPRECIATION, $total], [Ledger::ACCUMULATED, -$total]], $userId);
            }
            return $total;
        });
    }
}
