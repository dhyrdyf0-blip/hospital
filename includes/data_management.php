<?php
function baseline_managed_tables(): array {
    return ['users','departments','patients','doctors','lab_tests','medicines','rooms','appointments','medical_records','lab_requests','admissions','invoices','payments'];
}
// The original tables are used for the historical v3 bootstrap and trigger count.
function managed_tables(): array {
    return ['users','departments','specialties','patients','doctors','staff_profiles','lab_tests','medicines','rooms','appointments','visits','medical_records','lab_requests','admissions','invoices','payments'];
}
// Dependent, immutable line/movement records are included in backup/restore,
// but are not separately archivable. Dependency order matters.
function backup_tables(): array {
    return array_merge(managed_tables(), ['prescriptions','prescription_items','medicine_stock_movements','invoice_items',
        'clinical_staff_assignments','clinical_staff_nursing','clinical_staff_preparations',
        'patient_team_assignments','clinical_team_tasks','clinical_team_notifications']);
}
function managed_table_sql(string $table): string {
    if (!in_array($table, managed_tables(), true)) throw new InvalidArgumentException('Invalid table.');
    return '`' . $table . '`';
}
function audit_mutation(PDO $pdo, string $action, string $table, int $id): void {
    if (!in_array($table, managed_tables(), true) || $id < 1) throw new InvalidArgumentException('Invalid audit target.');
    if (!$pdo->inTransaction()) throw new LogicException('Mutation audit requires the same transaction.');
    $backend = $pdo->query("SELECT setting_value FROM app_settings WHERE setting_key='audit_backend'")->fetchColumn();
    if ($backend === 'php') {
        audit_event($pdo, $action, $table, $id);
    } elseif ($backend === false) {
        // Legacy deployments must still have all of their original audit triggers.
        $legacy = (int)$pdo->query("SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND LEFT(TRIGGER_NAME,6)='audit_'")->fetchColumn();
        if ($legacy !== 3 * count(baseline_managed_tables())) throw new RuntimeException('Legacy audit triggers are missing; refusing an unaudited write.');
    } else {
        throw new RuntimeException('Unknown audit backend.');
    }
}
function managed_modules(): array {
    return ['patients'=>'patients','doctors'=>'doctors','departments'=>'departments','appointments'=>'appointments','medical_records'=>'medical_records','laboratory'=>'lab_requests','pharmacy'=>'medicines','admissions'=>'admissions','billing'=>'invoices','auth'=>'users','staff_profiles'=>'staff_profiles','specialties'=>'specialties','visits'=>'visits'];
}
function audit_event(PDO $pdo, string $action, string $entity, ?int $id=null): void {
    $pdo->prepare('INSERT INTO audit_events(actor_id,actor_name,action,entity,record_id) VALUES(?,?,?,?,?)')->execute([$_SESSION['user_id'] ?? null,$_SESSION['name'] ?? null,$action,$entity,$id]);
}
function security_epoch(PDO $pdo): string { return (string)$pdo->query("SELECT setting_value FROM app_settings WHERE setting_key='security_epoch'")->fetchColumn(); }
function initialize_data_management(PDO $pdo): void {
    if ($pdo->query('SELECT version FROM app_migrations WHERE version=3')->fetchColumn()) return;
    $lock='hospital_data_'.substr(hash('sha256',DB_NAME),0,40);
    $s=$pdo->prepare('SELECT GET_LOCK(?,30)');$s->execute([$lock]);
    if ((int)$s->fetchColumn()!==1) throw new RuntimeException('Data migration lock unavailable.');
    try {
        if ($pdo->query('SELECT version FROM app_migrations WHERE version=3')->fetchColumn()) return;
        $pdo->exec('CREATE TABLE IF NOT EXISTS audit_events (id BIGINT AUTO_INCREMENT PRIMARY KEY,actor_id INT NULL,actor_name VARCHAR(150) NULL,action VARCHAR(32) NOT NULL,entity VARCHAR(64) NOT NULL,record_id INT NULL,occurred_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,INDEX(occurred_at)) ENGINE=InnoDB');
        $pdo->exec('CREATE TABLE IF NOT EXISTS app_settings (setting_key VARCHAR(64) PRIMARY KEY,setting_value VARCHAR(255) NOT NULL) ENGINE=InnoDB');
        $pdo->prepare("INSERT IGNORE INTO app_settings VALUES('security_epoch',?)")->execute([bin2hex(random_bytes(16))]);
        $existingTriggers = $pdo->query("SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND LEFT(TRIGGER_NAME, 6)='audit_'")->fetchColumn();
        if ((int)$existingTriggers > 0) throw new RuntimeException('Partially applied legacy audit migration; use a fresh database or complete migration on a compatible host.');
        foreach (baseline_managed_tables() as $table) {
            if (!$pdo->query("SHOW COLUMNS FROM `$table` LIKE 'archived_at'")->fetch()) $pdo->exec("ALTER TABLE `$table` ADD archived_at DATETIME NULL, ADD archived_by INT NULL, ADD INDEX(archived_at)");
        }
        $pdo->beginTransaction();
        try {
            $pdo->exec("INSERT IGNORE INTO app_settings(setting_key,setting_value) VALUES('audit_backend','php')");
            $pdo->exec('INSERT INTO app_migrations(version) VALUES(3)');
            $pdo->commit();
        } catch (Throwable $error) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $error;
        }
    } finally { $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]); }
}
function archive_record(PDO $pdo,string $table,int $id,bool $restore=false): void {
    if (!in_array($table,managed_tables(),true)) throw new InvalidArgumentException('Invalid table.');
    $pdo->beginTransaction();
    try {
        if ($table==='users') {
            $admins=$pdo->query("SELECT id FROM `users` WHERE archived_at IS NULL AND (role='admin' AND is_active=1) ORDER BY id FOR UPDATE")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array((int)($_SESSION['user_id'] ?? 0),array_map('intval',$admins),true)) throw new DomainException('صلاحية الإدارة غير متاحة.');
            if ($id===(int)$_SESSION['user_id']) throw new DomainException('لا يمكن أرشفة حسابك الحالي.');
        }
        $s=$pdo->prepare("SELECT * FROM `$table` WHERE id=? FOR UPDATE");$s->execute([$id]);$row=$s->fetch();
        if (!$row || ($restore ? $row['archived_at']===null : $row['archived_at']!==null)) throw new DomainException('السجل غير موجود بالحالة المطلوبة.');
        $parents=[
            'doctors'=>['department_id'=>'departments','user_id'=>'users','specialty_id'=>'specialties'],
            'staff_profiles'=>['department_id'=>'departments','user_id'=>'users'],
            'rooms'=>['department_id'=>'departments'],
            'visits'=>['appointment_id'=>'appointments','patient_id'=>'patients','doctor_id'=>'doctors'],
            'appointments'=>['patient_id'=>'patients','doctor_id'=>'doctors'],
            'medical_records'=>['patient_id'=>'patients','doctor_id'=>'doctors','visit_id'=>'visits'],
            'lab_requests'=>['patient_id'=>'patients','doctor_id'=>'doctors','test_id'=>'lab_tests','visit_id'=>'visits'],
            'admissions'=>['patient_id'=>'patients','room_id'=>'rooms'],
            'invoices'=>['patient_id'=>'patients'],'payments'=>['invoice_id'=>'invoices']
        ];
        require_once __DIR__.'/prescriptions.php';
        hospital_prescription_archive_guard($pdo,$table,$id,$restore);
        if ($restore) {
            foreach ($parents[$table] ?? [] as $field=>$parent) {
                if ($row[$field]===null) continue;
                $s=$pdo->prepare("SELECT id FROM `$parent` WHERE archived_at IS NULL AND id=? FOR UPDATE");$s->execute([$row[$field]]);
                if (!$s->fetchColumn()) throw new DomainException('يجب استعادة السجلات المرتبطة أولًا.');
            }
        } else {
            foreach ($parents as $child=>$links) foreach ($links as $field=>$parent) {
                if ($parent!==$table) continue;
                $s=$pdo->prepare("SELECT id FROM `$child` WHERE archived_at IS NULL AND `$field`=? LIMIT 1 FOR UPDATE");$s->execute([$id]);
                if ($s->fetchColumn()) throw new DomainException('السجل مرتبط ببيانات نشطة. أرشف السجلات التابعة أولًا أو احتفظ بالسجل الحالي.');
            }
            if ($table==='invoices' && (float)$row['paid_amount']>0) throw new DomainException('لا يمكن أرشفة فاتورة لها مدفوعات.');
        }
        if ($table==='admissions' && $row['status']==='admitted') {
            $s=$pdo->prepare('SELECT status FROM `rooms` WHERE archived_at IS NULL AND (id=?) FOR UPDATE');$s->execute([$row['room_id']]);$status=$s->fetchColumn();
            if ($restore && $status!=='available') throw new DomainException('لا يمكن استعادة التنويم: الغرفة غير متاحة.');
        }
        $pdo->prepare("UPDATE `$table` SET archived_at=".($restore?'NULL':'NOW()').",archived_by=? WHERE id=?")->execute([$restore?null:($_SESSION['user_id'] ?? null),$id]);
        audit_mutation($pdo, $restore ? 'restore' : 'archive', $table, $id);
        if ($table==='admissions' && $row['status']==='admitted') {
            $s=$pdo->prepare("SELECT COUNT(*) FROM `admissions` WHERE archived_at IS NULL AND (room_id=? AND status='admitted')");$s->execute([$row['room_id']]);
            if ($restore || ($status==='occupied' && (int)$s->fetchColumn()===0)) {
                $pdo->prepare('UPDATE rooms SET status=? WHERE id=?')->execute([$restore?'occupied':'available',$row['room_id']]);
                audit_mutation($pdo, 'update', 'rooms', (int)$row['room_id']);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); throw $e; }
}
