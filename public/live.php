<?php
/* Who is on each shop right now (seen in the last 2 minutes). The page reloads itself every 20 seconds. */
require __DIR__ . '/../app/boot.php';
$u = need();
$stores = my_stores($u);
$res = ask_stores($stores, 'live');
head('Live', 'live', $u); ?>
<meta http-equiv="refresh" content="20">
<div class="top"><h1>Live</h1><small>Updates every 20 seconds. Last: <?= date('g:i:s a') ?></small></div>
<?php store_errors($res); ?>
<div class="nums"><?php foreach ($res as $k => $r) if ($r['ok']): ?><span style="--c:<?= h($stores[$k]['colour']) ?>" class="shopnum"><b><?= (int) $r['data']['now'] ?></b>on <?= h($stores[$k]['name']) ?> now, <?= (int) $r['data']['today'] ?> today</span><?php endif ?></div>
<?php foreach ($res as $k => $r): if (!$r['ok']) continue; ?>
<div class="top gap"><h2><?= tag($k) ?> <?= h($stores[$k]['name']) ?></h2><?= open_link($k, '/admin/live.php', 'Live page there') ?></div>
<?php if (!$r['data']['people']): ?><p class="none">Nobody on the site right now.</p><?php else: ?>
<div class="scroll"><table><thead><tr><th>Looking at</th><th>Bag</th><th>Came from</th><th class="n">On the site</th></tr></thead><tbody>
<?php foreach ($r['data']['people'] as $p): ?><tr><td><?= h($p['page']) ?><?= ($p['extra'] ?? '') !== '' ? '<br><small>' . h($p['extra']) . '</small>' : '' ?></td>
  <td><?= $p['bag'] ? plural($p['bag'], 'piece', 'pieces') . ', ' . h($p['bag_value']) : '<small>Empty</small>' ?><?= $p['checkout'] ? '<br><small>Reached checkout</small>' : '' ?></td>
  <td><?= h($p['source'] ?: 'Typed it or a bookmark') ?><br><small><?= h($p['device']) ?></small></td><td class="n"><?= $p['since'] ? (int) $p['since'] . ' min' : 'Just came' ?></td></tr><?php endforeach ?>
</tbody></table></div>
<?php endif; endforeach;
foot();
