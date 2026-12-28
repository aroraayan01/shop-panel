<?php
require __DIR__ . '/../app/boot.php';
if (me()) redirect('/');
$error = ''; $email = strtolower(post('email'));
if (is_post()) {
    csrf_check();
    if (too_many(8, 15)) $error = 'Too many tries. Wait 15 minutes.';
    else {
        $u = q1('SELECT * FROM users WHERE email = ? AND disabled = 0', [$email]);
        // an unknown email does the same slow work, so timing gives nothing away
        $ok = $u ? password_verify((string) ($_POST['password'] ?? ''), $u['hash']) : password_hash('x', PASSWORD_DEFAULT) === '';
        if ($u && $ok) { sign_in($u); q("UPDATE users SET last_login = datetime('now') WHERE id = ?", [$u['id']]); log_act($u, 'Signed in'); redirect('/'); }
        q('INSERT INTO attempts (ip) VALUES (?)', [ip()]);
        if ($u) log_act($u, 'Wrong password at sign-in');
        $error = 'That email and password do not match.';
    }
}
csrf(); head('Sign in'); ?>
<form method="post" class="card gate">
  <h1>Shop panel</h1>
  <p class="none">Xomexo and Pagal Hai Kya in one place.</p>
  <?= csrf_field() ?>
  <label class="f"><span>Email</span><input type="email" name="email" value="<?= h($email) ?>" autocomplete="username" required autofocus></label>
  <label class="f"><span>Password</span><input type="password" name="password" autocomplete="current-password" required></label>
  <?php if ($error): ?><p class="flash bad" role="alert"><?= h($error) ?></p><?php endif ?>
  <button class="btn dark">Sign in</button>
</form>
<?php foot();
