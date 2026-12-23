<?php
$runs = $b->db->all('SELECT b.*, u.name maker, COUNT(p.farmer_id) farmers, COALESCE(SUM(p.net),0) net FROM payment_batches b LEFT JOIN payment_lines p ON p.batch_id = b.id LEFT JOIN users u ON u.id = b.created_by GROUP BY b.id ORDER BY b.id DESC');
$unpaid = $b->db->all('SELECT currency, COUNT(DISTINCT farmer_id) farmers, SUM(amount) amount, MIN(date) since, MAX(date) last FROM deliveries WHERE payment_batch_id IS NULL GROUP BY currency');
?>
<section class="card"><h2>Milk not in a payment run yet</h2>
<?php if (!$unpaid): ?><p>Everything delivered so far is in a run.</p><?php endif ?>
<?php foreach ($unpaid as $u): ?>
  <form method="post" action="/payments/prepare" class="row"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="currency" value="<?= e($u['currency']) ?>">
  <span><strong><?= e($u['currency']) ?> <?= money($u['amount'], $u['currency']) ?></strong> to <?= e($u['farmers']) ?> farmers</span>
  <?php if ($can('pay.prepare')): ?><?= field('From', 'from', 'date', $u['since']) . field('To', 'to', 'date', $u['last']) ?><button>Prepare a run</button><?php endif ?></form>
<?php endforeach ?></section>
<section class="card"><h2>Runs</h2>
<table><thead><tr><th>Run</th><th>Milk from</th><th>To</th><th class="num">Farmers</th><th class="num">To pay</th><th>Prepared by</th><th>Status</th></tr></thead><tbody>
<?php foreach ($runs as $r): ?><tr><td><a href="/payments/<?= e($r['id']) ?>">Run <?= e($r['id']) ?></a></td><td><?= e($r['from_date']) ?></td><td><?= e($r['to_date']) ?></td><td class="num"><?= e($r['farmers']) ?></td><td class="num"><?= e($r['currency']) ?> <?= money($r['net'], $r['currency']) ?></td><td><?= e($r['maker']) ?></td><td><span class="tag <?= $r['status'] === 'paid' ? 'good' : '' ?>"><?= e($r['status']) ?></span></td></tr><?php endforeach ?>
</tbody></table></section>
