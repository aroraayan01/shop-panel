<?php
/* Owners only: sign-ins, team changes and every shop admin opened from the panel. What was done inside a shop is in that shop's own activity log. */
require __DIR__ . '/../app/boot.php';
$u = need(true);
$who = (int) get('who'); $page = max(1, (int) get('page', '1')); $per = 100;
$rows = q('SELECT * FROM activity' . ($who ? ' WHERE user_id = ?' : '') . ' ORDER BY id DESC LIMIT ' . ($per + 1) . ' OFFSET ' . (($page - 1) * $per), $who ? [$who] : [])->fetchAll();
$more = count($rows) > $per; $rows = array_slice($rows, 0, $per);
$people = q('SELECT id, name FROM users ORDER BY name')->fetchAll(PDO::FETCH_KEY_PAIR);
head('Activity', 'activity', $u); ?>
<h1>Activity</h1>
<p class="small">What happened in the panel. What somebody then did inside a shop is in that shop's own activity log, under their login there.</p>
<form class="find"><select name="who" aria-label="Person"><option value="">Everybody</option><?php foreach ($people as $id => $n): ?><option value="<?= (int) $id ?>"<?= $id === $who ? ' selected' : '' ?>><?= h($n) ?></option><?php endforeach ?></select><button class="btn">Show</button></form>
<?php if (!$rows): ?><p class="none">Nothing yet.</p><?php else: ?>
<div class="scroll"><table><thead><tr><th>When</th><th>Who</th><th>What</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr><td><small><?= when($r['at']) ?></small></td><td><?= h($r['who']) ?><br><small><?= h($r['ip']) ?></small></td><td><?= h($r['what']) ?></td></tr><?php endforeach ?>
</tbody></table></div>
<p class="links"><?= $page > 1 ? '<a href="?' . h(http_build_query(array_filter(['who' => $who ?: '', 'page' => $page - 1]))) . '">Newer</a>' : '' ?> <?= $more ? '<a href="?' . h(http_build_query(array_filter(['who' => $who ?: '', 'page' => $page + 1]))) . '">Older</a>' : '' ?></p>
<?php endif;
foot();
