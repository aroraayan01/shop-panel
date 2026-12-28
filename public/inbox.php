<?php
/* What customers asked, in both shops: questions, returns, cancellations. Answering happens in the shop's own admin
   (its help desk and returns pages send the replies). */
require __DIR__ . '/../app/boot.php';
$u = need();
$stores = my_stores($u);
$res = ask_stores($stores, 'inbox');
$rows = [];
foreach ($res as $k => $r) if ($r['ok']) foreach ($r['data']['items'] as $i) $rows[] = $i + ['store' => $k];
usort($rows, fn($a, $b) => $a['at'] <=> $b['at']);   // oldest first: they have waited longest
head('Asked', 'inbox', $u); ?>
<div class="top"><div><h1>Asked</h1><p class="small">Questions, returns and cancellations waiting for an answer, the one waiting longest first.</p></div></div>
<?php store_errors($res);
if (!$rows): ?><div class="card"><h2>Nobody is waiting.</h2><p class="none">When a customer asks something or wants to return or cancel, it shows up here.</p></div><?php else: ?>
<div class="scroll"><table><thead><tr><th>Shop</th><th>What</th><th>Who</th><th>Asked</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $i): ?>
  <tr><td><?= tag($i['store']) ?></td><td><b><?= h($i['kind']) ?></b><?= $i['text'] !== '' ? '<br>' . h($i['text']) : '' ?></td>
    <td><?= h($i['name']) ?><?= $i['order'] !== '' ? '<br><a class="go" href="' . h(order_url($i['store'], $i['order'])) . '">' . h($i['order']) . '</a>' : '' ?></td>
    <td><small><?= date('j M, g:i a', (int) $i['at']) ?></small></td><td class="n"><?= open_link($i['store'], $i['path'], 'Answer', 'btn small dark') ?></td></tr>
<?php endforeach ?></tbody></table></div>
<?php endif;
foot();
