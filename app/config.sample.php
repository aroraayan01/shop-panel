<?php
// Copy to app/config.php on each machine. config.php is not in git: it holds the shops' keys.
return [
    // SQLite file for the panel's own logins and activity log. Outside the website folder.
    'db_path' => '/home/grapme/panel-data/panel.sqlite',

    // the shops this panel looks after. The key is the same 64 hex characters as the shop's own hub.key file
    // (Xomexo: next to its database; Pagal Hai Kya: in phk-data). bin/setup.sh writes both copies.
    // 'ip' is optional: connect to this address instead of looking the name up (for a server that cannot reach itself by name).
    'stores' => [
        'xomexo' => ['name' => 'Xomexo', 'short' => 'XO', 'url' => 'https://au.xomexo.com', 'colour' => '#3d5a4a', 'key' => '', 'ip' => ''],
        'phk'    => ['name' => 'Pagal Hai Kya', 'short' => 'PHK', 'url' => 'https://pagalhaikya.com', 'colour' => '#d3134a', 'key' => '', 'ip' => ''],
    ],

    // false on a dev machine: shows PHP errors
    'production' => true,
];
