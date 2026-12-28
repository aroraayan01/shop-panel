<?php
/* Shop panel: one place to look after Xomexo and Pagal Hai Kya.
   The panel keeps no shop data. Every page asks each shop's api/hub.php, signed with that shop's key,
   and every button that changes something opens the shop's own admin, already signed in (admin/hub-login.php).
   Plain PHP 8.1+ and SQLite, no framework. Every page in public/ starts with require __DIR__ . '/../app/boot.php'. */

declare(strict_types=1);
date_default_timezone_set('Asia/Kolkata');

function cfg(string $k)
{
    static $c = null;
    if ($c === null) {
        $f = getenv('PANEL_CONFIG') ?: __DIR__ . '/config.php';
        if (!is_file($f)) { http_response_code(500); exit('The panel is not set up yet: copy app/config.sample.php to app/config.php.'); }
        $c = require $f;
    }
    return $c[$k] ?? null;
}
ini_set('display_errors', cfg('production') ? '0' : '1');
error_reporting(E_ALL);
require __DIR__ . '/stores.php';

/* ---------------------------------------------------------------- database */

const SCHEMA = 1;
function db(): PDO
{
    static $pdo = null;
    if ($pdo) return $pdo;
    $path = (string) cfg('db_path');
    if (!is_dir(dirname($path))) mkdir(dirname($path), 0700, true);
    $pdo = new PDO('sqlite:' . $path, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $pdo->exec('PRAGMA journal_mode = WAL; PRAGMA busy_timeout = 5000; PRAGMA foreign_keys = ON');
    if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < SCHEMA) {
        $pdo->exec((string) file_get_contents(__DIR__ . '/schema.sql'));
        $pdo->exec('PRAGMA user_version = ' . SCHEMA);
    }
    return $pdo;
}
function q(string $sql, array $a = []): PDOStatement { $st = db()->prepare($sql); $st->execute($a); return $st; }
function q1(string $sql, array $a = []): ?array { return q($sql, $a)->fetch() ?: null; }
function qv(string $sql, array $a = []) { return q($sql, $a)->fetchColumn(); }

/* ----------------------------------------------------------------- helpers */

function h($s): string { return htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function get(string $k, string $d = ''): string { return isset($_GET[$k]) && is_string($_GET[$k]) ? trim($_GET[$k]) : $d; }
function post(string $k, string $d = ''): string { return isset($_POST[$k]) && is_string($_POST[$k]) ? trim($_POST[$k]) : $d; }
function is_post(): bool { return ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST'; }
function redirect(string $url): never { header('Location: ' . $url); exit; }
function ip(): string { return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45); }
function when(?string $utc): string { return $utc ? date('j M Y, g:i a', strtotime($utc . ' UTC')) : ''; }
function plural(int $n, string $one, string $many): string { return $n . ' ' . ($n === 1 ? $one : $many); }
function new_password(): string { $a = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789'; $p = ''; for ($i = 0; $i < 14; $i++) $p .= $a[random_int(0, strlen($a) - 1)]; return $p; }

/* ---------------------------------------------------------------- sessions */

function session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $https = ($_SERVER['HTTPS'] ?? 'off') !== 'off' && ($_SERVER['HTTPS'] ?? '') !== '';
    session_name('panel');
    session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $https, 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}
function csrf(): string { session(); return $_SESSION['csrf'] ??= bin2hex(random_bytes(32)); }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . h(csrf()) . '">'; }
function csrf_check(): void { if (!hash_equals(csrf(), post('csrf'))) { http_response_code(400); exit('This form expired. Go back, reload the page and try again.'); } }
function flash(string $msg, string $type = 'ok'): void { session(); $_SESSION['flash'][] = [$type, $msg]; }

function mark(array $u): string { return substr(hash('sha256', $u['hash']), 0, 16); }
function me(): ?array
{
    static $u = false;
    if ($u !== false) return $u;
    if (empty($_COOKIE['panel'])) return $u = null;
    session();
    $u = empty($_SESSION['uid']) ? null : q1('SELECT * FROM users WHERE id = ? AND disabled = 0', [$_SESSION['uid']]);
    // a password change signs that login out everywhere else
    if ($u && !hash_equals($_SESSION['mark'] ?? '', mark($u))) $u = null;
    return $u;
}
function sign_in(array $u): void { session(); session_regenerate_id(true); $_SESSION['uid'] = (int) $u['id']; $_SESSION['mark'] = mark($u); }
// Every page: signed in, forms checked, and owners-only pages kept to owners.
function need(bool $owner = false): array
{
    $u = me() ?? redirect('/login.php');
    if (is_post()) csrf_check();
    if ($owner && !$u['owner']) { http_response_code(403); head('Not for your login', '', $u); echo '<h1>Not for your login</h1><p class="none">Only an owner of the panel can open this page.</p>'; foot(); exit; }
    return $u;
}
function log_act(?array $u, string $what): void
{
    q('INSERT INTO activity (user_id, who, what, ip) VALUES (?, ?, ?, ?)', [$u['id'] ?? null, $u['name'] ?? 'Unknown', mb_substr($what, 0, 300), ip()]);
}
function too_many(int $max, int $minutes): bool
{
    q("DELETE FROM attempts WHERE at < datetime('now', '-1 day')");
    return (int) qv("SELECT COUNT(*) FROM attempts WHERE ip = ? AND at > datetime('now', ?)", [ip(), "-$minutes minutes"]) >= $max;
}

/* ------------------------------------------------------------------ layout */

function head(string $title, string $on = '', ?array $u = null): void
{
    header('X-Frame-Options: DENY'); header('Cache-Control: no-store'); header('Referrer-Policy: same-origin'); header('X-Content-Type-Options: nosniff');
    $nav = ['' => 'Today', 'orders' => 'Orders', 'inbox' => 'Asked', 'stock' => 'Stock', 'customers' => 'Customers', 'reports' => 'Reports', 'live' => 'Live'];
    if ($u && $u['owner']) $nav += ['|' => '', 'team' => 'Team', 'activity' => 'Activity'];
    $icon = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16"><rect x="1" y="2" width="6" height="12" rx="2" fill="#3d5a4a"/><rect x="9" y="2" width="6" height="12" rx="2" fill="#d3134a"/></svg>';
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow">',
        '<title>', h($title), ' | Shop panel</title><link rel="icon" href="data:image/svg+xml,', rawurlencode($icon), '">',
        '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>',
        '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Anek+Latin:wdth,wght@75..125,400..800&display=swap"><link rel="stylesheet" href="/panel.css?v=2"></head><body>';
    if ($u) {
        echo '<header class="bar"><a class="logo" href="/"><i>';
        foreach (my_stores($u) as $s) echo '<b style="--c:', h($s['colour']), '"></b>';
        echo '</i>Shop panel</a><nav>';
        foreach ($nav as $k => $v) echo $k === '|' ? '<span class="sep"></span>' : '<a href="/' . ($k === '' ? '' : "$k.php") . '"' . ($k === $on ? ' aria-current="page"' : '') . ">$v</a>";
        echo '</nav><div class="who"><a href="/account.php"', $on === 'account' ? ' aria-current="page"' : '', '>', h($u['name']), '</a><form method="post" action="/logout.php">', csrf_field(), '<button class="link">Sign out</button></form></div></header>';
    }
    echo '<main>';
    session();
    foreach ($_SESSION['flash'] ?? [] as [$type, $msg]) echo '<p class="flash ', h($type), '" role="status">', h($msg), '</p>';
    unset($_SESSION['flash']);
}
function foot(): void { echo '</main></body></html>'; }
function tag(string $key): string
{
    $s = cfg('stores')[$key] ?? null;
    return $s ? '<span class="tag" style="--c:' . h($s['colour']) . '" title="' . h($s['name']) . '">' . h($s['short']) . '</span>' : '';
}
// A link into a shop's own admin, signed in as this login's account there.
function open_link(string $store, string $path, string $label, string $class = ''): string
{
    return '<a' . ($class !== '' ? ' class="' . $class . '"' : '') . ' href="/open.php?' . h(http_build_query(['store' => $store, 'to' => $path])) . '" target="_blank" rel="noopener">' . $label . '</a>';
}
// The shops this login can see, in the order of the config, with the email it uses on each.
function my_stores(array $u): array
{
    $mine = json_decode($u['stores'], true) ?: [];
    $out = [];
    foreach (cfg('stores') as $k => $s) if (isset($mine[$k]) && $s['key'] !== '') $out[$k] = $s + ['as' => $mine[$k] ?: $u['email']];
    return $out;
}
// Unknown errors from a shop, shown once at the top of a page.
function store_errors(array $res): void
{
    foreach ($res as $k => $r) if (!$r['ok']) echo '<p class="flash bad">', tag($k), ' ', h($r['error']), '</p>';
}
// Orders from any of the shops, newest first. Each opens on the panel's own order page.
function order_url(string $store, string $ref): string { return '/order.php?' . http_build_query(['store' => $store, 'ref' => $ref]); }
function orders_table(array $rows): void
{
    if (!$rows) { echo '<p class="none">No orders here.</p>'; return; }
    echo '<div class="scroll"><table><thead><tr><th>Shop</th><th>Order</th><th>Customer</th><th>Items</th><th class="n">Total</th><th>Status</th></tr></thead><tbody>';
    foreach ($rows as $o) {
        $url = order_url($o['store'], $o['ref']);
        echo '<tr class="click" onclick="if(!event.target.closest(\'a\'))location.href=\'', h($url), '\'"><td>', tag($o['store']), '</td><td><a class="go" href="', h($url), '">', h($o['ref']), '</a>', $o['test'] ? ' <span class="pill test">Test</span>' : '', '<br><small title="Their time: ', h($o['when']), '">', date('j M Y, g:i a', (int) $o['at']), '</small></td>',
            '<td>', h($o['name']), '<br><small>', h($o['place']), '</small></td><td>', h($o['what']), '</td><td class="n">', h($o['total']['text']), '</td>',
            '<td><span class="pill ', h($o['tone']), '">', h($o['label']), '</span></td></tr>';
    }
    echo '</tbody></table></div>';
}
// Money the panel adds up itself (charts, totals across days). Shops send their own text for everything else.
function money_text(int $minor, string $cur): string
{
    if ($cur === 'INR') { $s = (string) intdiv(abs($minor), 100); $last = substr($s, -3); $rest = substr($s, 0, -3);
        return ($minor < 0 ? '-' : '') . '₹' . ($rest !== '' ? preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest) . ',' : '') . $last; }
    $sym = ['AUD' => 'A$', 'USD' => 'US$'][$cur] ?? $cur . ' ';
    return ($minor < 0 ? '-' : '') . $sym . number_format(abs($minor) / 100, abs($minor) % 100 ? 2 : 0);
}
// A bar chart of sales per day, in the shop's colour. $rows: [{day, minor, orders}].
function chart(array $rows, string $cur, string $colour, int $height = 130): string
{
    if (!$rows) return '';
    $w = 720; $pad = 18; $n = count($rows); $max = max(1, ...array_column($rows, 'minor')); $bw = ($w - 2) / $n;
    $o = '<div class="chart" style="--c:' . h($colour) . '"><svg viewBox="0 0 ' . $w . ' ' . ($height + $pad) . '" role="img" aria-label="Sales per day">';
    $o .= '<line class="gl" x1="0" x2="' . $w . '" y1="' . $height . '" y2="' . $height . '"/>';
    $every = max(1, (int) ceil($n / 10));
    foreach (array_values($rows) as $i => $r) {
        $bh = $r['minor'] > 0 ? max(3, round($r['minor'] / $max * ($height - 18))) : 0; $x = round($i * $bw + 1, 1);
        $tip = date('D j M', strtotime($r['day'])) . ': ' . money_text((int) $r['minor'], $cur) . ', ' . plural((int) $r['orders'], 'order', 'orders');
        $o .= '<rect class="bar-r" x="' . $x . '" y="' . ($height - $bh) . '" width="' . max(2, round($bw - 4, 1)) . '" height="' . $bh . '" rx="3"><title>' . h($tip) . '</title></rect>';
        if ($bh === 0) $o .= '<rect x="' . $x . '" y="' . ($height - 2) . '" width="' . max(2, round($bw - 4, 1)) . '" height="2" fill="#e7e2d9"><title>' . h($tip) . '</title></rect>';
        if ($i % $every === 0 || $i === $n - 1) $o .= '<text class="ax" x="' . round($x + ($bw - 4) / 2, 1) . '" y="' . ($height + 14) . '" text-anchor="middle">' . date($n > 20 ? 'j/n' : 'j M', strtotime($r['day'])) . '</text>';
    }
    $o .= '<text class="ax" x="2" y="11">' . h(money_text($max, $cur)) . '</text></svg></div>';
    return $o;
}
