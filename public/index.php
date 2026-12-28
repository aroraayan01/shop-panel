<?php
/* Today: both shops side by side, then every order that needs somebody, from both. */
require __DIR__ . '/../app/boot.php';
$u = need();
$stores = my_stores($u);
$sum = ask_stores($stores, 'summary');
$needs = ask_stores(array_filter($stores, fn($k) => ($sum[$k]['data']['sees']['orders'] ?? false), ARRAY_FILTER_USE_KEY), 'orders', ['group' => 'act', 'limit' => 20]);
$rows = [];
foreach ($needs as $k => $r) if ($r['ok']) foreach ($r['data']['orders'] as $o) $rows[] = $o + ['store' => $k];
usort($rows, fn($a, $b) => $b['at'] <=> $a['at']);

head('Today', '', $u); ?>
<h1>Today</h1>
<?php if (!$stores): ?><p class="flash warn">Your login has no shops yet. An owner can add them under Team.</p><?php endif ?>
<div class="shops">
<?php foreach ($stores as $k => $s): $r = $sum[$k]; $d = $r['data'] ?? []; ?>
  <section class="shop" style="--c:<?= h($s['colour']) ?>">
    <div class="shop-head"><h2><?= h($s['name']) ?></h2>
      <?php if ($r['ok']): ?><span class="state <?= $d['open'] ? 'on' : 'off' ?>"><?= $d['open'] ? 'Open' : 'Closed' ?></span><?php endif ?>
      <?= open_link($k, '/admin/', 'Open its admin', 'btn') ?></div>
    <?php if (!$r['ok']): ?><p class="flash bad"><?= h($r['error']) ?></p>
    <?php else: ?>
      <p class="small">Signed in there as <?= h($d['me']['name']) ?> (<?= h($d['me']['level']) ?><?= $d['me']['read_only'] ? ', view only' : '' ?>). Their time: <?= h($d['store']['now']) ?>.</p>
      <div class="nums">
        <?php if (isset($d['orders_today'])): ?><a href="/orders.php?<?= h(http_build_query(['store' => $k, 'group' => 'all'])) ?>"><b><?= (int) $d['orders_today'] ?></b>orders today</a><?php endif ?>
        <?php if (isset($d['live'])): ?><a href="/live.php"><b><?= (int) $d['live'] ?></b>on the site now</a><?php endif ?>
        <?php if (isset($d['low'])): ?><a href="/stock.php"><b><?= (int) $d['low'] ?></b>running low</a><a href="/stock.php"><b><?= (int) $d['out'] ?></b>sold out</a><?php endif ?>
      </div>
      <?php if (isset($d['sales'])): ?><table class="plain"><tbody><?php foreach ($d['sales'] as [$label, $amounts]): ?>
        <tr><th><?= h($label) ?></th><td class="n"><?= h(implode(' + ', array_column($amounts, 'text')) ?: '0') ?></td></tr><?php endforeach ?></tbody></table>
        <p class="small"><?= h($d['sales_note']) ?>.</p><?php endif ?>
      <?php $hot = array_filter($d['todo'], fn($t) => $t['n'] > 0); ?>
      <?php if (!$hot): ?><p class="none">Nothing waiting.</p><?php else: ?><ul class="todo"><?php foreach ($hot as $t): ?>
        <li class="<?= $t['hot'] ? 'hot' : '' ?>"><?= open_link($k, $t['path'], '<b>' . (int) $t['n'] . '</b> ' . h($t['label'])) ?></li><?php endforeach ?></ul><?php endif ?>
    <?php endif ?>
  </section>
<?php endforeach ?>
</div>

<?php if ($needs): ?>
<div class="top gap"><h2>Orders that need somebody</h2><a href="/orders.php">All orders</a></div>
<?php store_errors(array_filter($needs, fn($r) => !$r['ok'])); orders_table($rows); endif;
foot();
