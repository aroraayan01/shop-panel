<?php
/* Copies a live SQLite database safely: php bin/backup-db.php <from> <to>
   VACUUM INTO needs SQLite 3.27; the shared server's is older, so the sqlite3 extension's backup is the fallback. */
if (PHP_SAPI !== 'cli') exit;
[$_, $from, $to] = $argv + [null, '', ''];
if (!is_file($from)) { fwrite(STDERR, "No database at $from\n"); exit(1); }
if (file_exists($to)) { fwrite(STDERR, "$to is already there\n"); exit(1); }
try {
    $pdo = new PDO('sqlite:' . $from, null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $v = (string) $pdo->query('SELECT sqlite_version()')->fetchColumn();
    if (version_compare($v, '3.27', '>=')) $pdo->exec('VACUUM INTO ' . $pdo->quote($to));
    elseif (class_exists('SQLite3')) {
        $a = new SQLite3($from, SQLITE3_OPEN_READONLY); $a->busyTimeout(5000); $b = new SQLite3($to);
        if (!$a->backup($b)) throw new RuntimeException('copying failed');
        $b->close(); $a->close();
    } else throw new RuntimeException("SQLite $v is too old for VACUUM INTO and PHP has no sqlite3 extension");
    echo "   $to (" . round(filesize($to) / 1024) . " KB)\n";
} catch (Throwable $e) {
    @unlink($to);
    fwrite(STDERR, 'Backup of ' . $from . ' failed: ' . $e->getMessage() . "\n");
    exit(1);
}
