<?php
declare(strict_types=1);

use DairyBooks\{App, Books, Database};

require __DIR__ . '/../vendor/autoload.php';

if (PHP_SAPI === 'cli-server' && $_SERVER['REQUEST_URI'] !== '/' && is_file(__DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH))) {
    return false;
}

$path = getenv('DAIRY_DB') ?: __DIR__ . '/../data/dairy.db';
if (!is_dir(dirname($path))) {
    mkdir(dirname($path), 0700, true);
}
$secure = ($_SERVER['HTTPS'] ?? '') !== '';
session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Lax', 'cookie_secure' => $secure, 'use_strict_mode' => true]);

$app = new App(new Books(new Database($path)), $_SESSION);
[$status, $headers, $body] = $app->handle(
    $_SERVER['REQUEST_METHOD'],
    (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH),
    $_GET,
    $_POST,
    $_SERVER['HTTP_AUTHORIZATION'] ?? '',
    (string) file_get_contents('php://input'),
);
if ($app->newSession) {
    session_regenerate_id(true);
}
http_response_code($status);
header("Content-Security-Policy: default-src 'self'; frame-ancestors 'none'; form-action 'self'");
header('X-Content-Type-Options: nosniff');
foreach ($headers as $name => $value) {
    header("$name: $value");
}
echo $body;
