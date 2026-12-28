<?php
/* End-to-end checks against running shops and a running panel (see README, "Testing").
   PANEL_CONFIG=... php test/run.php <panel base url> <owner email> <owner password> */
require __DIR__ . '/../app/boot.php';
[$_, $panel, $email, $pass] = $argv + [null, 'http://127.0.0.1:8150', '', ''];
$ok = 0; $bad = 0;
function check(string $what, bool $pass): void { global $ok, $bad; $pass ? $ok++ : $bad++; echo ($pass ? 'ok   ' : 'FAIL '), $what, "\n"; }
function http(string $url, array $headers = [], ?array $post = null, string $jar = ''): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HEADER => true, CURLOPT_HTTPHEADER => $headers, CURLOPT_FOLLOWLOCATION => false]
        + ($post !== null ? [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($post)] : []) + ($jar !== '' ? [CURLOPT_COOKIEJAR => $jar, CURLOPT_COOKIEFILE => $jar] : []));
    $r = (string) curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $hs = (int) curl_getinfo($ch, CURLINFO_HEADER_SIZE); curl_close($ch);
    preg_match('/^Location:\s*(\S+)/mi', substr($r, 0, $hs), $m);
    return [$code, substr($r, $hs), $m[1] ?? ''];
}
$stores = cfg('stores');
$api = function (string $k, array $args, ?string $key = null, ?string $sig = null) use ($stores) {
    $s = $stores[$k]; $qs = http_build_query($args);
    return http(rtrim($s['url'], '/') . '/api/hub.php?' . $qs, $sig === '' ? [] : ['X-Hub-Sign: ' . ($sig ?? store_sign($key ?? $s['key'], 'api', $qs))]);
};
$as = ['xomexo' => 'old@example.com', 'phk' => 'boss@example.com'];

foreach ($stores as $k => $s) {
    $base = ['do' => 'summary', 'as' => $as[$k], 't' => time()];
    check("$k: signed summary answers", $api($k, $base)[0] === 200);
    check("$k: no signature is refused", $api($k, $base, null, '')[0] === 401);
    check("$k: the other shop's key is refused", $api($k, $base, $stores[$k === 'phk' ? 'xomexo' : 'phk']['key'])[0] === 401);
    check("$k: a login-link signature cannot be used for data", $api($k, $base, null, store_sign($s['key'], 'login', http_build_query($base)))[0] === 401);
    check("$k: 10 minutes old is refused", $api($k, ['t' => time() - 600] + $base)[0] === 401);
    check("$k: an email with no login there is refused", $api($k, ['as' => 'nobody@example.com'] + $base)[0] === 403);
    check("$k: unknown request", $api($k, ['do' => 'drop'] + $base)[0] === 400);
    // a changed query after signing
    $qs = http_build_query($base); [$c] = http(rtrim($s['url'], '/') . '/api/hub.php?' . str_replace('summary', 'orders', $qs), ['X-Hub-Sign: ' . store_sign($s['key'], 'api', $qs)]);
    check("$k: changing the request after signing is refused", $c === 401);

    // sign-in links
    $me = $s + ['as' => $as[$k]];
    $url = store_login_url($me, '/admin/orders.php');
    [$c1, , $loc] = http($url); [$c2] = http($url);
    check("$k: a sign-in link works", $c1 === 302 && str_ends_with($loc, '/admin/orders.php'));
    check("$k: the same link does not work twice", $c2 === 403);
    check("$k: a changed page in the link is refused", http(str_replace('orders.php', 'team.php', store_login_url($me, '/admin/orders.php')))[0] === 403);
    check("$k: a changed email in the link is refused", http(str_replace(rawurlencode($as[$k]), rawurlencode('x' . $as[$k]), store_login_url($me, '/admin/')))[0] === 403);
    check("$k: an outside address is never followed", str_ends_with(http(store_login_url($me, 'https://example.org/'))[2], '/admin/'));
    $qs = http_build_query(['as' => $as[$k], 'to' => '/admin/', 't' => time() - 300, 'n' => bin2hex(random_bytes(16))]);
    check("$k: a 5-minute-old link is refused", http(rtrim($s['url'], '/') . '/admin/hub-login.php?' . $qs . '&s=' . store_sign($s['key'], 'login', $qs))[0] === 403);
    check("$k: an email with no login there gets no session", http(store_login_url($s + ['as' => 'nobody@example.com'], '/admin/'))[0] === 403);
}
// switched-off and limited logins on Xomexo (from the Xomexo test data: raj is suspended, sunita is a sub-admin)
check('xomexo: a suspended admin gets nothing', $api('xomexo', ['do' => 'summary', 'as' => 'raj@example.com', 't' => time()])[0] === 403);
[$c, $b] = $api('xomexo', ['do' => 'summary', 'as' => 'sunita@example.com', 't' => time()]); $j = json_decode($b, true);
check('xomexo: a sub-admin sees only their ticked areas', $c === 200 && $j['sees'] !== ['orders' => true, 'stock' => true, 'live' => true, 'money' => true]);
foreach (['orders', 'stock', 'live'] as $do) if (!($j['sees'][$do] ?? true)) check("xomexo: sub-admin without $do cannot ask for $do", $api('xomexo', ['do' => $do, 'as' => 'sunita@example.com', 't' => time()])[0] === 403);
check('xomexo: no sales numbers without Reports', !empty($j['sees']['money']) || !isset($j['sales']));

// the panel itself
$jar = tempnam(sys_get_temp_dir(), 'pj');
check('panel: pages need a sign-in', str_ends_with(http("$panel/orders.php", [], null, $jar)[2], '/login.php'));
[, $b] = http("$panel/login.php", [], null, $jar); preg_match('/name="csrf" value="([a-f0-9]+)"/', $b, $m);
check('panel: a wrong password is refused', http("$panel/login.php", [], ['csrf' => $m[1], 'email' => $email, 'password' => 'wrong'], $jar)[0] === 200);
check('panel: a form without its token is refused', http("$panel/login.php", [], ['email' => $email, 'password' => $pass], $jar)[0] === 400);
check('panel: the right password signs in', http("$panel/login.php", [], ['csrf' => $m[1], 'email' => $email, 'password' => $pass], $jar)[2] === '/');
foreach (['/', '/orders.php', '/orders.php?group=all&tests=1', '/orders.php?q=Sharma', '/stock.php', '/live.php', '/account.php', '/team.php', '/activity.php'] as $p) {
    [$c, $b] = http($panel . $p, [], null, $jar);
    check("panel: $p opens", $c === 200 && !str_contains($b, 'Fatal') && !str_contains($b, 'Warning:') && !str_contains($b, 'class="flash bad"'));
}
[, $b] = http("$panel/orders.php?group=all", [], null, $jar);
check('panel: orders from both shops in one list', str_contains($b, '>XO<') && str_contains($b, '>PHK<'));
[, $b] = http("$panel/orders.php?group=all&store=phk", [], null, $jar);
check('panel: one shop only', !str_contains($b, 'XO-AU-') && str_contains($b, 'PHK-'));
[, $b] = http("$panel/orders.php?q=Sharma&group=all", [], null, $jar);
check('panel: search reaches both shops', str_contains($b, 'Riya Sharma') && !str_contains($b, 'Jack Wilson'));
[, $b] = http("$panel/orders.php?group=all", [], null, $jar);
check('panel: test orders hidden unless asked', !str_contains($b, 'PHK-1005'));
[$c, , $loc] = http("$panel/open.php?store=phk&to=" . rawurlencode('/admin/'), [], null, $jar);
check('panel: open.php sends to a signed link', $c === 302 && str_contains($loc, '/admin/hub-login.php?') && str_contains($loc, '&s='));
[, , $loc] = http("$panel/open.php?store=phk&to=" . rawurlencode('//evil.example/x'), [], null, $jar);
check('panel: open.php keeps to the admin', str_contains($loc, 'to=%2Fadmin%2F&'));
[, , $loc] = http("$panel/open.php?store=nope", [], null, $jar);
check('panel: an unknown shop goes back home', $loc === '/');

// a second, limited panel login
q('DELETE FROM users WHERE email = ?', ['staff@example.com']);
q('INSERT INTO users (email, name, hash, owner, stores) VALUES (?, ?, ?, 0, ?)', ['staff@example.com', 'Staff', password_hash('staffpass123', PASSWORD_DEFAULT), json_encode(['phk' => 'boss@example.com'])]);
$jar2 = tempnam(sys_get_temp_dir(), 'pj');
[, $b] = http("$panel/login.php", [], null, $jar2); preg_match('/name="csrf" value="([a-f0-9]+)"/', $b, $m);
http("$panel/login.php", [], ['csrf' => $m[1], 'email' => 'staff@example.com', 'password' => 'staffpass123'], $jar2);
check('panel: a non-owner cannot open Team', http("$panel/team.php", [], null, $jar2)[0] === 403);
check('panel: a non-owner cannot open Activity', http("$panel/activity.php", [], null, $jar2)[0] === 403);
[, $b] = http("$panel/orders.php?group=all", [], null, $jar2);
check('panel: a login sees only its own shops', str_contains($b, 'PHK-') && !str_contains($b, 'XO-AU-'));
[, , $loc] = http("$panel/open.php?store=xomexo", [], null, $jar2);
check('panel: and cannot open the other shop', $loc === '/');
q('UPDATE users SET disabled = 1 WHERE email = ?', ['staff@example.com']);
check('panel: switching a login off signs it out', str_ends_with(http("$panel/", [], null, $jar2)[2], '/login.php'));
q('DELETE FROM users WHERE email = ?', ['staff@example.com']);

echo "\n$ok passed, $bad failed\n";
exit($bad ? 1 : 0);
