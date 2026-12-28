<?php
/* Orders from both shops in one list. Filters go to each shop; the lists are put together here, newest first. */
require __DIR__ . '/../app/boot.php';
$u = need();
$stores = my_stores($u);
const GROUPS = ['act' => 'Needs somebody', 'wait' => 'Waiting for the customer', 'way' => 'On the way', 'done' => 'Finished', 'all' => 'All'];
$group = isset(GROUPS[get('group')]) ? get('group') : 'act';
$only = isset($stores[get('store')]) ? get('store') : '';
$find = mb_substr(get('q'), 0, 60); $tests = get('tests') === '1';
$day = fn(string $s) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) ? $s : '';
$from = $day(get('from')); $to = $day(get('to'));
$limit = max(50, min(300, (int) get('limit', '100')));
$ask = $only ? [$only => $stores[$only]] : $stores;
$res = ask_stores($ask, 'orders', array_filter(['group' => $group === 'all' ? '' : $group, 'q' => $find, 'tests' => $tests ? '1' : '', 'from' => $from, 'to' => $to, 'limit' => $limit]));
$rows = []; $more = false;
foreach ($res as $k => $r) if ($r['ok']) { foreach ($r['data']['orders'] as $o) $rows[] = $o + ['store' => $k]; $more = $more || $r['data']['more']; }
usort($rows, fn($a, $b) => $b['at'] <=> $a['at']);
$link = fn(array $change) => '?' . h(http_build_query(array_filter(array_merge(['group' => $group, 'store' => $only, 'q' => $find, 'tests' => $tests ? '1' : '', 'from' => $from, 'to' => $to], $change))));
$money = [];
foreach ($rows as $o) $money[$o['total']['cur']] = ($money[$o['total']['cur']] ?? 0) + $o['total']['minor'];

head('Orders', 'orders', $u); ?>
<div class="top"><h1>Orders</h1><small><?= plural(count($rows), 'order', 'orders') ?><?= $money ? ', ' . h(implode(' + ', array_map(fn($c, $m) => money_text($m, $c), array_keys($money), $money))) : '' ?></small></div>
<nav class="tabs"><?php foreach (GROUPS as $k => $label): ?><a href="<?= $link(['group' => $k]) ?>"<?= $k === $group ? ' aria-current="page"' : '' ?>><?= $label ?></a><?php endforeach ?></nav>
<form class="find">
  <input type="hidden" name="group" value="<?= h($group) ?>">
  <label class="f grow"><span>Search</span><input type="search" name="q" value="<?= h($find) ?>" placeholder="Order number, name, phone, city or postcode"></label>
  <label class="f"><span>Shop</span><select name="store"><option value="">Both shops</option><?php foreach ($stores as $k => $s): ?><option value="<?= h($k) ?>"<?= $k === $only ? ' selected' : '' ?>><?= h($s['name']) ?></option><?php endforeach ?></select></label>
  <label class="f"><span>From</span><input type="date" name="from" value="<?= h($from) ?>"></label>
  <label class="f"><span>To</span><input type="date" name="to" value="<?= h($to) ?>"></label>
  <label class="check"><input type="checkbox" name="tests" value="1"<?= $tests ? ' checked' : '' ?>> Test orders too</label>
  <button class="btn dark">Show</button>
</form>
<?php store_errors($res); orders_table($rows);
if ($more): ?><p class="links"><a class="btn" href="<?= $link(['limit' => min(300, $limit + 100)]) ?>">Show more</a> <small>Showing the newest <?= $limit ?> from each shop.</small></p><?php endif ?>
<p class="small gap" style="margin-top:16px">Times are India time. Open an order to confirm, ship or cancel it here; each shop sends its own emails.</p>
<?php foot();
