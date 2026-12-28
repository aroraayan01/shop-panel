<?php
/* One order, from either shop: what was bought, who it goes to, what happened so far, and the next step.
   Moving it is done by the shop itself (its own order_move / order_save), so its emails and stock rules apply. ?store=&ref= */
require __DIR__ . '/../app/boot.php';
$u = need();
$stores = my_stores($u);
$k = get('store'); $s = $stores[$k] ?? null; $ref = mb_substr(get('ref'), 0, 40);
if (!$s || $ref === '') { flash('That order was not found.', 'bad'); redirect('/orders.php'); }
$here = order_url($k, $ref);

if (is_post()) {
    $do = post('do');
    $keep = ['ref' => $ref, 'was' => post('was')];
    if ($do === 'move') $r = tell_store($s, 'move', $keep + ['to' => post('to'), 'courier' => post('courier'), 'tracking' => post('tracking'), 'track_url' => post('track_url'), 'eta' => post('eta'),
        'why' => post('why'), 'restock' => post('restock'), 'email' => post('email')]);
    elseif ($do === 'note') $r = tell_store($s, 'note', $keep + ['note' => post('note')]);
    else redirect($here);
    if ($r['ok']) { log_act($u, ($do === 'note' ? 'Changed the private note on ' : 'Moved ') . "$ref ({$s['name']})" . ($do === 'move' ? ' to ' . post('to') : '')); flash($r['data']['done']); }
    else flash($r['error'], 'bad');
    redirect($here);
}

$res = ask_stores([$k => $s], 'order', ['ref' => $ref])[$k];
if (!$res['ok']) { head('Order ' . $ref, 'orders', $u); echo '<h1>', h($ref), '</h1><p class="flash bad">', h($res['error']), '</p><p><a class="btn" href="/orders.php">Back to orders</a></p>'; foot(); exit; }
$o = $res['data']['order'];
$field = fn(string $label, string $name, string $value = '', string $attrs = '', string $hint = '') => '<label class="f"><span>' . $label . '</span><input name="' . $name . '" value="' . h($value) . '" ' . $attrs . '>' . ($hint !== '' ? '<small>' . $hint . '</small>' : '') . '</label>';
head('Order ' . $o['ref'], 'orders', $u); ?>
<p class="noprint"><a class="link" href="/orders.php">All orders</a></p>
<div class="top" style="margin-top:8px">
  <div><div class="order-head"><span style="--c:<?= h($s['colour']) ?>"><?= tag($k) ?></span><h1><?= h($o['ref']) ?></h1><span class="pill <?= h($o['tone']) ?>"><?= h($o['label']) ?></span><?= $o['test'] ? '<span class="pill test">Test</span>' : '' ?></div>
    <p class="small"><?= h($s['name']) ?> · <?= h($o['where']) ?> · placed <?= h($o['when']) ?> (their time) · <?= h($o['payment']) ?></p></div>
  <div class="row noprint"><?php foreach ($o['links'] as [$label, $path]) echo open_link($k, $path, h($label), 'btn small'); ?></div>
</div>
<?php foreach ($o['notices'] as [$type, $text]): ?><p class="flash <?= h($type) ?>"><?= h($text) ?></p><?php endforeach ?>
<div class="cols">
  <section>
    <div class="card"><h2>What they bought</h2>
      <div class="items"><?php foreach ($o['items'] as $i): ?>
        <div class="item"><?php if ($i['img'] !== ''): ?><img class="mini" src="<?= h($i['img']) ?>" alt="" loading="lazy"><?php else: ?><span class="mini"></span><?php endif ?>
          <div><b><?= h($i['name']) ?></b><?= $i['detail'] !== '' ? '<br><small>' . h($i['detail']) . '</small>' : '' ?></div>
          <span><?= (int) $i['qty'] ?> × <?= h($i['each']) ?></span><span class="n"><?= h($i['total']) ?></span></div><?php endforeach ?></div>
      <table class="totals"><tbody><?php foreach ($o['totals'] as $t): ?><tr class="<?= !empty($t[2]) ? 'sum' : '' ?>"><td><?= h($t[0]) ?></td><td><?= h($t[1]) ?></td></tr><?php endforeach ?></tbody></table>
    </div>
    <div class="card who-card"><h2>Who it goes to</h2>
      <p><b><?= h($o['customer']['name']) ?></b><br><?= implode('<br>', array_map('h', $o['customer']['address'])) ?></p>
      <p><?= h($o['customer']['phone']) ?><?= $o['customer']['email'] !== '' ? ' · ' . h($o['customer']['email']) : '' ?></p>
      <?php if (($o['customer']['bought_by'] ?? '') !== ''): ?><p><small>Bought by</small> <?= h($o['customer']['bought_by']) ?><?= $o['customer']['gift_note'] !== '' ? '<br><small>Card says:</small> ' . h($o['customer']['gift_note']) : '' ?></p><?php endif ?>
      <div class="row noprint"><a class="btn small" href="tel:<?= h($o['customer']['tel']) ?>">Call</a><a class="btn small" href="<?= h($o['customer']['whatsapp']) ?>" target="_blank" rel="noopener">WhatsApp</a>
        <?= $o['customer']['email'] !== '' ? '<a class="btn small" href="mailto:' . h($o['customer']['email']) . '">Email</a>' : '' ?>
        <?php if ($o['customer']['past']): ?><a class="link" href="/orders.php?<?= h(http_build_query(['store' => $k, 'group' => 'all', 'q' => preg_replace('/\D/', '', $o['customer']['phone'])])) ?>"><?= plural($o['customer']['past'], 'earlier order', 'earlier orders') ?></a><?php else: ?><small>First order from this number</small><?php endif ?></div>
      <?php if ($o['shipping']): ?><p class="gap" style="margin-top:14px"><small>Shipping</small><br><?= implode(' · ', array_map('h', $o['shipping'])) ?></p><?php endif ?>
    </div>
    <div class="card"><h2>What happened</h2>
      <?php if (!$o['events']): ?><p class="none">Nothing yet.</p><?php else: ?><ul class="timeline"><?php foreach ($o['events'] as $e): ?>
        <li><small><?= h($e['when']) ?></small><div><b><?= h($e['label']) ?></b><?= $e['note'] !== '' ? h($e['note']) . '<br>' : '' ?><?= $e['by'] !== '' ? '<small>' . h($e['by']) . '</small>' : '' ?></div></li><?php endforeach ?></ul><?php endif ?>
    </div>
  </section>
  <aside class="noprint">
    <div class="card"><h2>Next step</h2>
      <?php $fwd = array_filter($o['moves'], fn($m) => $m['kind'] !== 'back'); $back = array_filter($o['moves'], fn($m) => $m['kind'] === 'back');
      if (!$o['moves']): ?><p class="none"><?= $res['data']['me']['read_only'] ? 'Your login there is view only.' : 'Nothing more to do here. This order is closed.' ?></p><?php endif ?>
      <div class="steps">
      <?php foreach ($fwd as $m): $f = $m['fields']; ?>
        <form method="post" class="step" <?= $m['confirm'] !== '' ? 'onsubmit="return confirm(' . h(json_encode($m['confirm'])) . ')"' : '' ?>><?= csrf_field() ?>
          <input type="hidden" name="do" value="move"><input type="hidden" name="to" value="<?= h($m['to']) ?>"><input type="hidden" name="was" value="<?= h($o['status']) ?>">
          <?php if (array_key_exists('courier', $f)) echo $field('Courier', 'courier', (string) $f['courier'], 'maxlength="60" placeholder="' . ($k === 'phk' ? 'Delhivery' : 'Australia Post') . '"'), $field('Tracking number', 'tracking', (string) $f['tracking'], 'maxlength="60"', 'The customer sees this.');
          if (array_key_exists('eta', $f)) echo $field('Should arrive by', 'eta', (string) $f['eta'], 'type="date" min="' . date('Y-m-d') . '"');
          if (array_key_exists('track_url', $f)) echo '<details><summary>Tracking link</summary>', $field('Link', 'track_url', (string) $f['track_url'], 'type="url" maxlength="400" placeholder="https://"'), '</details>';
          if (array_key_exists('restock', $f)) echo '<label class="check"><input type="checkbox" name="restock" value="1"', $f['restock'] ? ' checked' : '', '> Put it back in stock</label>';
          if (array_key_exists('why', $f)) echo '<label class="f"><span>', !empty($f['why_needed']) ? 'Why (the customer sees this)' : 'Why (optional)', '</span><input name="why" maxlength="200"', !empty($f['why_needed']) ? ' required' : '', '></label>';
          if ($k !== 'phk' && $m['to'] !== 'cancelled' && !array_key_exists('why', $f)) echo '<details><summary>Message for the customer</summary><label class="f"><input name="why" maxlength="500" placeholder="Optional"><small>', h($o['message_hint']), '</small></label></details>';
          if ($o['can_email']) echo '<label class="check"><input type="checkbox" name="email" value="1" checked> Email the customer</label>'; ?>
          <button class="btn <?= $m['kind'] === 'main' ? 'dark' : ($m['kind'] === 'danger' ? 'danger' : '') ?> wide"><?= h($m['label']) ?></button>
        </form>
      <?php endforeach ?>
      </div>
      <?php foreach ($back as $m): ?><form method="post" class="links"><?= csrf_field() ?><input type="hidden" name="do" value="move"><input type="hidden" name="to" value="<?= h($m['to']) ?>"><input type="hidden" name="was" value="<?= h($o['status']) ?>"><button class="link">Made a mistake? <?= h($m['label']) ?></button></form><?php endforeach ?>
    </div>
    <form method="post" class="card stack"><?= csrf_field() ?><input type="hidden" name="do" value="note">
      <label class="f"><span>Private note</span><textarea name="note" rows="3" maxlength="2000"><?= h($o['note']) ?></textarea><small>Only the team sees it, here and in <?= h($s['name']) ?>'s admin.</small></label>
      <button class="btn">Save note</button></form>
  </aside>
</div>
<?php foot();
