<?php
/* Makes an owner login for the panel, or gives an existing one a new password, and prints the password.
   php bin/add-owner.php email "Name" [xomexo=admin@xomexo.com] [phk=someone@example.com]
   Each shop=email gives them that shop, opened as that login there; just "xomexo" uses the same email. No shops named: all of them. */
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../app/boot.php';
[$email, $name] = [strtolower($argv[1] ?? ''), $argv[2] ?? ''];
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $name === '') { fwrite(STDERR, "Usage: php bin/add-owner.php email \"Name\" [xomexo=email] [phk=email]\n"); exit(1); }
$stores = [];
foreach (array_slice($argv, 3) as $a) {
    [$k, $e] = array_pad(explode('=', $a, 2), 2, '');
    if (!isset(cfg('stores')[$k])) { fwrite(STDERR, "No shop called $k in app/config.php\n"); exit(1); }
    $stores[$k] = strtolower($e);
}
if (!$stores) foreach (cfg('stores') as $k => $_) $stores[$k] = '';
$pass = new_password();
if ($u = q1('SELECT * FROM users WHERE email = ?', [$email])) {
    q('UPDATE users SET name = ?, hash = ?, owner = 1, disabled = 0, stores = ? WHERE id = ?', [$name, password_hash($pass, PASSWORD_DEFAULT), json_encode((object) $stores), $u['id']]);
    log_act(null, "New password for $email from the command line");
} else {
    q('INSERT INTO users (email, name, hash, owner, stores) VALUES (?, ?, ?, 1, ?)', [$email, $name, password_hash($pass, PASSWORD_DEFAULT), json_encode((object) $stores)]);
    log_act(null, "Owner $email added from the command line");
}
echo "Panel login: $email\nPassword:    $pass\n";
foreach ($stores as $k => $e) echo cfg('stores')[$k]['name'], ': opens as ', $e ?: $email, "\n";
