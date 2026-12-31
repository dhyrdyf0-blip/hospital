<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
if(getenv('SHIFA_TEST_WRITES')!=='1'||!in_array(getenv('DB_HOST'),['127.0.0.1','localhost'],true))throw new RuntimeException('Disposable loopback required.');
putenv('DB_NAME=hospital_v6_test_'.bin2hex(random_bytes(6)));putenv('APP_INITIAL_ADMIN_PASSWORD=Test!'.bin2hex(random_bytes(12)).'aA0');
require __DIR__.'/../config/config.php';require __DIR__.'/../database/bootstrap.php';
if(!preg_match('/^hospital_v6_test_[a-f0-9]+$/D',DB_NAME))throw new RuntimeException('Unsafe test database.');
$pdo=new PDO('mysql:host='.DB_HOST.';charset=utf8mb4',DB_USER,DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$pdo->exec('CREATE DATABASE `'.DB_NAME.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');$pdo->exec('USE `'.DB_NAME.'`');
function v6check(bool $condition,string $message):void{if(!$condition)throw new RuntimeException('V6 migration: '.$message);}
function v6insert(PDO $pdo,string $sql,array $values=[]):int{$pdo->prepare($sql)->execute($values);return (int)$pdo->lastInsertId();}
try{
 initialize_authentication($pdo);require_once __DIR__.'/../includes/data_management.php';initialize_data_management($pdo);initialize_clinical_workflows($pdo);initialize_dispensing_and_staff_access($pdo);
 v6check((int)$pdo->query('SELECT MAX(version) FROM app_migrations')->fetchColumn()===5,'actual version 5 start');
 $dep=(int)$pdo->query('SELECT id FROM departments ORDER BY id LIMIT 1')->fetchColumn();$admin=(int)$pdo->query("SELECT id FROM users WHERE username='admin'")->fetchColumn();
 $dUser=v6insert($pdo,"INSERT INTO users(full_name,username,password,role) VALUES('Doctor','v6doctor','synthetic','doctor')");
 $d=v6insert($pdo,'INSERT INTO doctors(user_id,department_id,specialty_id,full_name) VALUES(?,?,1,?)',[$dUser,$dep,'Synthetic doctor']);
 $nUser=v6insert($pdo,"INSERT INTO users(full_name,username,password,role) VALUES('Nurse','v6nurse','synthetic','nurse')");
 $staff=v6insert($pdo,'INSERT INTO staff_profiles(user_id,department_id) VALUES(?,?)',[$nUser,$dep]);
 $link=v6insert($pdo,'INSERT INTO clinical_staff_assignments(staff_profile_id,doctor_id) VALUES(?,?)',[$staff,$d]);
 $p=v6insert($pdo,"INSERT INTO patients(patient_number,full_name,gender) VALUES('V6-OLD','Old synthetic patient','male')");
 $a=v6insert($pdo,'INSERT INTO appointments(patient_id,doctor_id,appointment_date,appointment_time) VALUES(?,?,?,?)',[$p,$d,'2098-01-01','09:00']);
 $m=v6insert($pdo,'INSERT INTO medical_records(patient_id,doctor_id,diagnosis,prescription) VALUES(?,?,?,?)',[$p,$d,'Old diagnosis','Old prescription']);
 $n=v6insert($pdo,'INSERT INTO clinical_staff_nursing(appointment_id,patient_id,doctor_id,staff_profile_id,pulse,notes) VALUES(?,?,?,?,?,?)',[$a,$p,$d,$staff,80,'Prior note']);
 $rows=[];foreach(['users'=>$admin,'staff_profiles'=>$staff,'clinical_staff_assignments'=>$link,'patients'=>$p,'doctors'=>$d,'appointments'=>$a,'medical_records'=>$m,'clinical_staff_nursing'=>$n] as $t=>$id){
     $s=$pdo->prepare("SELECT * FROM `$t` WHERE id=?");$s->execute([$id]);$rows[$t]=[$id,$s->fetch()];}
 initialize_database($pdo);v6check((int)$pdo->query('SELECT MAX(version) FROM app_migrations')->fetchColumn()===6,'upgrade marker');
 foreach($rows as $t=>[$id,$before]){$s=$pdo->prepare("SELECT * FROM `$t` WHERE id=?");$s->execute([$id]);$after=$s->fetch();v6check(array_intersect_key($after,$before)===$before,'retained existing '.$t);}
 foreach(['patient_team_assignments','clinical_team_tasks','clinical_team_notifications'] as $t){v6check((int)$pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn()===0,'no guessed '.$t);v6check(in_array($t,backup_tables(),true),'backup inventory '.$t);}
 $pdo->exec('DELETE FROM app_migrations WHERE version=6');initialize_database($pdo);
 v6check((int)$pdo->query('SELECT COUNT(*) FROM app_migrations')->fetchColumn()===6,'idempotent migration retry');
 v6check((int)$pdo->query('SELECT COUNT(*) FROM clinical_staff_nursing')->fetchColumn()===1,'prior notes retained after retry');
 echo "PASS: V5→V6 additive migration preserves existing account, staff link, notes, patient, diagnosis and appointment; no guessed assignments/tasks; backups and retry.\n";
}finally{$pdo->exec('DROP DATABASE `'.DB_NAME.'`');}
