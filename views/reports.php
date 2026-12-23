<?php
use DairyBooks\{Dates, Problem};

$get = fn (string $k, string $default) => is_string($query[$k] ?? null) && $query[$k] !== '' ? Dates::check($query[$k]) : $default;
try {
    $to = $get('to', $today);
    $from = $get('from', Dates::addDays($to, -29));
} catch (Problem $p) {
    [$to, $from] = [$today, Dates::addDays($today, -29)];
}
$is = $b->reports->incomeStatement($from, $to);
$bs = $b->reports->balanceSheet($to);
$tb = $b->reports->trialBalance($to);
$rows = fn (array $list) => implode('', array_map(fn ($r) => '<tr><td>' . e($r['name']) . '</td><td>' . money($r['balance']) . '</td></tr>', $list));
$total = fn (string $name, int $v) => '<tr class="total"><th>' . e($name) . '</th><td>' . money($v) . '</td></tr>';
?>
<form class="row"><?= field('From', 'from', 'date', $from) . field('To', 'to', 'date', $to) ?><button>Show</button><span>All figures in KES</span></form>
<div class="reports">
<section class="card"><h2>Income statement</h2><p><?= e($from) ?> to <?= e($to) ?></p><table>
  <tbody><?= $rows($is['income']) ?></tbody><tbody class="group"><?= $rows($is['expenses']) ?><?= $total('Gross profit', $is['gross_profit']) . $total('Profit', $is['profit']) ?></tbody></table></section>
<section class="card"><h2>Balance sheet</h2><p>At <?= e($to) ?></p><table>
  <tbody><?= $rows($bs['assets']) . $total('Total assets', $bs['total_assets']) ?></tbody>
  <tbody class="group"><?= $rows($bs['liabilities']) . $rows($bs['equity']) . $total('Liabilities and equity', $bs['total_funding']) ?></tbody></table></section>
<section class="card"><h2>Trial balance</h2><p>At <?= e($to) ?></p><table><thead><tr><th>Account</th><th class="num">Debit</th><th class="num">Credit</th></tr></thead><tbody>
  <?php foreach ($tb['rows'] as $r): ?><tr><td><?= e("{$r['code']} {$r['name']}") ?></td><td><?= $r['balance'] > 0 ? money($r['balance']) : '' ?></td><td><?= $r['balance'] < 0 ? money(-$r['balance']) : '' ?></td></tr><?php endforeach ?>
  <tr class="total"><th>Total</th><td><?= money($tb['debits']) ?></td><td><?= money($tb['credits']) ?></td></tr></tbody></table></section>
<section class="card"><h2>Who owes us</h2><p>At <?= e($to) ?>, by days overdue</p><table><thead><tr><th>Customer</th><th class="num">Not due</th><th class="num">1-30</th><th class="num">31-60</th><th class="num">61-90</th><th class="num">Over 90</th></tr></thead><tbody>
  <?php foreach ($b->sales->aged($to) as $name => $a): ?><tr><td><?= e($name) ?></td><?php foreach (['not due', '1-30', '31-60', '61-90', 'over 90'] as $k): ?><td><?= money($a[$k]) ?></td><?php endforeach ?></tr><?php endforeach ?></tbody></table>
  <h2>VAT charged</h2><table><tbody><?php foreach ($b->reports->vat($from, $to) as $v): ?><tr><td><?= e($v['country']) ?>, <?= e($v['invoices']) ?> invoices</td><td><?= money($v['tax']) ?></td></tr><?php endforeach ?></tbody></table></section>
</div>
