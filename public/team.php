<?php
/* Owners only: who can sign in to the panel, and which shops each person sees.
   The panel opens each shop as that person's own login there (same email unless another is written),
   so what they can do inside a shop is still decided by that shop's Team page. */
require __DIR__ . '/../app/boot.php';
$u = need(true);
$all = cfg('stores');
// the shops ticked on the form, with the email to use in each
$picked = function () use ($all): string {
    $out = [];
    foreach ($all as $k => $s) if (post("in_$k") === '1') {
        $e = strtolower(post("as_$k"));
        $out[$k] = filter_var($e, FILTER_VALIDATE_EMAIL) ? $e : '';
    }
    return json_encode((object) $out);
};
$owners = fn(int $besides = 0) => (int) qv('SELECT COUNT(*) FROM users WHERE owner = 1 AND disabled = 0 AND id <> ?', [$besides]);

if (is_post()) {
    $id = (int) post('id'); $p = $id ? q1('SELECT * FROM users WHERE id = ?', [$id]) : null;
    $do = post('do');
    if ($do === 'add') {
        $email = strtolower(post('email')); $name = mb_substr(post('name'), 0, 60);
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $name === '') flash('Write a name and a real email.', 'bad');
        elseif (qv('SELECT 1 FROM users WHERE email = ?', [$email])) flash('That email already has a login.', 'bad');
        else {
            $pass = new_password();
            q('INSERT INTO users (email, name, hash, owner, stores) VALUES (?, ?, ?, ?, ?)', [$email, $name, password_hash($pass, PASSWORD_DEFAULT), post('owner') === '1' ? 1 : 0, $picked()]);
            log_act($u, "Added $name ($email)" . (post('owner') === '1' ? ' as an owner' : ''));
            $_SESSION['new_pass'] = [$email, $pass];
        }
    } elseif ($p && $do === 'save') {
        $owner = post('owner') === '1' ? 1 : 0;
        if ((int) $p['id'] === (int) $u['id'] && !$owner) flash('You cannot take away your own owner tick. Ask another owner.', 'bad');
        else { q('UPDATE users SET owner = ?, stores = ? WHERE id = ?', [$owner, $picked(), $p['id']]); log_act($u, "Changed what {$p['name']} can open"); flash('Saved.'); }
    } elseif ($p && $do === 'password') {
        $pass = new_password();
        q('UPDATE users SET hash = ? WHERE id = ?', [password_hash($pass, PASSWORD_DEFAULT), $p['id']]);
        log_act($u, "Gave {$p['name']} a new password");
        $_SESSION['new_pass'] = [$p['email'], $pass];
        if ((int) $p['id'] === (int) $u['id']) sign_in(q1('SELECT * FROM users WHERE id = ?', [$p['id']]));
    } elseif ($p && $do === 'switch') {
        if ((int) $p['id'] === (int) $u['id']) flash('You cannot switch off your own login.', 'bad');
        elseif (!$p['disabled'] && $p['owner'] && !$owners((int) $p['id'])) flash('The panel needs at least one owner who can sign in.', 'bad');
        else { q('UPDATE users SET disabled = 1 - disabled WHERE id = ?', [$p['id']]); log_act($u, ($p['disabled'] ? 'Switched on ' : 'Switched off ') . $p['name']); flash($p['disabled'] ? "{$p['name']} can sign in again." : "{$p['name']} is signed out and cannot sign in."); }
    }
    redirect('/team.php');
}
$people = q('SELECT * FROM users ORDER BY disabled, owner DESC, name')->fetchAll();
$new = $_SESSION['new_pass'] ?? null; unset($_SESSION['new_pass']);
$shopBoxes = function (array $mine, string $defaultEmail) use ($all): string {
    $o = '';
    foreach ($all as $k => $s) {
        $on = array_key_exists($k, $mine);
        $o .= '<div class="shoprow"><label class="check"><input type="checkbox" name="in_' . h($k) . '" value="1"' . ($on ? ' checked' : '') . '> ' . tag($k) . ' ' . h($s['name']) . '</label>'
            . '<input type="email" name="as_' . h($k) . '" value="' . h($mine[$k] ?? '') . '" placeholder="Their login there: ' . h($defaultEmail ?: 'same email') . '" aria-label="Their login email on ' . h($s['name']) . '"></div>';
    }
    return $o;
};
head('Team', 'team', $u); ?>
<h1>Team</h1>
<?php if ($new): ?><div class="flash ok" role="status">The password for <b><?= h($new[0]) ?></b> is <code class="pass"><?= h($new[1]) ?></code><br>Copy it now and send it to them yourself; it is not shown again. They can change it under their name.</div><?php endif ?>
<p class="small">Each person sees only the shops ticked here. Inside a shop they act as their own login there, so they need one in that shop's Team page too, with the email written here (or the same email as their panel login).</p>
<div class="scroll"><table><thead><tr><th>Person</th><th>Shops</th><th>Last sign-in</th><th></th></tr></thead><tbody>
<?php foreach ($people as $p): $mine = json_decode($p['stores'], true) ?: []; ?>
  <tr class="<?= $p['disabled'] ? 'dim' : '' ?>"><td><b><?= h($p['name']) ?></b><?= $p['owner'] ? ' <span class="pill act">Owner</span>' : '' ?><?= $p['disabled'] ? ' <span class="pill off">Switched off</span>' : '' ?><br><small><?= h($p['email']) ?></small></td>
    <td><?php foreach ($mine as $k => $e) echo tag($k), $e !== '' ? ' <small>as ' . h($e) . '</small>' : '', ' '; ?><?= $mine ? '' : '<small>None</small>' ?></td>
    <td><small><?= $p['last_login'] ? when($p['last_login']) : 'Never' ?></small></td>
    <td><details><summary>Change</summary><form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><input type="hidden" name="do" value="save">
      <?= $shopBoxes($mine, $p['email']) ?>
      <label class="check"><input type="checkbox" name="owner" value="1"<?= $p['owner'] ? ' checked' : '' ?>> Owner: can open Team and Activity here</label>
      <button class="btn dark">Save</button></form>
      <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $p['id'] ?>"><button class="link" name="do" value="password" onclick="return confirm('Make a new password for <?= h($p['name']) ?>? The old one stops working.')">New password</button>
      <?php if ((int) $p['id'] !== (int) $u['id']): ?> &middot; <button class="link" name="do" value="switch"><?= $p['disabled'] ? 'Switch on' : 'Switch off' ?></button><?php endif ?></form></details></td></tr>
<?php endforeach ?></tbody></table></div>

<h2 class="gap">Add somebody</h2>
<form method="post" class="card narrow"><?= csrf_field() ?><input type="hidden" name="do" value="add">
  <label class="f"><span>Name</span><input name="name" maxlength="60" required></label>
  <label class="f"><span>Email</span><input type="email" name="email" required></label>
  <p class="small">Shops they can see, and their login email in each if it is not the same:</p>
  <?= $shopBoxes([], '') ?>
  <label class="check"><input type="checkbox" name="owner" value="1"> Owner: can open Team and Activity here</label>
  <button class="btn dark">Add and make a password</button>
</form>
<?php foot();
