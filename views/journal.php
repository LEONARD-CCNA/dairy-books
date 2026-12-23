<?php
use DairyBooks\Ledger;

$entries = $b->db->all('SELECT j.*, (SELECT id FROM journal r WHERE r.reverses = j.id) reversed_by FROM journal j ORDER BY id DESC LIMIT 40');
$accounts = array_values(array_filter($b->db->all('SELECT * FROM accounts ORDER BY code'), fn ($a) => !in_array($a['code'], Ledger::CONTROLLED, true)));
$names = array_column($b->db->all('SELECT * FROM accounts'), 'name', 'code');
?>
<?php if ($can('journal')): ?>
<form method="post" action="/journal/post" class="card"><h2>Post an entry</h2><input type="hidden" name="csrf" value="<?= e($csrf) ?>">
  <div class="row"><?= field('Date', 'date', 'date', $today) . field('What for', 'memo') ?></div>
  <table><thead><tr><th>Account</th><th>Debit (KES)</th><th>Credit (KES)</th></tr></thead><tbody>
  <?php for ($n = 1; $n <= 4; $n++): ?><tr><td><select name="account[]" aria-label="Account, line <?= $n ?>"><?= options($accounts, 'code', fn ($a) => "{$a['code']} {$a['name']}") ?></select></td><td><input name="debit[]" inputmode="decimal" aria-label="Debit, line <?= $n ?>"></td><td><input name="credit[]" inputmode="decimal" aria-label="Credit, line <?= $n ?>"></td></tr><?php endfor ?>
  </tbody></table><button>Post</button></form>
<?php endif ?>
<section class="card"><h2>Latest entries</h2><table><thead><tr><th>No.</th><th>Date</th><th>Entry</th><th class="num">Debit</th><th class="num">Credit</th></tr></thead>
<?php foreach ($entries as $j): ?><tbody class="group"><tr><td><?= e($j['id']) ?></td><td><?= e($j['date']) ?></td><td colspan="3"><strong><?= e($j['memo']) ?></strong>
  <?php if ($j['reversed_by']): ?><span class="tag">reversed by <?= e($j['reversed_by']) ?></span><?php elseif ($j['source'] === 'manual' && $can('journal')): ?><form method="post" action="/journal/reverse" class="inline"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="id" value="<?= e($j['id']) ?>"><button class="link">Reverse</button></form><?php endif ?></td></tr>
  <?php foreach ($b->db->all('SELECT * FROM journal_lines WHERE journal_id = ? ORDER BY id', [$j['id']]) as $l): ?><tr><td></td><td></td><td><?= e("{$l['account']} {$names[$l['account']]}") ?></td><td><?= $l['base'] > 0 ? money($l['base']) : '' ?></td><td><?= $l['base'] < 0 ? money(-$l['base']) : '' ?></td></tr><?php endforeach ?></tbody><?php endforeach ?>
</table></section>
