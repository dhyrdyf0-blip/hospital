<?php
declare(strict_types=1);

function hospital_role_labels(): array {
    return ['admin'=>'مدير النظام','doctor'=>'طبيب','reception'=>'استقبال','pharmacist'=>'صيدلي',
        'accountant'=>'محاسب','lab'=>'مختبر','nurse'=>'ممرض','physician_assistant'=>'مساعد طبيب'];
}

/** Shared permission matrix: navigation and server checks use the same module grants. */
function hospital_module_roles(string $module): array {
    return [
        'dashboard'=>array_keys(hospital_role_labels()),
        'clinical_staff'=>['nurse','physician_assistant'],
        'team'=>['doctor'],
        'patients'=>['admin','reception','doctor'],
        'doctors'=>['admin','reception'],
        'departments'=>['admin'],
        'appointments'=>['admin','reception','doctor'],
        'medical_records'=>['admin','doctor'],
        'laboratory'=>['admin','doctor','lab'],
        'pharmacy'=>['admin','pharmacist'],
        'admissions'=>['admin','reception'],
        'billing'=>['admin','accountant','reception'],
        'reports'=>['admin','accountant'],
        'auth'=>['admin'],
        'admin'=>['admin'],
    ][$module] ?? [];
}
function hospital_role_can(string $module, string $role): bool {
    return in_array($role, hospital_module_roles($module), true);
}

/** Runs inside the caller's account-write transaction. The account lock serializes re-saving. */
function hospital_sync_staff_account(PDO $pdo, int $userId): void {
    if (!$pdo->inTransaction()) throw new LogicException('Staff synchronization requires an active transaction.');
    $stmt=$pdo->prepare('SELECT * FROM users WHERE id=? AND archived_at IS NULL FOR UPDATE');
    $stmt->execute([$userId]);$account=$stmt->fetch();
    if (!$account) throw new DomainException('حساب المستخدم غير متاح.');
    if ($account['role']==='doctor') {
        $stmt=$pdo->prepare('SELECT * FROM doctors WHERE user_id=? FOR UPDATE');$stmt->execute([$userId]);$doctor=$stmt->fetch();
        if (!$doctor) {
            $pdo->prepare('INSERT INTO doctors (user_id,department_id,full_name,account_stub) VALUES (?,NULL,?,1)')->execute([$userId,$account['full_name']]);
            audit_mutation($pdo,'create','doctors',(int)$pdo->lastInsertId());
        } elseif ($doctor['archived_at']===null && $doctor['full_name']!==$account['full_name']) {
            $pdo->prepare('UPDATE doctors SET full_name=? WHERE id=?')->execute([$account['full_name'],$doctor['id']]);
            audit_mutation($pdo,'update','doctors',(int)$doctor['id']);
        }
    } elseif (in_array($account['role'],['pharmacist','lab','nurse','physician_assistant'],true)) {
        $stmt=$pdo->prepare('SELECT id FROM staff_profiles WHERE user_id=? FOR UPDATE');$stmt->execute([$userId]);
        if (!$stmt->fetchColumn()) {
            $pdo->prepare('INSERT INTO staff_profiles (user_id) VALUES (?)')->execute([$userId]);
            audit_event($pdo,'create','staff_profiles',(int)$pdo->lastInsertId());
        }
    }
    // A change of role must not delete historical records. Queries gate by current active role.
}

function hospital_eligible_doctors(PDO $pdo): array {
    return $pdo->query("SELECT d.* FROM doctors d
        JOIN users u ON u.id=d.user_id AND u.role='doctor' AND u.is_active=1 AND u.archived_at IS NULL
        JOIN departments dep ON dep.id=d.department_id AND dep.archived_at IS NULL
        JOIN specialties s ON s.id=d.specialty_id AND s.archived_at IS NULL
        WHERE d.archived_at IS NULL ORDER BY d.full_name,d.id")->fetchAll();
}
function hospital_active_doctor(PDO $pdo,int $userId,bool $lock=false): ?array {
    $stmt=$pdo->prepare("SELECT d.* FROM doctors d
        JOIN users u ON u.id=d.user_id AND u.role='doctor' AND u.is_active=1 AND u.archived_at IS NULL
        JOIN departments dep ON dep.id=d.department_id AND dep.archived_at IS NULL
        JOIN specialties s ON s.id=d.specialty_id AND s.archived_at IS NULL
        WHERE d.archived_at IS NULL AND u.id=?".($lock?' FOR UPDATE':''));
    $stmt->execute([$userId]);$row=$stmt->fetch();return $row?:null;
}

/** Doctor account options always carry stable account ids. Legacy matching is never automatic. */
function hospital_doctor_accounts(PDO $pdo): array {
    return $pdo->query("SELECT u.id,u.full_name,u.username,u.is_active,d.id doctor_id,d.archived_at doctor_archived_at,
        d.department_id,d.specialty_id,d.account_stub FROM users u
        LEFT JOIN doctors d ON d.user_id=u.id
        WHERE u.role='doctor' AND u.archived_at IS NULL ORDER BY u.full_name,u.id")->fetchAll();
}
function hospital_staff_profile_options(PDO $pdo,string $table): array {
    if (!in_array($table,['departments','specialties'],true)) throw new InvalidArgumentException('Invalid staff reference');
    return $pdo->query("SELECT id,name FROM `$table` WHERE archived_at IS NULL ORDER BY name,id")->fetchAll();
}
function hospital_staff_reference(PDO $pdo,string $table,string $value,string $label,bool $optional=false): ?int {
    if ($optional && $value==='') return null;
    if (!preg_match('/^[1-9]\d{0,9}$/D',$value)) throw new DomainException('اختر '.$label.' من القائمة.');
    if (!in_array($table,['departments','specialties'],true)) throw new InvalidArgumentException('Invalid staff reference');
    $stmt=$pdo->prepare("SELECT id FROM `$table` WHERE id=? AND archived_at IS NULL FOR UPDATE");$stmt->execute([$value]);
    if (!$stmt->fetchColumn()) throw new DomainException('تعذر العثور على '.$label.' المختار.');
    return (int)$value;
}
function hospital_staff_text(array $input,string $key,int $max): string {
    $v=$input[$key]??'';
    if (!is_string($v) || !preg_match('/^.{0,'.$max.'}$/us',$v) || str_contains($v,"\0")) throw new DomainException('تحقق من البيانات المدخلة.');
    return trim($v);
}

/** Complete a generated profile, or explicitly attach a legacy profile to a pending account.
 * Caller supplies the selected account ID; no free-text identity is accepted.
 */
function hospital_save_doctor_profile(PDO $pdo,array $input,?int $recordId=null): int {
    $accountId=$input['user_id']??'';
    if (!is_string($accountId) || !preg_match('/^[1-9]\d{0,9}$/D',$accountId)) throw new DomainException('اختر حساب طبيب من القائمة.');
    $phone=hospital_staff_text($input,'phone',30);
    $email=hospital_staff_text($input,'email',150);
    $fee=hospital_staff_text($input,'consultation_fee',11) ?: '0';
    if (($email!=='' && !filter_var($email,FILTER_VALIDATE_EMAIL)) || !preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D',$fee)) throw new DomainException('تحقق من البريد الإلكتروني ورسوم المعاينة.');
    $pdo->beginTransaction();
    try {
        $s=$pdo->prepare("SELECT id,full_name FROM users WHERE id=? AND role='doctor' AND is_active=1 AND archived_at IS NULL FOR UPDATE");
        $s->execute([$accountId]);$account=$s->fetch();
        if (!$account) throw new DomainException('الحساب المختار ليس حساب طبيب فعالًا.');
        $department=hospital_staff_reference($pdo,'departments',hospital_staff_text($input,'department_id',10),'القسم');
        $specialty=hospital_staff_reference($pdo,'specialties',hospital_staff_text($input,'specialty_id',10),'التخصص');
        $s=$pdo->prepare('SELECT name FROM specialties WHERE id=?');$s->execute([$specialty]);$specialtyName=$s->fetchColumn();
        $s=$pdo->prepare('SELECT * FROM doctors WHERE user_id=? FOR UPDATE');$s->execute([$accountId]);$linked=$s->fetch();
        if ($linked && $linked['archived_at']!==null) throw new DomainException('ملف الحساب مؤرشف. استعده أولًا من الأرشيف.');
        $doctor=null;
        if ($recordId!==null) {
            $s=$pdo->prepare('SELECT * FROM doctors WHERE id=? AND archived_at IS NULL FOR UPDATE');$s->execute([$recordId]);$doctor=$s->fetch();
            if (!$doctor) throw new DomainException('الملف غير متاح.');
            if ($doctor['user_id']!==null && (int)$doctor['user_id']!==(int)$accountId) throw new DomainException('لا يمكن نقل ملف مربوط إلى حساب آخر.');
            if ($linked && (int)$linked['id']!==$recordId) {
                // An explicit legacy link can retire only a generated, incomplete stub with no references.
                if ($doctor['user_id']!==null || !(int)$linked['account_stub'] || $linked['department_id']!==null || $linked['specialty_id']!==null) throw new DomainException('الحساب مربوط بملف طبيب آخر. اختر حسابًا يحتاج إلى استكمال.');
                foreach (['appointments','medical_records','lab_requests'] as $table) {
                    $s=$pdo->prepare("SELECT id FROM `$table` WHERE doctor_id=? LIMIT 1 FOR UPDATE");$s->execute([$linked['id']]);
                    if ($s->fetchColumn()) throw new DomainException('ملف الحساب مرتبط بسجلات سابقة ويحتاج مراجعة يدوية.');
                }
                $pdo->prepare('UPDATE doctors SET user_id=NULL,archived_at=NOW(),archived_by=? WHERE id=?')->execute([$_SESSION['user_id']??null,$linked['id']]);
                audit_mutation($pdo,'archive','doctors',(int)$linked['id']);
            }
        } elseif ($linked) {
            if (!(int)$linked['account_stub'] && $linked['department_id']!==null && $linked['specialty_id']!==null) throw new DomainException('الحساب مربوط بملف مكتمل بالفعل؛ افتح تعديل الملف من القائمة.');
            $doctor=$linked;
        }
        $values=[(int)$accountId,$department,$account['full_name'],$specialty,$specialtyName,$phone,$email,$fee];
        if ($doctor) {
            $id=(int)$doctor['id'];
            $pdo->prepare('UPDATE doctors SET user_id=?,department_id=?,full_name=?,specialty_id=?,specialization=?,phone=?,email=?,consultation_fee=?,account_stub=0 WHERE id=?')->execute([...$values,$id]);
            audit_mutation($pdo,'update','doctors',$id);
        } else {
            $pdo->prepare('INSERT INTO doctors(user_id,department_id,full_name,specialty_id,specialization,phone,email,consultation_fee) VALUES (?,?,?,?,?,?,?,?)')->execute($values);
            $id=(int)$pdo->lastInsertId();
            audit_mutation($pdo,'create','doctors',$id);
        }
        $pdo->commit();return $id;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** Role-constrained staff dashboard counters: no patient or clinical figures for new undecided roles. */
function hospital_dashboard_counts(PDO $pdo,string $role): array {
    $counts=[];
    if ($role==='admin') {
        $counts['حسابات الدخول (غير المؤرشفة)']=(int)$pdo->query('SELECT COUNT(*) FROM users WHERE archived_at IS NULL')->fetchColumn();
        $counts['سجلات الأطباء (الإجمالي)']=(int)$pdo->query('SELECT COUNT(*) FROM doctors WHERE archived_at IS NULL')->fetchColumn();
        $counts['ملفات الأطباء الجاهزة للحجز']=count(hospital_eligible_doctors($pdo));
        $counts['ملفات الأطباء غير الجاهزة']=$counts['سجلات الأطباء (الإجمالي)']-$counts['ملفات الأطباء الجاهزة للحجز'];
        $counts['ملفات الطاقم الأخرى']=(int)$pdo->query("SELECT COUNT(*) FROM staff_profiles s JOIN users u ON u.id=s.user_id WHERE s.archived_at IS NULL AND u.archived_at IS NULL AND u.role IN ('pharmacist','lab','nurse','physician_assistant')")->fetchColumn();
    }
    foreach (['patients'=>['patients','المرضى'],'appointments'=>['appointments','المواعيد'],'pharmacy'=>['medicines','الأدوية'],'admissions'=>['rooms','الغرف'],'billing'=>['invoices','الفواتير']] as $module=>[$table,$label]) {
        // Physician-specific counts are provided only in the scoped appointments panel.
        if (hospital_role_can($module,$role) && $role!=='doctor') {
            $counts[$label]=(int)$pdo->query("SELECT COUNT(*) FROM `$table` WHERE archived_at IS NULL")->fetchColumn();
        }
    }
    return $counts;
}
