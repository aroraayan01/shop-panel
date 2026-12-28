<?php
/* Customers of both shops: one line per phone number in each shop, newest first. */
require __DIR__ . '/../app/boot.php';
$u = need();
$stores = my_stores($u);
$only = isset($stores[get('store')]) ? get('store') : '';
$find = mb_substr(get('q'), 0, 60);
$res = ask_stores($only ? [$only => $stores[$only]] : $stores, 'customers', array_filter(['q' => $find, 'limit' => 200]));
$rows = [];
foreach ($res as $k => $r) if ($r['ok']) foreach ($r['data']['customers'] as $c) $rows[] = $c + ['store' => $k];
usort($rows, fn($a, $b) => $b['at'] <=> $a['at']);
$again = count(array_filter($rows, fn($c) => $c['orders'] > 1));
head('Customers', 'customers', $u); ?>
<div class="top"><h1>Customers</h1><small><?= plural(count($rows), 'customer', 'customers') ?>, <?= $again ?> ordered more than once</small></div>
<form class="find">
  <label class="f grow"><span>Search</span><input type="search" name="q" value="<?= h($find) ?>" placeholder="Name, phone, email or city"></label>
  <label class="f"><span>Shop</span><select name="store"><option value="">Both shops</option><?php foreach ($stores as $k => $s): ?><option value="<?= h($k) ?>"<?= $k === $only ? ' selected' : '' ?>><?= h($s['name']) ?></option><?php endforeach ?></select></label>
  <button class="btn dark">Show</button>
</form>
<?php store_errors($res);
if (!$rows): ?><p class="none">Nobody here yet.</p><?php else: ?>
<div class="scroll"><table><thead><tr><th>Shop</th><th>Customer</th><th>Contact</th><th class="n">Orders</th><th class="n">Spent</th><th>Last order</th></tr></thead><tbody>
<?php foreach ($rows as $c): $url = '/orders.php?' . http_build_query(['store' => $c['store'], 'group' => 'all', 'q' => preg_replace('/\D/', '', $c['phone'])]); ?>
  <tr class="click" onclick="if(!event.target.closest('a'))location.href='<?= h($url) ?>'"><td><?= tag($c['store']) ?></td><td><a class="go" href="<?= h($url) ?>"><?= h($c['name']) ?></a><br><small><?= h($c['place']) ?></small></td>
    <td><?= h($c['phone']) ?><?= $c['email'] !== '' ? '<br><small>' . h($c['email']) . '</small>' : '' ?></td><td class="n"><?= (int) $c['orders'] ?></td><td class="n"><b><?= h($c['spent']) ?></b></td><td><small><?= h($c['last']) ?></small></td></tr>
<?php endforeach ?></tbody></table></div>
<?php endif ?>
<p class="small gap" style="margin-top:16px">One line per phone number in each shop. Spent leaves out cancelled<?= isset($stores['phk']) ? ' and returned' : '' ?> orders. Click a customer for their orders.</p>
<?php foot();
