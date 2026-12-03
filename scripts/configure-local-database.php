<?php

// Only provisions the isolated instance created by local-database.sh.
$root = dirname(__DIR__);
$secretPath = $root.'/.runtime/database.json';
$secrets = is_file($secretPath) ? json_decode(file_get_contents($secretPath), true, flags: JSON_THROW_ON_ERROR) : null;
$pdo = null;
for ($attempt = 0; $attempt < 50; $attempt++) {
    try {
        $pdo = new PDO('mysql:unix_socket='.$root.'/.runtime/mysql.sock;charset=utf8mb4', 'root', $secrets['admin'] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        break;
    } catch (PDOException $exception) {
        if ($attempt === 49) { throw $exception; }
        usleep(100000);
    }
}
$serverVersion = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
if (! preg_match('/^9\.6\.0(?:$|[-+])/', $serverVersion)) {
    throw new RuntimeException('MarketCRM requires a MySQL 9.6.0 server before provisioning.');
}
if ((int) $pdo->query('SELECT @@GLOBAL.innodb_native_foreign_keys')->fetchColumn() !== 1) {
    throw new RuntimeException('Provisioning refused: innodb_native_foreign_keys must be ON. Ask the instance owner to configure and restart it; this helper will not restart a running server.');
}
if ($secrets === null) {
    $secrets = ['admin' => bin2hex(random_bytes(24)), 'databases' => []];
    foreach (['marketcrm_dev', 'marketcrm_test', 'marketcrm_browser_test'] as $name) {
        $secrets['databases'][$name] = bin2hex(random_bytes(24));
    }
    file_put_contents($secretPath, json_encode($secrets, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    chmod($secretPath, 0600);
    $pdo->exec('ALTER USER CURRENT_USER() IDENTIFIED BY '.$pdo->quote($secrets['admin']));
}
foreach ($secrets['databases'] as $name => $password) {
    if (!preg_match('/^marketcrm_(dev|test|browser_test)$/D', $name)) { throw new RuntimeException('Invalid local database name'); }
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci");
    $account = $pdo->quote($name)."@'127.0.0.1'";
    $pdo->exec('CREATE USER IF NOT EXISTS '.$account.' IDENTIFIED BY '.$pdo->quote($password));
    $pdo->exec("GRANT ALL PRIVILEGES ON `$name`.* TO ".$account);
}
foreach (['.env' => 'marketcrm_dev', '.env.testing' => 'marketcrm_test', '.env.browser' => 'marketcrm_browser_test'] as $file => $database) {
    $path = $root.'/backend/'.$file;
    if (is_file($path)) { continue; }
    $text = file_get_contents($root.'/backend/.env.example');
    $values = ['APP_KEY' => 'base64:'.base64_encode(random_bytes(32)), 'APP_ENV' => $database === 'marketcrm_dev' ? 'local' : 'testing', 'APP_URL' => $database === 'marketcrm_browser_test' ? 'http://127.0.0.1:8001' : 'http://127.0.0.1:8000', 'DB_PORT' => '13306', 'DB_DATABASE' => $database, 'DB_USERNAME' => $database, 'DB_PASSWORD' => $secrets['databases'][$database]];
    foreach ($values as $key => $value) { $text = preg_replace('/^'.preg_quote($key, '/').'=.*$/m', $key.'='.$value, $text); }
    file_put_contents($path, $text);
    chmod($path, 0600);
}
echo "Local MySQL ready on 127.0.0.1:13306; dev/test/browser databases and private environment files ready.\n";
