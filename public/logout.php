<?php
require __DIR__ . '/../app/boot.php';
if (!is_post()) redirect('/');
$u = need();
log_act($u, 'Signed out');
$_SESSION = [];
session_destroy();
setcookie('panel', '', ['expires' => time() - 3600, 'path' => '/']);
redirect('/login.php');
