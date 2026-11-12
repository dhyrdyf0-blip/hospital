<?php
declare(strict_types=1);
define('APP_NAME', 'مستشفى الشفاء');
define('BASE_URL', '/shifa_hospital');
define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'shifa_hospital');
define('DB_USER', 'root');
define('DB_PASS', '');
date_default_timezone_set('Asia/Gaza');
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly'=>true, 'samesite'=>'Lax', 'secure'=>!empty($_SERVER['HTTPS'])]);
    session_start();
}
