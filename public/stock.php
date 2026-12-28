<?php
/* What is running low or sold out in both shops. Counting and changing stock happens in each shop's own Stock page. */
require __DIR__ . '/../app/boot.php';
$u = need();
$stores = my_stores($u);
$res = ask_stores($stores, 'stock');
head('Stock', 'stock', $u); ?>
<h1>Stock</h1>
<p class="small">Everything at or below its low-stock number. Click one to count or change it in that shop.</p>
<?php store_errors($res);
foreach ($res as $k => $r): if (!$r['ok']) continue; $items = $r['data']['items']; $s = $stores[$k]; ?>
<div class="top gap"><h2><?= tag($k) ?> <?= h($s['name']) ?></h2><?= open_link($k, $k === 'phk' ? '/admin/inventory.php' : '/admin/stock.php', 'All stock there') ?></div>
<?php if (!$items): ?><p class="none">Nothing is running low. <?= (int) $r['data']['counted'] ?> pieces counted in stock.</p><?php else: ?>
<div class="scroll"><table><thead><tr><th>Product</th><th class="n">Left</th><th class="n">Low at</th></tr></thead><tbody>
<?php foreach ($items as $i): ?><tr class="<?= $i['qty'] === 0 ? 'out' : '' ?>"><td><?= open_link($k, $i['path'], h($i['name']), 'go') ?><?= $i['variant'] !== '' ? '<br><small>' . h($i['variant']) . '</small>' : '' ?></td>
  <td class="n"><b><?= $i['qty'] === 0 ? 'Sold out' : (int) $i['qty'] ?></b></td><td class="n"><?= (int) $i['low_at'] ?></td></tr><?php endforeach ?>
</tbody></table></div>
<?php endif; endforeach;
foot();
