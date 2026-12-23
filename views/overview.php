<?php
use DairyBooks\{Dates, Ledger, Stock};

$from = Dates::addDays($today, -29);
$is = $b->reports->incomeStatement($from, $today);
$sales = array_column($is['income'], 'balance', 'code')[Ledger::SALES] ?? 0;
$alerts = $b->stock->alerts($today);
$drafts = $b->db->all("SELECT * FROM payment_batches WHERE status IN ('draft','approved')");
$tiles = [
    ['Bank', $b->ledger->balance(Ledger::BANK)],
    ['Sales, last 30 days', $sales],
    ['Profit, last 30 days', $is['profit']],
    ['Owed to farmers', -$b->ledger->balance(Ledger::FARMERS)],
    ['Owed by customers', $b->ledger->balance(Ledger::RECEIVABLES)],
];
?>
<ul class="tiles">
  <?php foreach ($tiles as [$name, $value]): ?><li><span><?= e($name) ?></span><strong>KES <?= money($value) ?></strong></li><?php endforeach ?>
</ul>
<section class="card">
  <h2>Stock to use or lose</h2>
  <?php if (!$alerts): ?><p>Nothing expires in the next 3 days.</p><?php else: ?>
  <table><thead><tr><th>Product</th><th>Location</th><th class="num">Quantity</th><th>Expires</th><th class="num">Cost (KES)</th></tr></thead><tbody>
  <?php foreach ($alerts as $a): ?>
    <tr><td><?= e($a['name']) ?></td><td><?= e($a['location']) ?></td><td class="num"><?= e(Stock::qty($a['remaining'])) ?> <?= e($a['unit']) ?></td>
    <td><span class="tag <?= $a['days_left'] < 0 ? 'bad' : ($a['days_left'] < 2 ? 'warn' : '') ?>"><?= e(match (true) { $a['days_left'] < 0 => 'Expired', $a['days_left'] === 0 => 'Today', $a['days_left'] === 1 => 'Tomorrow', default => "In {$a['days_left']} days" }) ?></span></td>
    <td><?= money($a['remaining_cost']) ?></td></tr>
  <?php endforeach ?></tbody></table><?php endif ?>
</section>
<?php if ($drafts): ?>
<section class="card"><h2>Farmer payments in progress</h2><ul>
  <?php foreach ($drafts as $d): ?><li><a href="/payments/<?= e($d['id']) ?>">Run <?= e($d['id']) ?></a>, <?= e($d['currency']) ?>, <?= e($d['from_date']) ?> to <?= e($d['to_date']) ?>: <?= $d['status'] === 'draft' ? 'waiting for approval' : 'approved, waiting to be paid' ?></li><?php endforeach ?>
</ul></section>
<?php endif ?>
