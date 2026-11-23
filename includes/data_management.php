<?php
function managed_tables(): array {
    return ['users','departments','patients','doctors','lab_tests','medicines','rooms','appointments','medical_records','lab_requests','admissions','invoices','payments'];
}
function managed_modules(): array {
    return ['patients'=>'patients','doctors'=>'doctors','departments'=>'departments','appointments'=>'appointments','medical_records'=>'medical_records','laboratory'=>'lab_requests','pharmacy'=>'medicines','admissions'=>'admissions','billing'=>'invoices','auth'=>'users'];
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
        foreach (managed_tables() as $table) {
            if (!$pdo->query("SHOW COLUMNS FROM `$table` LIKE 'archived_at'")->fetch()) $pdo->exec("ALTER TABLE `$table` ADD archived_at DATETIME NULL, ADD archived_by INT NULL, ADD INDEX(archived_at)");
            $pdo->exec("CREATE OR REPLACE VIEW active_$table AS SELECT * FROM `$table` WHERE archived_at IS NULL");
            foreach (['INSERT'=>'NEW','UPDATE'=>'NEW','DELETE'=>'OLD'] as $event=>$row) {
                $name='audit_'.$table.'_'.strtolower($event);
                $exists=$pdo->prepare('SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND TRIGGER_NAME=?');$exists->execute([$name]);
                if ($exists->fetchColumn()) continue;
                $action=$event==='UPDATE' ? "CASE WHEN OLD.archived_at IS NULL AND NEW.archived_at IS NOT NULL THEN 'archive' WHEN OLD.archived_at IS NOT NULL AND NEW.archived_at IS NULL THEN 'restore' ELSE 'update' END" : "'".($event==='INSERT'?'create':'delete')."'";
                $pdo->exec("CREATE TRIGGER `$name` AFTER $event ON `$table` FOR EACH ROW BEGIN IF COALESCE(@app_audit_suspended,0)=0 THEN INSERT INTO audit_events(actor_id,actor_name,action,entity,record_id) VALUES(@app_actor_id,@app_actor_name,$action,'$table',$row.id); END IF; END");
            }
        }
        $pdo->exec('INSERT INTO app_migrations(version) VALUES(3)');
    } finally { $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]); }
}
function archive_record(PDO $pdo,string $table,int $id,bool $restore=false): void {
    if (!in_array($table,managed_tables(),true)) throw new InvalidArgumentException('Invalid table.');
    $pdo->beginTransaction();
    try {
        if ($table==='users') {
            $admins=$pdo->query("SELECT id FROM active_users WHERE role='admin' AND is_active=1 ORDER BY id FOR UPDATE")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array((int)($_SESSION['user_id'] ?? 0),array_map('intval',$admins),true)) throw new DomainException('صلاحية الإدارة غير متاحة.');
            if ($id===(int)$_SESSION['user_id']) throw new DomainException('لا يمكن أرشفة حسابك الحالي.');
        }
        $s=$pdo->prepare("SELECT * FROM `$table` WHERE id=? FOR UPDATE");$s->execute([$id]);$row=$s->fetch();
        if (!$row || ($restore ? $row['archived_at']===null : $row['archived_at']!==null)) throw new DomainException('السجل غير موجود بالحالة المطلوبة.');
        $parents=[
            'doctors'=>['department_id'=>'departments','user_id'=>'users'],
            'appointments'=>['patient_id'=>'patients','doctor_id'=>'doctors'],
            'medical_records'=>['patient_id'=>'patients','doctor_id'=>'doctors'],
            'lab_requests'=>['patient_id'=>'patients','doctor_id'=>'doctors','test_id'=>'lab_tests'],
            'admissions'=>['patient_id'=>'patients','room_id'=>'rooms'],
            'invoices'=>['patient_id'=>'patients'],'payments'=>['invoice_id'=>'invoices']
        ];
        if ($restore) {
            foreach ($parents[$table] ?? [] as $field=>$parent) {
                if ($row[$field]===null) continue;
                $s=$pdo->prepare("SELECT id FROM active_$parent WHERE id=? FOR UPDATE");$s->execute([$row[$field]]);
                if (!$s->fetchColumn()) throw new DomainException('يجب استعادة السجلات المرتبطة أولًا.');
            }
        } else {
            foreach ($parents as $child=>$links) foreach ($links as $field=>$parent) {
                if ($parent!==$table) continue;
                $s=$pdo->prepare("SELECT id FROM active_$child WHERE `$field`=? LIMIT 1 FOR UPDATE");$s->execute([$id]);
                if ($s->fetchColumn()) throw new DomainException('السجل مرتبط ببيانات نشطة. أرشف السجلات التابعة أولًا أو احتفظ بالسجل الحالي.');
            }
            if ($table==='invoices' && (float)$row['paid_amount']>0) throw new DomainException('لا يمكن أرشفة فاتورة لها مدفوعات.');
        }
        if ($table==='admissions' && $row['status']==='admitted') {
            $s=$pdo->prepare('SELECT status FROM active_rooms WHERE id=? FOR UPDATE');$s->execute([$row['room_id']]);$status=$s->fetchColumn();
            if ($restore && $status!=='available') throw new DomainException('لا يمكن استعادة التنويم: الغرفة غير متاحة.');
        }
        $pdo->prepare("UPDATE `$table` SET archived_at=".($restore?'NULL':'NOW()').",archived_by=? WHERE id=?")->execute([$restore?null:($_SESSION['user_id'] ?? null),$id]);
        if ($table==='admissions' && $row['status']==='admitted') {
            $s=$pdo->prepare("SELECT COUNT(*) FROM active_admissions WHERE room_id=? AND status='admitted'");$s->execute([$row['room_id']]);
            if ($restore || ($status==='occupied' && (int)$s->fetchColumn()===0)) $pdo->prepare('UPDATE rooms SET status=? WHERE id=?')->execute([$restore?'occupied':'available',$row['room_id']]);
        }
        $pdo->commit();
    } catch (Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); throw $e; }
}
