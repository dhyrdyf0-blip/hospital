<?php
// Simulate upgrading an actual version-4 schema, not just booting a fresh database.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
if (getenv('SHIFA_TEST_WRITES') !== '1' || !in_array(getenv('DB_HOST'), ['127.0.0.1','localhost'], true)) {
    throw new RuntimeException('Requires an isolated disposable loopback database.');
}
putenv('DB_NAME=hospital_v5_test_'.bin2hex(random_bytes(6)));
putenv('APP_INITIAL_ADMIN_PASSWORD=Test!'.bin2hex(random_bytes(12)).'aA0');
require __DIR__.'/../config/config.php';
require __DIR__.'/../database/bootstrap.php';
if (!preg_match('/^hospital_v5_test_[a-f0-9]+$/D', DB_NAME)) throw new RuntimeException('Unsafe test database.');
$pdo=new PDO('mysql:host='.DB_HOST.';charset=utf8mb4', DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES=>false]);
$pdo->exec('CREATE DATABASE `'.DB_NAME.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$pdo->exec('USE `'.DB_NAME.'`');
function v5_check(bool $condition,string $message): void {
    if (!$condition) throw new RuntimeException('V5 migration: '.$message);
}
function v5_insert(PDO $pdo,string $sql,array $values):int {
    $pdo->prepare($sql)->execute($values);return (int)$pdo->lastInsertId();
}
try {
    initialize_authentication($pdo);
    require_once __DIR__.'/../includes/data_management.php';
    initialize_data_management($pdo);
    initialize_clinical_workflows($pdo);
    v5_check((int)$pdo->query('SELECT MAX(version) FROM app_migrations')->fetchColumn()===4,'Start at version 4');
    $admin=(int)$pdo->query("SELECT id FROM users WHERE username='admin'")->fetchColumn();
    $hash=(string)$pdo->query("SELECT password FROM users WHERE id=".$admin)->fetchColumn();
    $department=(int)$pdo->query('SELECT id FROM departments ORDER BY id LIMIT 1')->fetchColumn();
    $password=password_hash('Synthetic!'.bin2hex(random_bytes(12)).'A7',PASSWORD_DEFAULT);
    $doctorUser=v5_insert($pdo,'INSERT INTO users(full_name,username,password,role) VALUES(?,?,?,?)',['Legacy fixture doctor','v5-doctor',$password,'doctor']);
    $doctor=v5_insert($pdo,'INSERT INTO doctors(user_id,department_id,specialty_id,full_name) VALUES(?,?,?,?)',[$doctorUser,$department,1,'Legacy fixture doctor']);
    $nurse=v5_insert($pdo,'INSERT INTO users(full_name,username,password,role) VALUES(?,?,?,?)',['Legacy fixture nurse','v5-nurse',$password,'nurse']);
    $staff=v5_insert($pdo,'INSERT INTO staff_profiles(user_id,department_id) VALUES(?,?)',[$nurse,$department]);
    $patient=v5_insert($pdo,'INSERT INTO patients(patient_number,full_name,gender) VALUES(?,?,?)',['V5-ONLY-FIXTURE','Legacy synthetic patient','male']);
    $medicine=v5_insert($pdo,'INSERT INTO medicines(name,quantity,dispensing_unit) VALUES(?,?,?)',['Legacy synthetic medicine',8,'unit']);
    $record=v5_insert($pdo,'INSERT INTO medical_records(patient_id,doctor_id,diagnosis) VALUES(?,?,?)',[$patient,$doctor,'Legacy synthetic note']);
    $rx=v5_insert($pdo,"INSERT INTO prescriptions(medical_record_id,patient_id,doctor_id,status,created_by,approved_by,dispensed_by,approved_at,dispensed_at) VALUES(?,?,?,'dispensed',?,?,?,NOW(),NOW())",
        [$record,$patient,$doctor,$doctorUser,$doctorUser,$admin]);
    $item=v5_insert($pdo,'INSERT INTO prescription_items(prescription_id,medicine_id,medicine_name,quantity,dispensing_unit) VALUES(?,?,?,?,?)',[$rx,$medicine,'Legacy synthetic medicine',2,'unit']);
    $movement=v5_insert($pdo,'INSERT INTO medicine_stock_movements(prescription_item_id,medicine_id,quantity,dispensing_unit,quantity_before,quantity_after,actor_id) VALUES(?,?,?,?,?,?,?)',[$item,$medicine,2,'unit',10,8,$admin]);
    $retained=[];
    foreach (['users'=>$admin,'staff_profiles'=>$staff,'patients'=>$patient,'doctors'=>$doctor,'medicines'=>$medicine,'medical_records'=>$record,'prescriptions'=>$rx,'prescription_items'=>$item,'medicine_stock_movements'=>$movement] as $table=>$id) {
        $stmt=$pdo->prepare("SELECT * FROM `$table` WHERE id=?");$stmt->execute([$id]);$retained[$table]=[$id,$stmt->fetch()];
    }
    initialize_dispensing_and_staff_access($pdo);
    v5_check((int)$pdo->query('SELECT MAX(version) FROM app_migrations')->fetchColumn()===5,'Upgrade marker');
    foreach ($retained as $table=>[$id,$before]) {
        $stmt=$pdo->prepare("SELECT * FROM `$table` WHERE id=?");$stmt->execute([$id]);$after=$stmt->fetch();
        v5_check(is_array($after) && array_intersect_key($after,$before)===$before,'Existing row preserved: '.$table);
    }
    v5_check($pdo->query("SELECT password FROM users WHERE id=".$admin)->fetchColumn()===$hash,'Administrator password not changed');
    foreach (['clinical_staff_assignments','clinical_staff_nursing','clinical_staff_preparations'] as $table) {
        v5_check((int)$pdo->query("SELECT COUNT(*) FROM `$table`")->fetchColumn()===0,'No fabricated legacy assignments or clinical notes');
        v5_check(in_array($table, backup_tables(),true),'New data included in signed backup inventory');
    }
    // Emulate a DDL interruption after schema changes but before the version marker.
    $pdo->exec('DELETE FROM app_migrations WHERE version=5');
    initialize_dispensing_and_staff_access($pdo);
    v5_check((int)$pdo->query('SELECT COUNT(*) FROM app_migrations')->fetchColumn()===5,'Repeated v5 completes once');
    v5_check((int)$pdo->query("SELECT quantity FROM medicines WHERE id=".$medicine)->fetchColumn()===8,'Migration never dispenses stock');
    v5_check((int)$pdo->query('SELECT COUNT(*) FROM medicine_stock_movements')->fetchColumn()===1,'No repeated stock movement');
    echo "PASS: version-4 upgrade preserves nine linked rows, password, completed dispensing and stock; new staff tables, backup inventory and interrupted migration retry.\n";
} finally {
    $pdo->exec('DROP DATABASE `'.DB_NAME.'`');
}
