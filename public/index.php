
<?php
error_reporting(E_ALL);
ini_set('display_errors', '1');

// TEMPORARY DEBUG
session_start();
error_log('=== REQUEST: ' . $_SERVER['REQUEST_URI']);
error_log('=== SESSION: ' . json_encode($_SESSION));

define('ROOT_PATH',   dirname(__DIR__));
define('APP_PATH',    ROOT_PATH . '/app');
define('PUBLIC_PATH', __DIR__);

$scheme  = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host    = $_SERVER['HTTP_HOST'] ?? 'localhost';
$script  = dirname($_SERVER['SCRIPT_NAME'] ?? '');
define('BASE_URL', rtrim($scheme . '://' . $host . $script, '/'));

// Test autoloader directly
require ROOT_PATH . '/bootstrap.php';