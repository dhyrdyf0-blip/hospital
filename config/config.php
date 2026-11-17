<?php
declare(strict_types=1);
define('APP_NAME', 'مستشفى الشفاء');
define('BASE_URL', rtrim(getenv('APP_BASE_URL') ?: '/shifa_hospital', '/'));
define('DB_HOST', getenv('DB_HOST') !== false ? getenv('DB_HOST') : '127.0.0.1');
define('DB_NAME', getenv('DB_NAME') !== false ? getenv('DB_NAME') : 'shifa_hospital');
define('DB_USER', getenv('DB_USER') !== false ? getenv('DB_USER') : 'root');
define('DB_PASS', getenv('DB_PASS') !== false ? getenv('DB_PASS') : '');
date_default_timezone_set('Asia/Gaza');
require_once __DIR__.'/../includes/errors.php';
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', '1800');
    session_set_cookie_params(['httponly'=>true, 'samesite'=>'Lax', 'secure'=>!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off']);
    session_start();
}
