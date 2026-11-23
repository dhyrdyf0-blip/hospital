<?php
require_once __DIR__.'/config.php';
require_once __DIR__.'/../database/bootstrap.php';
$options = [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false];
if (!preg_match('/^[a-zA-Z0-9_]+$/D', DB_NAME)) throw new RuntimeException('Invalid database name configuration.');
try {
    try {
        $pdo = new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4', DB_USER, DB_PASS, $options);
    } catch (PDOException $error) {
        if ((int)($error->errorInfo[1] ?? 0) !== 1049) throw $error;
        $pdo = new PDO('mysql:host='.DB_HOST.';charset=utf8mb4', DB_USER, DB_PASS, $options);
        $pdo->exec('CREATE DATABASE IF NOT EXISTS `'.DB_NAME.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $pdo->exec('USE `'.DB_NAME.'`');
    }
    initialize_database($pdo);
    $pdo->exec('SET @app_audit_suspended=0,@app_actor_id=NULL,@app_actor_name=NULL');
} catch (Throwable $error) {
    show_error_page(503, log_application_error($error));
}
