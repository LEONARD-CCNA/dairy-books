<?php
declare(strict_types=1);

namespace DairyBooks;

/** A made-up dairy with a month of trading that ends on $today, so there is something to look at. */
final class Demo
{
    public const PASSWORD = 'demo-password';

    public static function fill(Books $b, string $today): void
    {
        $day = fn (int $ago) => Dates::addDays($today, -$ago);
        $b->db->atomic(function () use ($b, $day, $today): void {
            $users = [];
            foreach (['Amina' => 'accountant', 'Brian' => 'manager', 'Carol' => 'clerk', 'Dan' => 'viewer', 'Esther' => 'admin'] as $name => $role) {
                $users[$role] = $b->auth->addUser($name, "$role@example.com", self::PASSWORD, $role);
            }
            $by = $users['accountant'];
            foreach (['KE' => 1600, 'UG' => 1800, 'TZ' => 1800, 'RW' => 1800, 'BI' => 1800] as $country => $rate) {
                $b->db->insert('tax_rates', compact('country', 'rate'));
            }
            foreach (['UGX' => ['0.034600', '0.035900'], 'TZS' => ['0.049200', '0.048500'], 'RWF' => ['0.089000', '0.088100'], 'BIF' => ['0.043500', '0.043800'], 'USD' => ['129.10', '129.60']] as $c => [$then, $now]) {
                $b->money->setRate($c, $day(45), $then);
                $b->money->setRate($c, $day(5), $now);
            }
            $at = [];
            foreach ([['Kilele plant', 'KE', 'KES', 'plant'], ['Coast depot', 'KE', 'KES', 'depot'], ['Mbarara collection', 'UG', 'UGX', 'collection'], ['Arusha collection', 'TZ', 'TZS', 'collection']] as [$name, $country, $currency, $kind]) {
                $at[$name] = $b->db->insert('locations', compact('name', 'country', 'currency', 'kind'));
            }
            $plant = $at['Kilele plant'];
            $b->db->insert('products', ['sku' => 'RAW', 'name' => 'Raw milk', 'unit' => 'litres', 'shelf_days' => 3, 'taxable' => 0, 'raw' => 1]);
            $p = [];
            foreach ([['MILK-500', 'Fresh milk 500ml', 'packets', 7, 0], ['YOG-250', 'Strawberry yoghurt 250ml', 'cups', 21, 1], ['GHEE-1K', 'Ghee 1kg', 'tins', 270, 1], ['BUT-500', 'Butter 500g', 'blocks', 90, 1]] as [$sku, $name, $unit, $shelf, $tax]) {
                $p[$sku] = $b->db->insert('products', ['sku' => $sku, 'name' => $name, 'unit' => $unit, 'shelf_days' => $shelf, 'taxable' => $tax]);
            }
            foreach (['KES' => ['52', '48', '43'], 'UGX' => ['1450', '1350', '1200'], 'TZS' => ['1050', '980', '900']] as $c => $prices) {
                foreach (['A', 'B', 'C'] as $i => $grade) {
                    $b->farmers->setPrice($c, $grade, $day(45), $prices[$i]);
                }
            }
            $b->ledger->post($day(40), 'Opening capital', 'manual', [[Ledger::BANK, 700_000_000], [Ledger::CAPITAL, -700_000_000]], $by, 'OPENING');
            $b->assets->buy('Pasteuriser', $day(38), '1800000', '180000', 'straight', '120', $by);
            $b->assets->buy('Collection truck', $day(38), '3200000', '400000', 'reducing', '25', $by);

            $farmers = [];
            $names = ['Kilele plant' => ['Wanjiru', 'Otieno', 'Chebet', 'Mutua', 'Halima', 'Kamau', 'Achieng', 'Korir'], 'Mbarara collection' => ['Tumusiime', 'Nakato', 'Mugisha', 'Atuhaire'], 'Arusha collection' => ['Neema', 'Juma', 'Mollel']];
            $n = 0;
            foreach ($names as $place => $list) {
                foreach ($list as $name) {
                    $code = sprintf('F%03d', ++$n);
                    $farmers[$place][] = [$code, $b->farmers->add($code, "$name Dairy", sprintf('+2547000000%02d', $n), $at[$place])];
                }
            }
            $b->farmers->advance($farmers['Kilele plant'][1][1], $day(30), '6000', $by);
            $b->farmers->advance($farmers['Mbarara collection'][0][1], $day(30), '180000', $by);

            $customers = [];
            foreach ([['Baraka Supermarkets', 'KES', 30], ['Mzizi Wholesalers', 'KES', 14], ['Pearl Foods Kampala', 'UGX', 30]] as [$name, $currency, $terms]) {
                $customers[$name] = $b->db->insert('customers', ['name' => $name, 'currency' => $currency, 'terms_days' => $terms]);
            }

            // A small fixed pattern stands in for chance, so the demo is the same every time.
            for ($ago = 28; $ago >= 1; $ago--) {
                foreach ($farmers as $place => $list) {
                    foreach ($list as $i => [$code]) {
                        $litres = 60 + ($ago * 7 + $i * 13) % 45;
                        $b->farmers->deliver($code, $day($ago), "$litres.5", ['A', 'A', 'B', 'A', 'C'][($ago + $i) % 5], $by);
                    }
                }
                if ($ago % 2 === 0) {
                    foreach (['Mbarara collection', 'Arusha collection'] as $place) {
                        $raw = $b->stock->available($b->stock->rawMilkId(), $at[$place], $day($ago));
                        $b->stock->transfer($b->stock->rawMilkId(), $at[$place], $plant, $day($ago), str_replace(',', '', Stock::qty($raw)));
                    }
                    // Packets, cups, blocks and tins that a litre of milk makes, and what each one sells for.
                    $sku = ['MILK-500', 'YOG-250', 'MILK-500', 'BUT-500', 'MILK-500', 'GHEE-1K'][intdiv($ago, 2) % 6];
                    $use = intdiv($b->stock->available($b->stock->rawMilkId(), $plant, $day($ago)), 1000) - 40;
                    $made = (int) ($use * ['MILK-500' => 2, 'YOG-250' => 4, 'BUT-500' => 0.1, 'GHEE-1K' => 0.05][$sku]);
                    $b->stock->produce($p[$sku], $plant, $day($ago), (string) $made, (string) $use, $by);
                    $b->stock->writeOffExpired($day($ago), $by);

                    $who = array_values($customers)[intdiv($ago, 2) % 3];
                    $ugx = $who === $customers['Pearl Foods Kampala'];
                    $lines = [];
                    foreach (['MILK-500' => ['60', '1750'], 'YOG-250' => ['45', '1300'], 'BUT-500' => ['640', '18500'], 'GHEE-1K' => ['1350', '39000']] as $sku => $price) {
                        $q = intdiv($b->stock->available($p[$sku], $plant, $day($ago)) * 4, 5000);
                        if ($q > 0) {
                            $lines[] = ['sku' => $sku, 'qty' => (string) $q, 'price' => $price[(int) $ugx]];
                        }
                    }
                    $inv = $b->sales->invoice($who, $plant, $day($ago), $lines, $by);
                    if ($ago > 12) {
                        $total = $b->db->one('SELECT outstanding, currency FROM invoices WHERE id = ?', [$inv]);
                        $b->sales->receive($inv, $day($ago - 10), Money::format(intdiv($total['outstanding'], $ago % 4 ? 1 : 2), $total['currency']), $by);
                    }
                }
            }
            $b->ledger->post($day(3), 'Wages for the month', 'manual', [['6000', 21_000_000], [Ledger::BANK, -21_000_000]], $by);
            $b->ledger->post($day(3), 'Fuel for collection rounds', 'manual', [['6010', 4_650_000], [Ledger::BANK, -4_650_000]], $by);
            $b->assets->depreciate(substr($day(20), 0, 7), $by);

            $paid = $b->farmers->prepare('KES', $day(28), $day(15), $by);
            $b->farmers->approve($paid, $users['manager']);
            $b->farmers->pay($paid, $day(14), $by);
            $ug = $b->farmers->prepare('UGX', $day(28), $day(8), $by);
            $b->farmers->approve($ug, $users['manager']);
            $b->farmers->pay($ug, $day(4), $by);
            $b->farmers->prepare('KES', $day(14), $day(1), $by);
            $b->log($by, 'demo', "Demo books filled up to $today");
        });
    }
}
