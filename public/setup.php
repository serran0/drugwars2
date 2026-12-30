<?php

/*
 * First-run setup: asks for the MySQL details, tests them, runs the migrations and writes .env.
 * It shuts itself off once the site is configured. Runs before Laravel, so it must not depend on it to start.
 */

declare(strict_types=1);
use Illuminate\Contracts\Console\Kernel;

$root = dirname(__DIR__);
$codeFile = $root.'/storage/app/setup-code.txt';
$h = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');

function page(string $title, string $body, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: no-referrer');
    echo <<<HTML
    <!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><title>Redeye setup</title>
    <meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
    <link rel="stylesheet" href="css/setup.css"></head><body><header>Redeye setup</header><main><h1>$title</h1>$body</main></body></html>
    HTML;
    exit;
}

if (require $root.'/bootstrap/configured.php') {
    page('Already set up', '<p>This site has its database, so setup is closed. To change the connection, edit <code>.env</code> on the server.</p><p><a class="go" href="./">Play</a></p>', 403);
}

// --- Can this server run it? ---
$problems = [];
if (PHP_VERSION_ID < 80401) {
    $problems[] = 'PHP 8.4.1 or later is needed. This server runs '.PHP_VERSION.'.';
}
if (! extension_loaded('pdo_mysql')) {
    $problems[] = 'The PHP extension <code>pdo_mysql</code> is not enabled.';
}
if (! is_file($root.'/vendor/autoload.php')) {
    $problems[] = 'The PHP packages are missing. Run <code>composer install --no-dev</code> in the project folder.';
}
foreach (['storage/app', 'storage/framework/views', 'storage/framework/sessions', 'storage/framework/cache', 'storage/logs', 'bootstrap/cache'] as $dir) {
    if (! is_writable("$root/$dir")) {
        $problems[] = "The web server can’t write to <code>$dir</code>.";
    }
}
if (is_file("$root/.env") ? ! is_writable("$root/.env") : ! is_writable($root)) {
    $problems[] = 'The web server can’t write <code>.env</code> in the project folder.';
}
if ($problems) {
    page('A few things to fix first', '<ul><li>'.implode('</li><li>', $problems).'</li></ul><p><a class="go" href="setup.php">Check again</a></p>', 503);
}

// --- Prove you can read files on this server. Not asked for on your own computer with `artisan serve`. ---
$local = PHP_SAPI === 'cli-server' && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
if (! $local && ! is_file($codeFile)) {
    file_put_contents($codeFile, bin2hex(random_bytes(8))."\n", LOCK_EX);
    chmod($codeFile, 0640);
}

session_name('redeye_setup');
session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Strict', 'use_strict_mode' => true]);
$_SESSION['token'] ??= bin2hex(random_bytes(16));

$field = static fn (string $k, string $default = ''): string => is_string($_POST[$k] ?? null) ? $_POST[$k] : $default;
$in = [
    'host' => trim($field('host', '127.0.0.1')), 'port' => trim($field('port', '3306')),
    'database' => trim($field('database', 'redeye')), 'username' => trim($field('username')), 'password' => $field('password'),
];
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $error = match (true) {
        ! hash_equals($_SESSION['token'], $field('token')) => 'This form was open too long. Please send it again.',
        ! $local && ! hash_equals(trim((string) file_get_contents($codeFile)), trim($field('code'))) => 'That setup code is not right.',
        ! preg_match('/^[A-Za-z0-9._:-]{1,255}$/', $in['host']) => 'Enter a host name or IP address.',
        ! ctype_digit($in['port']) || (int) $in['port'] < 1 || (int) $in['port'] > 65535 => 'The port is a number from 1 to 65535.',
        ! preg_match('/^[A-Za-z0-9_-]{1,64}$/', $in['database']) => 'Database names use letters, digits, _ and - only.',
        $in['username'] === '' || preg_match('/[\x00-\x1f\x7f]/', $in['username'].$in['password']) === 1 => 'Enter the MySQL user. Line breaks are not allowed.',
        default => '',
    };
    if ($error === '') {
        try {
            install($root, $in);
            is_file($codeFile) && unlink($codeFile);
            session_destroy();
            page('Ready for take-off', '<p>The database is connected and its tables are in place. This setup page has now closed itself.</p><p><a class="go" href="./">Play</a></p>');
        } catch (Throwable $e) {
            $error = 'MySQL setup failed: '.$e->getMessage();
        }
    }
}

function install(string $root, array $in): void
{
    // 1. Connect, and create the database if it is not there and we may
    $options = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5];
    $server = "mysql:host={$in['host']};port={$in['port']};charset=utf8mb4";
    try {
        new PDO("$server;dbname={$in['database']}", $in['username'], $in['password'], $options);
    } catch (PDOException $e) {
        if ((int) $e->getCode() !== 1049) { // 1049: unknown database
            throw $e;
        }
        (new PDO($server, $in['username'], $in['password'], $options))
            ->exec("CREATE DATABASE `{$in['database']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    }

    // 2. Run the same migrations as `php artisan migrate --force`, on that connection
    require_once $root.'/vendor/autoload.php';
    $app = require $root.'/bootstrap/app.php';
    $kernel = $app->make(Kernel::class);
    $kernel->bootstrap();
    $mysql = $app['config']['database.connections.mysql'];
    $app['config']->set('database.default', 'mysql');
    $app['config']->set('database.connections.mysql', ['url' => null, 'unix_socket' => ''] + array_intersect_key($in, array_flip(['host', 'port', 'database', 'username', 'password'])) + $mysql);
    if ($kernel->call('migrate', ['--force' => true]) !== 0) {
        throw new RuntimeException(trim($kernel->output()));
    }
    $kernel->call('config:clear');

    // 3. Only now, with everything working, save the settings
    $file = $root.'/.env';
    $env = (string) file_get_contents(is_file($file) ? $file : $root.'/.env.example');
    $values = [
        'DB_CONNECTION' => 'mysql', 'DB_HOST' => $in['host'], 'DB_PORT' => $in['port'],
        'DB_DATABASE' => $in['database'], 'DB_USERNAME' => $in['username'], 'DB_PASSWORD' => $in['password'],
    ];
    if (! preg_match('/^APP_KEY=\S+/m', $env)) {
        $values['APP_KEY'] = 'base64:'.base64_encode(random_bytes(32));
    }
    foreach ($values as $key => $value) {
        $line = $key.'="'.addcslashes($value, '\\"$').'"';
        $env = preg_replace_callback("/^$key=.*$/m", static fn (): string => $line, $env, 1, $found);
        if (! $found) {
            $env = rtrim($env)."\n$line\n";
        }
    }
    // Written beside the real file and swapped in, so a full disk can't leave half a .env
    $temp = tempnam($root, '.env-');
    if ($temp === false || file_put_contents($temp, $env) !== strlen($env) || ! chmod($temp, 0640) || ! rename($temp, $file)) {
        $temp && @unlink($temp);
        throw new RuntimeException('The tables are ready, but .env could not be written.');
    }
    file_put_contents($root.'/storage/app/installed', date(DATE_ATOM)."\n");
}

$codeField = $local ? '' : '<label>Setup code<input name="code" required autocomplete="off"><small>Open <code>storage/app/setup-code.txt</code> on the server and copy the code. It proves that this site is yours.</small></label>';
page('Connect your database', ($error === '' ? '' : '<p class="error" role="alert">'.$h($error).'</p>').<<<HTML
    <p>Enter your MySQL details. Setup tests them, creates the tables and saves the settings to <code>.env</code>.</p>
    <form method="post" action="setup.php">
    <input type="hidden" name="token" value="{$h($_SESSION['token'])}">
    $codeField
    <div class="two"><label>Host<input name="host" value="{$h($in['host'])}" required></label><label>Port<input name="port" value="{$h($in['port'])}" inputmode="numeric" required></label></div>
    <label>Database<input name="database" value="{$h($in['database'])}" required><small>Created for you if the user is allowed to.</small></label>
    <label>User<input name="username" value="{$h($in['username'])}" required autocomplete="off"></label>
    <label>Password<input name="password" type="password" autocomplete="new-password"></label>
    <button>Test and install</button></form>
    HTML);
