<?php
/* Talking to the shops. Each shop answers GET /api/hub.php?do=...&as=<email>&t=<time>, signed with its key in X-Hub-Sign,
   and opens its admin from GET /admin/hub-login.php?as=&to=&t=&n=&s= (a link that works once, for 2 minutes). */

function store_sign(string $key, string $kind, string $msg): string { return hash_hmac('sha256', $kind . "\n" . $msg, $key); }

/* Asks every shop in $stores the same thing at once. Returns [shop => ['ok' => true, 'data' => [...]] or ['ok' => false, 'error' => '...']].
   A connection that fails is tried once more: the shared server drops about one new connection in ten. */
function ask_stores(array $stores, string $do, array $args = []): array
{
    $out = [];
    $todo = $stores;
    for ($try = 0; $try < 2 && $todo; $try++) {
        $mh = curl_multi_init(); $hs = [];
        foreach ($todo as $k => $s) {
            $qs = http_build_query(['do' => $do] + $args + ['as' => $s['as'], 't' => time()]);
            $ch = curl_init(rtrim($s['url'], '/') . '/api/hub.php?' . $qs);
            $host = (string) parse_url($s['url'], PHP_URL_HOST); $port = parse_url($s['url'], PHP_URL_PORT) ?: (parse_url($s['url'], PHP_URL_SCHEME) === 'http' ? 80 : 443);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_TIMEOUT => 15, CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_HTTPHEADER => ['X-Hub-Sign: ' . store_sign($s['key'], 'api', $qs), 'Accept: application/json'], CURLOPT_USERAGENT => 'shop-panel/1']
                + (($s['ip'] ?? '') !== '' ? [CURLOPT_RESOLVE => ["$host:$port:{$s['ip']}"]] : []));
            curl_multi_add_handle($mh, $ch); $hs[$k] = $ch;
        }
        do { $st = curl_multi_exec($mh, $running); if ($running) curl_multi_select($mh, 1.0); } while ($running && $st === CURLM_OK);
        // curl_errno() says nothing for handles run together: the result of each comes from curl_multi_info_read()
        $fail = [];
        while ($m = curl_multi_info_read($mh)) if ($m["result"] !== CURLE_OK) $fail[spl_object_id($m["handle"])] = curl_strerror($m["result"]);
        $again = [];
        foreach ($hs as $k => $ch) {
            $body = (string) curl_multi_getcontent($ch); $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $err = $fail[spl_object_id($ch)] ?? "";
            curl_multi_remove_handle($mh, $ch); curl_close($ch);
            $j = json_decode($body, true);
            if ($err !== '' || $code === 0) { $again[$k] = $todo[$k]; $out[$k] = ['ok' => false, 'error' => 'Could not reach ' . $stores[$k]['name'] . ' (' . ($err ?: 'no answer') . '). Try again in a minute; if it stays, check its ip in app/config.php.']; continue; }
            if ($code === 200 && is_array($j)) { $out[$k] = ['ok' => true, 'data' => $j]; continue; }
            $out[$k] = ['ok' => false, 'error' => $stores[$k]['name'] . ': ' . match (true) {
                $code === 404 => 'the panel link is not switched on there yet (no hub.key, or the shop has not been updated).',
                $code === 401 => 'the key does not match. Run bin/setup.sh again, or check the clocks.',
                $code === 403 && is_array($j) => ($j['error'] ?? 'not allowed') . ' (' . $stores[$k]['as'] . ').',
                default => 'answered ' . ($code ?: 'nothing') . (is_array($j) && isset($j['error']) ? ': ' . $j['error'] : '') . '.',
            }];
        }
        curl_multi_close($mh);
        $todo = $again;
    }
    return $out;
}

// The address that opens a shop's admin page, signed in. It works once, for 2 minutes. The signature goes last.
function store_login_url(array $s, string $path): string
{
    $qs = http_build_query(['as' => $s['as'], 'to' => $path, 't' => time(), 'n' => bin2hex(random_bytes(16))]);
    return rtrim($s['url'], '/') . '/admin/hub-login.php?' . $qs . '&s=' . store_sign($s['key'], 'login', $qs);
}

/* Asks one shop to change something: POST /api/hub.php?do=...&as=&t=&n=<once> with a JSON body, signed with the body.
   Returns ['ok' => true, 'data' => [...]] or ['ok' => false, 'error' => '...']. Never retried: a change must not happen twice. */
function tell_store(array $s, string $do, array $body): array
{
    $qs = http_build_query(['do' => $do, 'as' => $s['as'], 't' => time(), 'n' => bin2hex(random_bytes(16))]);
    $json = json_encode($body);
    $ch = curl_init(rtrim($s['url'], '/') . '/api/hub.php?' . $qs);
    $host = (string) parse_url($s['url'], PHP_URL_HOST); $port = parse_url($s['url'], PHP_URL_PORT) ?: (parse_url($s['url'], PHP_URL_SCHEME) === 'http' ? 80 : 443);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => $json, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_TIMEOUT => 25, CURLOPT_FOLLOWLOCATION => false,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Hub-Sign: ' . store_sign($s['key'], 'api', $qs . "\n" . $json), 'Accept: application/json'], CURLOPT_USERAGENT => 'shop-panel/1']
        + (($s['ip'] ?? '') !== '' ? [CURLOPT_RESOLVE => ["$host:$port:{$s['ip']}"]] : []));
    $body = (string) curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE); $err = curl_error($ch); curl_close($ch);
    $j = json_decode($body, true);
    if ($code === 200 && is_array($j)) return ['ok' => true, 'data' => $j];
    if ($code === 0) return ['ok' => false, 'error' => 'Could not reach ' . $s['name'] . ($err !== '' ? " ($err)" : '') . '. It may not have gone through: look again before you retry.'];
    return ['ok' => false, 'error' => is_array($j) && isset($j['error']) ? $j['error'] : $s['name'] . ' answered ' . $code . '.'];
}
