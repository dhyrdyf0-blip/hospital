<?php
require_once __DIR__.'/config.php';
require_once __DIR__.'/../database/bootstrap.php';
$options = [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false];
if (!preg_match('/^[a-zA-Z0-9_]+$/D', DB_NAME)) throw new RuntimeException('Invalid database name configuration.');
$setupStage = 'connect';
try {
    try {
        $pdo = new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4', DB_USER, DB_PASS, $options);
    } catch (PDOException $error) {
        if ((int)($error->errorInfo[1] ?? 0) !== 1049) throw $error;
        $pdo = new PDO('mysql:host='.DB_HOST.';charset=utf8mb4', DB_USER, DB_PASS, $options);
        $pdo->exec('CREATE DATABASE IF NOT EXISTS `'.DB_NAME.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $pdo->exec('USE `'.DB_NAME.'`');
    }
    $setupStage = 'initialize';
    initialize_database($pdo);
    $setupStage = 'audit-session';
    $pdo->exec('SET @app_audit_suspended=0,@app_actor_id=NULL,@app_actor_name=NULL');
} catch (Throwable $error) {
    // Temporary bootstrap diagnosis for the hosting owner. Never save error text,
    // credentials, queries or any application data, and never display it on a page.
    if (PHP_SAPI !== 'cli') {
        try {
            $reason = $error->getMessage() === 'Set a unique initial administrator password before first launch.'
                ? 'initial-admin-password-rejected' : 'bootstrap-failed';
            $status = json_encode([
                'stage'=>$setupStage, 'reason'=>$reason, 'type'=>get_class($error),
                'driver_code'=>$error instanceof PDOException ? ($error->errorInfo[1] ?? null) : null,
                'file'=>basename($error->getFile()), 'line'=>$error->getLine(),
            ], JSON_THROW_ON_ERROR);
            @file_put_contents(__DIR__.'/setup-status.php', '<?php exit; ?>'.PHP_EOL.$status.PHP_EOL, LOCK_EX);
        } catch (Throwable $diagnosticError) {
            // Preserve the normal generic error page if the directory is unwritable.
        }
    }
    show_error_page(503, log_application_error($error));
}
