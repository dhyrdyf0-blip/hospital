<?php
require_once __DIR__ . '/config.php';
try {
    $pdo = new PDO(
        'mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4',
        DB_USER, DB_PASS,
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,
         PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,
         PDO::ATTR_EMULATE_PREPARES=>false]
    );
} catch (PDOException $e) {
    http_response_code(500);
    $error_code = 500;
    $error_title = 'تعذر الاتصال بقاعدة البيانات';
    $error_message = 'تأكد من تشغيل MySQL واستيراد قاعدة البيانات، ثم أعد المحاولة.';
    require __DIR__.'/../includes/error.php';
    exit;
}
