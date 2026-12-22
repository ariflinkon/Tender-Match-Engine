<?php
/** Phase 0 server facts. CLI only. Uses no credentials and prints no secrets. */

$db = @fsockopen('127.0.0.1', 3306, $code, $message, 3);
// The MySQL greeting carries the server version before any login.
echo 'Database greeting: ', $db ? preg_replace('/[^\x20-\x7e]+/', ' ', substr((string) fread($db, 120), 5, 50)) : $message, PHP_EOL;

foreach ([['ssl://smtp.hostinger.com', 465], ['smtp.hostinger.com', 587]] as [$host, $port]) {
    $smtp = @fsockopen($host, $port, $code, $message, 5);
    echo "$host:$port ", $smtp ? 'open, ' . trim((string) fgets($smtp, 200)) : "closed, $message", PHP_EOL;
}

$needed = ['bcmath', 'ctype', 'curl', 'dom', 'fileinfo', 'filter', 'hash', 'intl', 'mbstring', 'openssl', 'pcre', 'session', 'tokenizer', 'xml', 'zip', 'gd', 'sodium'];
$missing = array_filter($needed, fn (string $name): bool => !extension_loaded($name));
echo 'PHP ', PHP_VERSION, ', missing extensions: ', $missing ? implode(', ', $missing) : 'none', PHP_EOL;
echo 'PDO drivers: ', implode(', ', PDO::getAvailableDrivers()), PHP_EOL;
echo 'proc_open available: ', function_exists('proc_open') ? 'yes' : 'no', PHP_EOL;
echo 'Memory limit: ', ini_get('memory_limit'), ', disabled functions: ', ini_get('disable_functions') ?: 'none', PHP_EOL;
