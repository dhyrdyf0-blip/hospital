<?php
// Isolated integration test. Requires permission to create/drop a temporary database.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
putenv('DB_NAME=hospital_test_'.bin2hex(random_bytes(6)));
$testInitial='Test!'.bin2hex(random_bytes(12)).'aA0';
putenv('APP_INITIAL_ADMIN_PASSWORD='.$testInitial);
require __DIR__.'/../config/database.php';
function check(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
try {
    check((int)$pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_type="BASE TABLE"')->fetchColumn()===17 + count(backup_tables()) - count(baseline_managed_tables()), 'Expected complete schema.');
    $user = $pdo->query("SELECT * FROM users WHERE username='admin'")->fetch();
    check($user['role']==='admin' && password_verify($testInitial, $user['password']), 'Initial administrator credentials.');
    $hash = password_hash('Changed!Password123', PASSWORD_DEFAULT);
    $pdo->prepare('UPDATE users SET password=? WHERE id=?')->execute([$hash,$user['id']]);
    $pdo->exec("INSERT INTO departments(name) VALUES('Preserved department')");
    initialize_database($pdo);
    check($pdo->query("SELECT password FROM users WHERE username='admin'")->fetchColumn()===$hash, 'Existing password must remain unchanged.');
    check((int)$pdo->query('SELECT COUNT(*) FROM departments')->fetchColumn()===7, 'Existing records must remain unchanged.');
    check((int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn()===1, 'Repeated startup must not duplicate users.');
    // Simulate retry before migration marker was committed.
    $pdo->exec('DELETE FROM app_migrations');
    initialize_database($pdo);
    check($pdo->query("SELECT password FROM users WHERE username='admin'")->fetchColumn()===$hash, 'Retry must preserve password.');
    check((int)$pdo->query('SELECT COUNT(*) FROM departments')->fetchColumn()===7, 'Retry must not duplicate seed data.');
    $secret = 'PRIVATE_SUBMITTED_VALUE_'.bin2hex(random_bytes(8));
    $pdo->prepare('INSERT INTO departments(name) VALUES(?)')->execute([$secret]);
    try {
        $pdo->prepare('INSERT INTO departments(name) VALUES(?)')->execute([$secret]);
        throw new RuntimeException('Expected duplicate-key error.');
    } catch (PDOException $error) {
        $message = operation_error($error, 'تعذر الحفظ.');
        check(str_contains($message, 'رقم التتبع'), 'Error needs correlation ID.');
        $log = file_get_contents(error_log_directory().'/errors-'.gmdate('Y-m-d').'.jsonl');
        check(!str_contains($log, $secret), 'Log must not contain submitted values.');
        check(str_contains($log, '1062') && str_contains($log, 'trace'), 'Log needs diagnostic details.');
    }
    echo "PASS: fresh schema, hashed admin, idempotence, interrupted retry, preserved data/password, safe detailed logging.\n";
} finally {
    $pdo->exec('DROP DATABASE `'.DB_NAME.'`');
}
