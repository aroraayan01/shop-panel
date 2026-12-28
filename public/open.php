<?php
/* Opens a page of a shop's own admin, signed in as this login's account there. ?store=xomexo&to=/admin/order.php?ref=... */
require __DIR__ . '/../app/boot.php';
$u = need();
$stores = my_stores($u);
$s = $stores[get('store')] ?? null;
if (!$s) { flash('Your panel login is not set up for that shop.', 'bad'); redirect('/'); }
$to = get('to', '/admin/');
if (!preg_match('#^/admin/[A-Za-z0-9._/?=&%+-]*$#', $to) || str_contains($to, '..')) $to = '/admin/';
log_act($u, 'Opened ' . $s['name'] . ' ' . $to);
redirect(store_login_url($s, $to));
