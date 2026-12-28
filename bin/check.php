<?php
/* Can the panel reach both shops, with the right key, as each login's email there? Run it as the panel's account:
   php bin/check.php        (prints one line per login and shop, and exits 1 if anything failed) */
if (PHP_SAPI !== 'cli') exit;
require __DIR__ . '/../app/boot.php';
$bad = 0;
$users = q('SELECT * FROM users WHERE disabled = 0 ORDER BY id')->fetchAll();
if (!$users) { echo "No panel logins yet: make one with bin/add-owner.php\n"; exit(1); }
foreach ($users as $u) {
    foreach (ask_stores(my_stores($u), 'summary') as $k => $r) {
        if ($r['ok']) echo 'ok    ', $u['email'], ' -> ', cfg('stores')[$k]['name'], ' as ', $r['data']['me']['name'], ' (', $r['data']['me']['level'], '), shop ', $r['data']['open'] ? 'open' : 'closed', "\n";
        else { $bad++; echo 'FAIL  ', $u['email'], ' -> ', $r['error'], "\n"; }
    }
}
exit($bad ? 1 : 0);
