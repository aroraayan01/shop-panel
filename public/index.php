<?php
/* Today: both shops side by side (numbers, the last 14 days, what is waiting), then every order that needs somebody, from both. */
require __DIR__ . '/../app/boot.php';
$u = need();
$stores = my_stores($u);
$sum = ask_stores($stores, 'summary');
$needs = ask_stores(array_filter($stores, fn($k) => ($sum[$k]['data']['sees']['orders'] ?? false), ARRAY_FILTER_USE_KEY), 'orders', ['group' => 'act', 'limit' => 30]);
$rows = [];
foreach ($needs as $k => $r) if ($r['ok']) foreach ($r['data']['orders'] as $o) $rows[] = $o + ['store' => $k];
usort($rows, fn($a, $b) => $a['at'] <=> $b['at']);   // oldest first: they have waited longest
$hour = (int) date('G');
head('Today', '', $u); ?>
<div class="top"><div><h1><?= $hour < 12 ? 'Good morning' : ($hour < 17 ? 'Good afternoon' : 'Good evening') ?>, <?= h(strtok($u['name'], ' ')) ?></h1><p class="small"><?= date('l j F, g:i a') ?> in India</p></div></div>
<?php if (!$stores): ?><p class="flash warn">Your login has no shops yet. An owner can add them under Team.</p><?php endif ?>
<div class="grid2">
<?php foreach ($stores as $k => $s): $r = $sum[$k]; $d = $r['data'] ?? []; ?>
  <section class="shop" style="--c:<?= h($s['colour']) ?>">
    <div class="shop-head"><h2><?= h($s['name']) ?></h2>
      <?php if ($r['ok']): ?><span class="state <?= $d['open'] ? 'on' : 'off' ?>"><?= $d['open'] ? 'Open' : 'Closed' ?></span><?php endif ?>
      <?= open_link($k, '/admin/', 'Its admin', 'btn small') ?></div>
    <?php if (!$r['ok']): ?><p class="flash bad"><?= h($r['error']) ?></p>
    <?php else: ?>
      <p class="small">You are <?= h($d['me']['name']) ?> there (<?= h($d['me']['level']) ?><?= $d['me']['read_only'] ? ', view only' : '' ?>). Their time: <?= h($d['store']['now']) ?>.</p>
      <div class="nums">
        <?php if (isset($d['orders_today'])): ?><a href="/orders.php?<?= h(http_build_query(['store' => $k, 'group' => 'all', 'from' => date('Y-m-d')])) ?>"><b><?= (int) $d['orders_today'] ?></b>orders today</a><?php endif ?>
        <?php if (isset($d['sales'])): ?><a href="/reports.php?range=today"><b><?= h(implode(' + ', array_column($d['sales'][0][1], 'text')) ?: '0') ?></b>sold today</a><?php endif ?>
        <?php if (isset($d['live'])): ?><a href="/live.php"><b><?= (int) $d['live'] ?></b>on the site now</a><?php endif ?>
        <?php if (isset($d['low'])): ?><a href="/stock.php?<?= h(http_build_query(['store' => $k, 'show' => 'low'])) ?>"><b><?= (int) $d['low'] + (int) $d['out'] ?></b>low or sold out</a><?php endif ?>
      </div>
      <?php if (isset($d['days'])): ?>
        <div class="top" style="margin:0"><h3>Last 14 days</h3><small><?= h(money_text(array_sum(array_column($d['days']['rows'], 'minor')), $d['days']['cur'])) ?>, <?= plural(array_sum(array_column($d['days']['rows'], 'orders')), 'order', 'orders') ?></small></div>
        <?= chart($d['days']['rows'], $d['days']['cur'], $s['colour'], 110) ?>
        <table class="sales"><tbody><?php foreach (array_slice($d['sales'], 1) as [$label, $amounts]): ?><tr><th><?= h($label) ?></th><td><?= h(implode(' + ', array_column($amounts, 'text')) ?: '0') ?></td></tr><?php endforeach ?></tbody></table>
        <p class="small"><?= h($d['sales_note']) ?>.</p>
      <?php endif ?>
      <?php $hot = array_filter($d['todo'], fn($t) => $t['n'] > 0); ?>
      <h3 class="gap" style="margin-top:18px">Waiting for somebody</h3>
      <?php if (!$hot): ?><p class="none">Nothing. All caught up.</p><?php else: ?><ul class="todo"><?php foreach ($hot as $t): ?>
        <li class="<?= $t['hot'] ? 'hot' : '' ?>"><?= open_link($k, $t['path'], '<b>' . (int) $t['n'] . '</b> ' . h($t['label'])) ?></li><?php endforeach ?></ul><?php endif ?>
    <?php endif ?>
  </section>
<?php endforeach ?>
</div>

<?php if ($needs): ?>
<div class="top gap"><div><h2>Orders that need somebody</h2><p class="small">To confirm, to ship and returns asked, from both shops, the one waiting longest first.</p></div><a class="btn small" href="/orders.php">All orders</a></div>
<?php store_errors(array_filter($needs, fn($r) => !$r['ok'])); orders_table($rows); endif;
foot();
