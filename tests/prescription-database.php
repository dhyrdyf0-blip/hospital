<?php
// Isolated synthetic database. No production DB_NAME is used; require explicit testing authorization.
declare(strict_types=1);
if (PHP_SAPI!=='cli') {http_response_code(403);exit;}
if (getenv('SHIFA_TEST_WRITES')!=='1'||!in_array(getenv('DB_HOST'),['127.0.0.1','localhost'],true)) throw new RuntimeException('Requires a disposable loopback test environment.');
putenv('DB_NAME=hospital_prescription_test_'.bin2hex(random_bytes(6)));
putenv('APP_INITIAL_ADMIN_PASSWORD=Test!'.bin2hex(random_bytes(12)).'aA0');
require __DIR__.'/../config/database.php';
require_once __DIR__.'/../includes/staff.php';
require_once __DIR__.'/../includes/prescriptions.php';
$checks=0;
function rx_expect(bool $ok,string $name):void {global $checks;if(!$ok)throw new RuntimeException('Prescription check failed: '.$name);$checks++;}
function rx_rejected(callable $operation,string $name):void {try {$operation();}catch(DomainException $e){rx_expect(true,$name);return;}throw new RuntimeException('Expected rejection: '.$name);}
function rx_session(int $id,string $role):void {$_SESSION=['user_id'=>$id,'name'=>'Synthetic QA '.$role,'role'=>$role];}
function rx_insert(PDO $pdo,string $sql,array $args=[]):int {$pdo->prepare($sql)->execute($args);return (int)$pdo->lastInsertId();}
function rx_submit(PDO $pdo,int $record,array $medicine,array $quantities,string $action):void {
    $pdo->beginTransaction();
    try {save_record_prescription($pdo,$record,['rx_form'=>'1','rx_medicine'=>$medicine,'rx_quantity'=>$quantities,'rx_action'=>$action]);$pdo->commit();}
    catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function rx_qty(PDO $pdo,int $id):int {$s=$pdo->prepare('SELECT quantity FROM medicines WHERE id=?');$s->execute([$id]);return (int)$s->fetchColumn();}
try {
    // Repeated initialization must preserve data and units.
    $admin=(int)$pdo->query("SELECT id FROM users WHERE username='admin'")->fetchColumn();
    rx_session($admin,'admin');
    $d1=rx_insert($pdo,"INSERT INTO users(full_name,username,password,role) VALUES('QA Doctor 1','qa_rx_doctor1','test-hash','doctor')");
    $d2=rx_insert($pdo,"INSERT INTO users(full_name,username,password,role) VALUES('QA Doctor 2','qa_rx_doctor2','test-hash','doctor')");
    $pharmacist=rx_insert($pdo,"INSERT INTO users(full_name,username,password,role) VALUES('QA Pharmacist','qa_rx_pharmacist','test-hash','pharmacist')");
    $department=(int)$pdo->query('SELECT id FROM departments ORDER BY id LIMIT 1')->fetchColumn();
    $specialty=(int)$pdo->query('SELECT id FROM specialties ORDER BY id LIMIT 1')->fetchColumn();
    $doctor1=rx_insert($pdo,"INSERT INTO doctors(user_id,department_id,specialty_id,full_name) VALUES(?,?,?,'QA Doctor 1')",[$d1,$department,$specialty]);
    $doctor2=rx_insert($pdo,"INSERT INTO doctors(user_id,department_id,specialty_id,full_name) VALUES(?,?,?,'QA Doctor 2')",[$d2,$department,$specialty]);
    $patient=rx_insert($pdo,"INSERT INTO patients(patient_number,full_name,gender) VALUES('QA-RX-1','Synthetic patient','male')");
    $record=rx_insert($pdo,"INSERT INTO medical_records(patient_id,doctor_id,diagnosis,prescription) VALUES(?,?,'Synthetic diagnosis','Original free text')",[$patient,$doctor1]);
    $legacy=rx_insert($pdo,"INSERT INTO medicines(name,quantity) VALUES('QA medicine no known unit',10)");
    $m1=rx_insert($pdo,"INSERT INTO medicines(name,quantity,dispensing_unit) VALUES('QA medicine A',10,'قرص')");
    $m2=rx_insert($pdo,"INSERT INTO medicines(name,quantity,dispensing_unit) VALUES('QA medicine B',2,'عبوة')");
    rx_session($d1,'doctor');
    rx_rejected(fn()=>rx_submit($pdo,$record,[(string)$legacy],['1'],'approve'),'medicine missing unit');
    rx_expect(hospital_rx_get($pdo,$record)===null,'failed approval creates no prescription');
    rx_rejected(fn()=>hospital_set_medicine_unit($pdo,$legacy,'قرص'),'doctor cannot change stock unit');
    rx_session($pharmacist,'pharmacist');hospital_set_medicine_unit($pdo,$legacy,'قرص');
    rx_expect(rx_qty($pdo,$legacy)===10,'unit setting preserves quantity');
    rx_rejected(fn()=>hospital_set_medicine_unit($pdo,$legacy,'عبوة'),'nonempty inventory unit change blocked');
    rx_rejected(fn()=>rx_submit($pdo,$record,[(string)$m1],['1'],'approve'),'pharmacist cannot create clinical prescription');
    rx_session($d2,'doctor');
    rx_rejected(fn()=>rx_submit($pdo,$record,[(string)$m1],['1'],'approve'),'another doctor cannot prescribe for record');
    rx_session($d1,'doctor');
    rx_submit($pdo,$record,[(string)$m1,(string)$m2],['3','4'],'draft');
    $rx=hospital_rx_get($pdo,$record);$id=(int)$rx['id'];
    rx_expect($rx['status']==='draft','draft status');
    rx_expect(rx_qty($pdo,$m1)===10&&rx_qty($pdo,$m2)===2,'draft does not deduct stock');
    rx_expect((int)$pdo->query("SELECT COUNT(*) FROM prescriptions WHERE status='approved'")->fetchColumn()===0,'draft absent from approved queue');
    rx_session($pharmacist,'pharmacist');rx_rejected(fn()=>hospital_dispense_prescription($pdo,$id),'cannot dispense draft');
    rx_session($d1,'doctor');rx_submit($pdo,$record,[(string)$m1,(string)$m2],['3','4'],'approve');
    rx_expect((int)hospital_rx_get($pdo,$record)['id']===$id&&hospital_rx_get($pdo,$record)['status']==='approved','approval keeps one record');
    rx_expect(rx_qty($pdo,$m1)===10&&rx_qty($pdo,$m2)===2,'approval leaves stock unchanged');
    rx_expect((int)$pdo->query("SELECT COUNT(*) FROM prescriptions WHERE status='approved'")->fetchColumn()===1,'approved queue includes prescription');
    rx_expect((int)$pdo->query('SELECT COUNT(*) FROM prescription_items')->fetchColumn()===2,'exact approved items');
    rx_rejected(fn()=>rx_submit($pdo,$record,[(string)$m1],['1'],'approve'),'immutable approved items');
    rx_rejected(fn()=>hospital_dispense_prescription($pdo,$id),'doctor cannot dispense');
    rx_session($admin,'admin');
    $pdo->beginTransaction();try {rx_rejected(fn()=>hospital_prescription_archive_guard($pdo,'medical_records',$record,false),'archive blocked for open prescription');rx_rejected(fn()=>hospital_prescription_archive_guard($pdo,'medicines',$m1,false),'medicine archive blocked');}finally{$pdo->rollBack();}
    // SQL enforces immutable parent context, even if direct admin edit tries to reassign the doctor.
    try {$pdo->prepare('UPDATE medical_records SET doctor_id=? WHERE id=?')->execute([$doctor2,$record]);throw new RuntimeException('Expected context foreign key rejection.');}catch(PDOException $e){rx_expect(($e->errorInfo[0]??'')==='23000','immutable prescription context');}
    rx_session($pharmacist,'pharmacist');
    rx_rejected(fn()=>hospital_dispense_prescription($pdo,$id),'insufficient second medicine');
    rx_expect(rx_qty($pdo,$m1)===10&&rx_qty($pdo,$m2)===2,'no partial deduction on shortage');
    rx_expect((int)$pdo->query('SELECT COUNT(*) FROM medicine_stock_movements')->fetchColumn()===0&&hospital_rx_get($pdo,$record)['status']==='approved','no movement or status change on shortage');
    $pdo->prepare('UPDATE medicines SET quantity=5 WHERE id=?')->execute([$m2]);
    rx_expect(hospital_dispense_prescription($pdo,$id),'successful dispense');
    rx_expect(rx_qty($pdo,$m1)===7&&rx_qty($pdo,$m2)===1,'exact stock update');
    rx_expect(hospital_rx_get($pdo,$record)['status']==='dispensed','dispensed status');
    rx_expect(!hospital_dispense_prescription($pdo,$id),'repeat dispense is idempotent');
    rx_expect(rx_qty($pdo,$m1)===7&&rx_qty($pdo,$m2)===1,'no duplicate deduction');
    $moves=$pdo->query('SELECT medicine_id,quantity,quantity_before,quantity_after,actor_id FROM medicine_stock_movements ORDER BY medicine_id')->fetchAll();
    rx_expect(count($moves)===2&&(int)$moves[0]['quantity_before']===10&&(int)$moves[0]['quantity_after']===7&&(int)$moves[1]['quantity_before']===5&&(int)$moves[1]['quantity_after']===1&&(int)$moves[0]['actor_id']===$pharmacist,'movement records preserve quantities and actor');
    rx_expect((int)$pdo->query("SELECT COUNT(*) FROM audit_events WHERE entity='prescriptions' AND action='dispense'")->fetchColumn()===1,'one dispensing audit event');
    rx_session($d1,'doctor');rx_rejected(fn()=>hospital_cancel_prescription($pdo,$record),'cannot cancel dispensed prescription');
    $second=rx_insert($pdo,"INSERT INTO medical_records(patient_id,doctor_id,diagnosis,prescription) VALUES(?,?,'QA second','Original free text')",[$patient,$doctor1]);
    rx_submit($pdo,$second,[(string)$m1],['1'],'approve');$secondId=(int)hospital_rx_get($pdo,$second)['id'];
    hospital_cancel_prescription($pdo,$second);rx_expect(hospital_rx_get($pdo,$second)['status']==='cancelled','approved prescription can be cancelled before dispensing');
    rx_session($pharmacist,'pharmacist');rx_rejected(fn()=>hospital_dispense_prescription($pdo,$secondId),'cancelled prescription cannot dispense');
    initialize_database($pdo);
    rx_expect(rx_qty($pdo,$m1)===7&&hospital_rx_get($pdo,$record)['status']==='dispensed','migration rerun retains prescription and stock');
    rx_expect($pdo->query('SELECT prescription FROM medical_records WHERE id='.(int)$record)->fetchColumn()==='Original free text','legacy notes preserved');
    echo "PASS: $checks structured prescription, account authorization, units, stock and migration checks.\n";
} finally {$pdo->exec('DROP DATABASE `'.DB_NAME.'`');}
