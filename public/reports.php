<?php
/* Sales in both shops for the same dates, side by side: totals, a bar for each day, best sellers, where orders came from. */
require __DIR__ . '/../app/boot.php';
$u = need();
$stores = my_stores($u);
$ranges = ['today' => ['Today', 'today', 'today'], 'week' => ['Last 7 days', '-6 days', 'today'], '30' => ['Last 30 days', '-29 days', 'today'], 'month' => ['This month', 'first day of this month', 'today'],
    'last' => ['Last month', 'first day of last month', 'last day of last month'], '90' => ['Last 90 days', '-89 days', 'today']];
$day = fn(string $s) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $s) ? $s : '';
$range = isset($ranges[get('range')]) ? get('range') : ($day(get('from')) ? '' : '30');
[$from, $to] = $range !== '' ? [date('Y-m-d', strtotime($ranges[$range][1])), date('Y-m-d', strtotime($ranges[$range][2]))] : [$day(get('from')), $day(get('to')) ?: date('Y-m-d')];
if ($to < $from) [$from, $to] = [$to, $from];
$res = ask_stores($stores, 'report', ['from' => $from, 'to' => $to]);
head('Reports', 'reports', $u); ?>
<div class="top"><div><h1>Reports</h1><p class="small"><?= date('j M Y', strtotime($from)) ?><?= $from !== $to ? ' to ' . date('j M Y', strtotime($to)) : '' ?>, each shop in its own days and money.</p></div></div>
<nav class="tabs"><?php foreach ($ranges as $k => [$label]): ?><a href="?range=<?= $k ?>"<?= (string) $k === $range ? ' aria-current="page"' : '' ?>><?= $label ?></a><?php endforeach ?></nav>
<form class="find"><label class="f"><span>From</span><input type="date" name="from" value="<?= h($from) ?>"></label><label class="f"><span>To</span><input type="date" name="to" value="<?= h($to) ?>"></label><button class="btn dark">Show</button></form>
<div class="grid2">
<?php foreach ($stores as $k => $s): $r = $res[$k]; ?>
  <section class="shop" style="--c:<?= h($s['colour']) ?>">
    <div class="shop-head"><h2><?= h($s['name']) ?></h2><?php if ($r['ok']) echo open_link($k, $r['data']['path'], 'Full report there', 'btn small'); ?></div>
    <?php if (!$r['ok']): ?><p class="flash bad"><?= h($r['error']) ?></p><?php else: $d = $r['data']; $t = $d['totals'][0] ?? null; ?>
      <div class="nums">
        <span><b><?= $t ? h($t['sales']['text']) : '0' ?></b>sales</span>
        <span><b><?= $t ? (int) $t['orders'] : 0 ?></b>orders</span>
        <span><b><?= $t ? h($t['average']['text']) : '-' ?></b>average order</span>
        <span><b><?= (int) $d['pieces'] ?></b>pieces sold</span>
      </div>
      <?php foreach (array_slice($d['totals'], 1) as $x): ?><p class="small">Also <?= h($x['sales']['text']) ?> from <?= plural($x['orders'], 'order', 'orders') ?> in <?= h($x['sales']['cur']) ?>.</p><?php endforeach ?>
      <?= count($d['days']['rows']) > 1 ? chart($d['days']['rows'], $d['days']['cur'], $s['colour']) : '' ?>
      <p class="small"><?= h($d['note']) ?> <?= plural((int) $d['cancelled'], 'order was', 'orders were') ?> cancelled<?= $k === 'phk' ? ' or returned' : '' ?> in these dates.</p>
      <h3 class="gap" style="margin-top:18px">Best sellers</h3>
      <?php if (!$d['top']): ?><p class="none">Nothing sold in these dates.</p><?php else: ?><table class="sales"><tbody><?php foreach ($d['top'] as $i => $p): ?>
        <tr><th><?= $i + 1 ?>. <?= h($p['name']) ?></th><td><?= (int) $p['pieces'] ?> sold <small>· <?= h($p['sales']) ?></small></td></tr><?php endforeach ?></tbody></table><?php endif ?>
      <?php if ($d['places']): ?><h3 class="gap" style="margin-top:18px">Where orders came from</h3><table class="sales"><tbody><?php foreach ($d['places'] as $p): ?>
        <tr><th><?= h($p['name']) ?></th><td><?= plural($p['orders'], 'order', 'orders') ?></td></tr><?php endforeach ?></tbody></table><?php endif ?>
    <?php endif ?>
  </section>
<?php endforeach ?>
</div>
<?php foot();
