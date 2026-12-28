<?php
/* Your own login: name and password. Changing the password signs you out everywhere else. */
require __DIR__ . '/../app/boot.php';
$u = need();
if (is_post()) {
    $name = mb_substr(post('name'), 0, 60); $new = (string) ($_POST['new'] ?? '');
    if (!password_verify((string) ($_POST['current'] ?? ''), $u['hash'])) flash('Your current password is not right. Nothing changed.', 'bad');
    elseif ($name === '') flash('Write your name.', 'bad');
    elseif ($new !== '' && mb_strlen($new) < 10) flash('The new password needs at least 10 characters.', 'bad');
    else {
        q('UPDATE users SET name = ? WHERE id = ?', [$name, $u['id']]);
        if ($new !== '') { q('UPDATE users SET hash = ? WHERE id = ?', [password_hash($new, PASSWORD_DEFAULT), $u['id']]); sign_in(q1('SELECT * FROM users WHERE id = ?', [$u['id']])); log_act($u, 'Changed their password'); }
        flash($new !== '' ? 'Saved. Your other sign-ins were signed out.' : 'Saved.');
    }
    redirect('/account.php');
}
$stores = my_stores($u);
head('Your login', 'account', $u); ?>
<h1>Your login</h1>
<form method="post" class="card narrow"><?= csrf_field() ?>
  <label class="f"><span>Name</span><input name="name" value="<?= h($u['name']) ?>" maxlength="60" required></label>
  <label class="f"><span>Email</span><input value="<?= h($u['email']) ?>" disabled></label>
  <label class="f"><span>New password</span><input type="password" name="new" autocomplete="new-password" minlength="10"><small>Leave empty to keep the one you have.</small></label>
  <label class="f"><span>Current password</span><input type="password" name="current" autocomplete="current-password" required></label>
  <button class="btn dark">Save</button>
</form>
<h2 class="gap">Your shops</h2>
<?php if (!$stores): ?><p class="none">None yet. An owner can add them under Team.</p><?php else: ?><ul class="list"><?php foreach ($stores as $k => $s): ?>
  <li><?= tag($k) ?> <?= h($s['name']) ?>: opens as <b><?= h($s['as']) ?></b> there. What you can see and change is that login's, set under Team in <?= h($s['name']) ?>.</li><?php endforeach ?></ul><?php endif;
foot();
