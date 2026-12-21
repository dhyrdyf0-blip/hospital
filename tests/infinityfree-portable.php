<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require __DIR__.'/../config/database.php';
function insist(bool $ok, string $description): void {
    if (!$ok) throw new RuntimeException($description);
}
insist($pdo->query("SELECT setting_value FROM app_settings WHERE setting_key='audit_backend'")->fetchColumn()==='php','PHP audit mode');
insist((int)$pdo->query("SELECT COUNT(*) FROM app_migrations")->fetchColumn()===3, 'All three migrations');
insist((int)$pdo->query("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='VIEW'")->fetchColumn()===0, 'No views');
insist((int)$pdo->query("SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()")->fetchColumn()===0, 'No triggers');
$_SESSION['user_id']=(int)$pdo->query("SELECT id FROM users WHERE username='admin'")->fetchColumn();
$_SESSION['name']='Test actor';
insist((int)$pdo->query("SELECT must_change_password FROM users WHERE username='admin'")->fetchColumn()===1,'First login must rotate password');
$name='Audit fixture '.bin2hex(random_bytes(5));
$pdo->beginTransaction();
$pdo->prepare('INSERT INTO departments(name) VALUES(?)')->execute([$name]);
$id=(int)$pdo->lastInsertId();
audit_mutation($pdo,'create','departments',$id);
$pdo->commit();
archive_record($pdo,'departments',$id);
$check=$pdo->prepare('SELECT COUNT(*) FROM departments WHERE id=? AND archived_at IS NULL');
$check->execute([$id]);insist((int)$check->fetchColumn()===0,'Archive hides row');
archive_record($pdo,'departments',$id,true);
$check->execute([$id]);insist((int)$check->fetchColumn()===1,'Restore returns row');
$pdo->beginTransaction();
audit_mutation($pdo,'update','departments',$id);
$pdo->rollBack();
$events=$pdo->prepare("SELECT action FROM audit_events WHERE entity='departments' AND record_id=? AND actor_id=? ORDER BY id");
$events->execute([$id,$_SESSION['user_id']]);
insist($events->fetchAll(PDO::FETCH_COLUMN)===['create','archive','restore'],'Real actor, correct actions, atomic rollback');
initialize_database($pdo);
insist((int)$pdo->query("SELECT COUNT(*) FROM users")->fetchColumn()===1,'Startup does not duplicate admin');
echo "PASS: portable bootstrap, no views or triggers, strong first login and atomic create/archive/restore audit.\n";
