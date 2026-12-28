<?php
/* Stock in both shops, editable. Typing a number saves the difference, so anything sold while the page was open still counts.
   Each shop moves its own stock (stock_move) and writes its own history. */
require __DIR__ . '/../app/boot.php';
$u = need();
$stores = my_stores($u);
$only = isset($stores[get('store')]) ? get('store') : array_key_first($stores);
$show = in_array(get('show'), ['low', 'out', 'off'], true) ? get('show') : '';
$find = mb_substr(get('q'), 0, 60);
$here = '/stock.php?' . http_build_query(array_filter(['store' => $only, 'show' => $show, 'q' => $find]));

if (is_post() && $only) {
    $rows = [];
    foreach (is_array($_POST['r'] ?? null) ? $_POST['r'] : [] as $r) {
        if (!is_array($r) || !isset($r['key'], $r['count'])) continue;
        $c = trim((string) $r['count']); $w = trim((string) ($r['was'] ?? ''));
        if ($c === '' || !ctype_digit($c) || $c === $w) continue;   // only what was changed
        $rows[] = ['key' => (string) $r['key'], 'count' => (int) $c, 'was' => $w === '' ? null : (int) $w];
    }
    if (!$rows) flash('Nothing changed.');
    else {
        $r = tell_store($stores[$only], 'stock', ['rows' => $rows, 'why' => post('why'), 'note' => post('note')]);
        if ($r['ok']) { log_act($u, "Changed stock in {$stores[$only]['name']} (" . count($rows) . ' ' . (count($rows) === 1 ? 'line' : 'lines') . ')'); flash($r['data']['done']); }
        else flash($r['error'], 'bad');
    }
    redirect($here);
}

$res = $only ? ask_stores([$only => $stores[$only]], 'stock')[$only] : ['ok' => false, 'error' => 'No shops'];
$all = $res['ok'] ? $res['data']['items'] : [];
$isLow = fn($i) => $i['qty'] !== null && $i['qty'] > 0 && $i['qty'] <= $i['low_at'];
$items = array_filter($all, fn($i) => ($find === '' || mb_stripos($i['name'] . ' ' . $i['variant'], $find) !== false)
    && match ($show) { 'low' => $isLow($i), 'out' => $i['qty'] === 0, 'off' => $i['qty'] === null, default => true });
$counted = array_filter($all, fn($i) => $i['qty'] !== null);
$tab = fn(string $k, string $label) => '<a href="?' . h(http_build_query(array_filter(['store' => $only, 'q' => $find, 'show' => $k]))) . '"' . ($show === $k ? ' aria-current="page"' : '') . ">$label</a>";
head('Stock', 'stock', $u); ?>
<div class="top"><h1>Stock</h1><?php if ($only) echo open_link($only, $only === 'phk' ? '/admin/inventory.php' : '/admin/stock.php', 'History and SKUs in ' . h($stores[$only]['name']), 'btn small'); ?></div>
<nav class="tabs"><?php foreach ($stores as $k => $s): ?><a href="?store=<?= h($k) ?>"<?= $k === $only ? ' aria-current="page"' : '' ?>><?= h($s['name']) ?></a><?php endforeach ?></nav>
<?php if (!$res['ok']): ?><p class="flash bad"><?= h($res['error']) ?></p><?php else: ?>
<div class="nums big">
  <span><b><?= array_sum(array_column($counted, 'qty')) ?></b>pieces in stock</span>
  <a href="?<?= h(http_build_query(['store' => $only, 'show' => 'low'])) ?>"><b><?= count(array_filter($all, $isLow)) ?></b>running low</a>
  <a href="?<?= h(http_build_query(['store' => $only, 'show' => 'out'])) ?>"><b><?= count(array_filter($all, fn($i) => $i['qty'] === 0)) ?></b>sold out</a>
  <a href="?<?= h(http_build_query(['store' => $only, 'show' => 'off'])) ?>"><b><?= count($all) - count($counted) ?></b>not counted</a>
</div>
<nav class="tabs"><?= $tab('', 'Everything') . $tab('low', 'Running low') . $tab('out', 'Sold out') . $tab('off', 'Not counted') ?></nav>
<form class="find"><input type="hidden" name="store" value="<?= h($only) ?>"><input type="hidden" name="show" value="<?= h($show) ?>">
  <label class="f grow"><span>Search</span><input type="search" name="q" value="<?= h($find) ?>" placeholder="Product, colour, size or SKU"></label><button class="btn dark">Search</button></form>
<?php if (!$items): ?><p class="none">Nothing here.</p><?php else: ?>
<form method="post"><?= csrf_field() ?>
<div class="scroll"><table class="stocks"><thead><tr><th>Product</th><th class="n">Sold in 30 days</th><th class="n">Low at</th><th class="n">In stock</th></tr></thead><tbody>
<?php $n = 0; foreach ($items as $i): $n++; ?>
  <tr class="<?= $i['qty'] === 0 ? 'out' : '' ?>"><td><div class="row" style="flex-wrap:nowrap"><?php if ($i['img'] !== ''): ?><img class="mini" src="<?= h($i['img']) ?>" alt="" loading="lazy"><?php endif ?>
    <div><b><?= h($i['name']) ?></b><?= $i['hidden'] ? ' <small>(not on sale)</small>' : '' ?><?= $i['variant'] !== '' ? '<br><small>' . h($i['variant']) . '</small>' : '' ?></div></div></td>
    <td class="n"><?= (int) $i['sold30'] ?></td><td class="n"><?= (int) $i['low_at'] ?></td>
    <td class="n"><input type="hidden" name="r[<?= $n ?>][key]" value="<?= h($i['key']) ?>"><input type="hidden" name="r[<?= $n ?>][was]" value="<?= $i['qty'] ?? '' ?>">
      <input class="num" name="r[<?= $n ?>][count]" value="<?= $i['qty'] ?? '' ?>" inputmode="numeric" maxlength="6" placeholder="Not counted" aria-label="In stock: <?= h($i['name'] . ' ' . $i['variant']) ?>"<?= $res['data']['can_change'] ? '' : ' disabled' ?>></td></tr>
<?php endforeach ?></tbody></table></div>
<?php if ($res['data']['can_change']): ?>
<div class="savebar">
  <label class="f"><span>Why the numbers changed</span><select name="why"><?php foreach ($res['data']['why'] as $k => $w): ?><option value="<?= h($k) ?>"><?= h($w) ?></option><?php endforeach ?></select></label>
  <label class="f"><span>Note (optional)</span><input name="note" maxlength="120" placeholder="Bill 1043 from the workshop"></label>
  <button class="btn dark">Save stock</button>
</div>
<?php endif ?>
</form>
<p class="small">Type the number you counted. Only the lines you change are saved, by the difference, so a sale made meanwhile still counts.</p>
<?php endif; endif;
foot();
