<?php
declare(strict_types=1);
define('APP_NAME', 'نَسَق | مدار الرعاية');
define('APP_TAGLINE', 'نظام إدارة الرعاية الصحية');
// Put credentials in config/local.php on the server only, or use environment variables.
$localFile=__DIR__.'/local.php';
$local=is_file($localFile) ? require $localFile : [];
if (!is_array($local)) throw new RuntimeException('Invalid local configuration.');
$setting=static function(string $key, string $fallback='') use ($local): string {
    $env=getenv($key);
    $value=$env !== false ? $env : ($local[$key] ?? $fallback);
    if (!is_string($value)) throw new RuntimeException('Invalid application setting.');
    return $value;
};
define('BASE_URL', rtrim($setting('APP_BASE_URL', '/shifa_hospital'), '/'));
if (BASE_URL !== '' && !preg_match('~^/[A-Za-z0-9_/-]+$~D', BASE_URL)) throw new RuntimeException('Invalid base URL path.');
define('DB_HOST', $setting('DB_HOST', '127.0.0.1'));
define('DB_NAME', $setting('DB_NAME', 'shifa_hospital'));
define('DB_USER', $setting('DB_USER', 'root'));
define('DB_PASS', $setting('DB_PASS'));
define('APP_INITIAL_ADMIN_PASSWORD', $setting('APP_INITIAL_ADMIN_PASSWORD'));
unset($setting, $local, $localFile);
date_default_timezone_set('Asia/Gaza');
require_once __DIR__.'/../includes/errors.php';
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.gc_maxlifetime', '1800');
    session_set_cookie_params(['httponly'=>true, 'samesite'=>'Lax', 'secure'=>!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off']);
    session_start();
}
