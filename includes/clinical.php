<?php
declare(strict_types=1);
require_once __DIR__.'/patient_team.php';

function clinical_modules(): array {
    return ['appointments'=>hospital_module_roles('appointments'),
            'medical_records'=>hospital_module_roles('medical_records'),
            'laboratory'=>hospital_module_roles('laboratory')];
}

function clinical_id($value): int {
    if (!is_string($value) && !is_int($value)) return 0;
    return (int)(filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]]) ?: 0);
}

function clinical_doctor(PDO $pdo, bool $lock=false): ?array {
    if (($_SESSION['role'] ?? '') !== 'doctor') return null;
    $doctor=hospital_active_doctor($pdo,(int)$_SESSION['user_id'],$lock);
    if (!$doctor) throw new DomainException('حساب الطبيب غير مربوط بملف طبيب مكتمل وفعال. يرجى مراجعة مسؤول النظام.');
    return $doctor;
}

function clinical_require_doctor(PDO $pdo): ?array {
    try { return clinical_doctor($pdo); }
    catch (DomainException $error) { render_error(403,'ملف الطبيب غير مكتمل',$error->getMessage()); }
}

/** Doctor views and mutations never assign a different physician. */
function clinical_authorize_doctor(PDO $pdo, int $doctorId, bool $lock=false): void {
    $doctor=clinical_doctor($pdo,$lock);
    if ($doctor && (int)$doctor['id']!==$doctorId) {
        throw new DomainException('هذا السجل مخصص لطبيب آخر ولا يمكن تعديله أو بدء زيارته من حسابك.');
    }
}

function clinical_eligible_doctor(PDO $pdo,int $id,bool $lock=false): bool {
    $s=$pdo->prepare("SELECT user_id FROM doctors WHERE archived_at IS NULL AND id=?".($lock?' FOR UPDATE':''));
    $s->execute([$id]);$userId=(int)$s->fetchColumn();
    if (!$userId) return false;
    $doctor=hospital_active_doctor($pdo,$userId,$lock);
    return $doctor && (int)$doctor['id']===$id;
}

/** No string names, no inferred relationship. Match the actual visit and appointment IDs. */
function clinical_visit(PDO $pdo,int $id,bool $lock=false): array {
    $s=$pdo->prepare("SELECT v.*,a.status appointment_status,a.appointment_date,a.appointment_time,
            p.full_name patient,p.patient_number,d.full_name doctor
        FROM visits v JOIN appointments a ON a.id=v.appointment_id
        JOIN patients p ON p.id=v.patient_id JOIN doctors d ON d.id=v.doctor_id
        WHERE v.id=? AND v.archived_at IS NULL AND a.archived_at IS NULL
        AND p.archived_at IS NULL AND d.archived_at IS NULL
        AND a.patient_id=v.patient_id AND a.doctor_id=v.doctor_id".($lock?' FOR UPDATE':''));
    $s->execute([$id]);$visit=$s->fetch();
    if (!$visit) throw new DomainException('الزيارة غير موجودة أو لم تعد مرتبطة بموعد صالح.');
    if ($visit['appointment_status']==='cancelled') throw new DomainException('لا يمكن متابعة زيارة لموعد ملغى.');
    clinical_authorize_doctor($pdo,(int)$visit['doctor_id'],$lock);
    return $visit;
}

function clinical_appointment(PDO $pdo,int $id,bool $lock=false): array {
    $s=$pdo->prepare("SELECT a.*,p.full_name patient,p.patient_number,d.full_name doctor
        FROM appointments a JOIN patients p ON p.id=a.patient_id
        JOIN doctors d ON d.id=a.doctor_id WHERE a.archived_at IS NULL
        AND p.archived_at IS NULL AND d.archived_at IS NULL AND a.id=?".($lock?' FOR UPDATE':''));
    $s->execute([$id]);$appointment=$s->fetch();
    if (!$appointment) throw new DomainException('الموعد غير موجود أو لم يعد متاحًا.');
    clinical_authorize_doctor($pdo,(int)$appointment['doctor_id'],$lock);
    return $appointment;
}

function clinical_start_visit(PDO $pdo,int $appointmentId): int {
    if (!in_array($_SESSION['role'] ?? '', ['admin','doctor'],true)) throw new DomainException('بدء الزيارة متاح للطبيب المكلّف أو المسؤول.');
    $pdo->beginTransaction();
    try {
        $appointment=clinical_appointment($pdo,$appointmentId,true);
        if ($appointment['status']==='cancelled') throw new DomainException('لا يمكن بدء زيارة لموعد ملغى.');
        $s=$pdo->prepare('SELECT * FROM visits WHERE appointment_id=? FOR UPDATE');$s->execute([$appointmentId]);$visit=$s->fetch();
        if ($visit) {
            if ($visit['archived_at']!==null) throw new DomainException('زيارة هذا الموعد مؤرشفة. راجع المسؤول لاستعادتها.');
            if ((int)$visit['patient_id']!==(int)$appointment['patient_id'] || (int)$visit['doctor_id']!==(int)$appointment['doctor_id']) {
                throw new DomainException('تعارض بيانات الزيارة مع الموعد. راجع المسؤول.');
            }
            $pdo->commit();
            return (int)$visit['id'];
        }
        if ($appointment['status']!=='scheduled') throw new DomainException('لا يمكن إنشاء زيارة جديدة لموعد مكتمل.');
        if (!clinical_eligible_doctor($pdo,(int)$appointment['doctor_id'],true)) throw new DomainException('ملف الطبيب غير مكتمل أو الحساب غير فعال؛ أكمل الربط قبل بدء الزيارة.');
        $pdo->prepare('INSERT INTO visits(appointment_id,patient_id,doctor_id) VALUES(?,?,?)')
            ->execute([$appointmentId,$appointment['patient_id'],$appointment['doctor_id']]);
        $id=(int)$pdo->lastInsertId();
        audit_mutation($pdo,'create','visits',$id);
        $pdo->commit();return $id;
    } catch(Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

function clinical_record(PDO $pdo,string $module,int $id,bool $lock=false): array {
    $table=record_edit_definitions()[$module]['table'];
    $s=$pdo->prepare("SELECT * FROM `$table` WHERE archived_at IS NULL AND id=?".($lock?' FOR UPDATE':''));
    $s->execute([$id]);$record=$s->fetch();
    if (!$record) throw new DomainException('السجل غير موجود أو لم يعد متاحًا.');
    clinical_authorize_doctor($pdo,(int)$record['doctor_id'],$lock);
    return $record;
}

function clinical_patient_access(PDO $pdo,int $patientId): bool {
    $s=$pdo->prepare('SELECT id FROM patients WHERE id=? AND archived_at IS NULL');$s->execute([$patientId]);
    if (!$s->fetchColumn()) return false;
    $doctor=clinical_doctor($pdo);
    if (!$doctor) return true; // role restricted by page; reception is demographic-only
    $doctorId=(int)$doctor['id'];
    if(patient_team_current($pdo,$patientId,$doctorId))return true;
    // At least one assignment for this patient; direct medical-record/lab creation remains an explicit patient choice.
    foreach (['appointments','medical_records','lab_requests'] as $table) {
        $s=$pdo->prepare("SELECT id FROM `$table` WHERE patient_id=? AND doctor_id=? AND archived_at IS NULL LIMIT 1");
        $s->execute([$patientId,$doctorId]);if ($s->fetchColumn()) return true;
    }
    return false;
}

/** Server-side immutable choices are authoritative; hidden inputs are only transport. */
function clinical_form_values(PDO $pdo,string $module,array $fields,array $input,?array $current=null): array {
    $doctor=clinical_doctor($pdo,true);
    $visit=null;
    $visitId=$current ? (int)($current['visit_id']??0) : clinical_id($input['visit_id']??'');
    if ((!$current && isset($input['visit_id']) && $input['visit_id']!=='' && !$visitId) ||
        ($current && isset($input['visit_id']) && (string)$input['visit_id']!==(string)($current['visit_id']??''))) {
        throw new DomainException('سياق الزيارة غير صالح.');
    }
    if ($visitId) {
        if (!$current && !in_array($_SESSION['role']??'',['admin','doctor'],true)) throw new DomainException('سياق الزيارة مخصص للطبيب أو المسؤول.');
        if ($module==='appointments') throw new DomainException('سياق الزيارة غير صالح لهذا النموذج.');
        $visit=clinical_visit($pdo,$visitId,true);
        foreach (['patient_id','doctor_id'] as $field) {
            if (isset($input[$field]) && (string)$input[$field] !== (string)$visit[$field]) throw new DomainException('لا يمكن تغيير المريض أو الطبيب المرتبط بالزيارة.');
            if ($current && (int)$current[$field] !== (int)$visit[$field]) throw new DomainException('بيانات السجل لا تطابق الزيارة. راجع المسؤول.');
            $input[$field]=(string)$visit[$field];
        }
    }
    if ($doctor) {
        if (isset($input['doctor_id']) && (string)$input['doctor_id']!== (string)$doctor['id']) throw new DomainException('لا يمكنك اختيار طبيب آخر؛ يُستخدم طبيب حسابك تلقائيًا.');
        $input['doctor_id']=(string)$doctor['id'];
    }
    $values=validate_form_fields($pdo,$fields,$input);
    lock_form_references($pdo,$fields,$values);
    // Existing legacy links may be reviewed, but creating or changing assignments
    // requires a complete linked account. Never link a legacy doctor by guessing.
    if (!$current || (int)$values['doctor_id'] !== (int)$current['doctor_id'] || $doctor) {
        if (!clinical_eligible_doctor($pdo,(int)$values['doctor_id'],true)) throw new DomainException('اختر طبيبًا مرتبطًا بحساب فعال وملف مكتمل.');
    }
    if ($module==='appointments' && $current) {
        $s=$pdo->prepare('SELECT id FROM visits WHERE appointment_id=? FOR UPDATE');
        $s->execute([$current['id']]);
        if ($s->fetchColumn() && ((int)$values['patient_id']!==(int)$current['patient_id'] ||
                (int)$values['doctor_id']!==(int)$current['doctor_id'] || $values['status']==='cancelled')) {
            throw new DomainException('بدأت زيارة لهذا الموعد؛ لا يمكن تغيير المريض أو الطبيب أو إلغاء الموعد.');
        }
    }
    if ($module==='medical_records' && !$current && $visitId) {
        $s=$pdo->prepare('SELECT id FROM medical_records WHERE visit_id=? FOR UPDATE');
        $s->execute([$visitId]);
        if ($s->fetchColumn()) throw new DomainException('يوجد سجل طبي لهذه الزيارة بالفعل؛ افتح السجل القائم.');
    }
    if ($visitId) $values['visit_id']=$visitId;
    return $values;
}

/** Called inside transaction after validation. Prescription operations share the record save. */
function clinical_write_record(PDO $pdo,string $module,array $fields,array $input,?array $current=null): int {
    $values=clinical_form_values($pdo,$module,$fields,$input,$current);
    $table=record_edit_definitions()[$module]['table'];
    if($module==='medical_records'){
        if($current&&((int)$current['patient_id']!==(int)$values['patient_id']||(int)$current['doctor_id']!==(int)$values['doctor_id'])){
            $s=$pdo->prepare('SELECT id FROM clinical_team_tasks WHERE medical_record_id=? LIMIT 1 FOR UPDATE');$s->execute([$current['id']]);
            if($s->fetchColumn())throw new DomainException('السجل مرتبط بمهام فريق؛ لا يمكن نقل المريض أو الطبيب.');
        }
        if(($_SESSION['role']??'')==='doctor')patient_team_apply($pdo,(int)$values['patient_id'],(int)$values['doctor_id'],$input);
    }
    if ($current) {
        $assignments=implode(',',array_map(static fn($field)=>"`$field`=?",array_keys($values)));
        $pdo->prepare("UPDATE `$table` SET $assignments WHERE id=?")->execute([...array_values($values),$current['id']]);
        $id=(int)$current['id'];audit_mutation($pdo,'update',$table,$id);
    } else {
        $columns=implode(',',array_keys($values));$markers=implode(',',array_fill(0,count($values),'?'));
        $pdo->prepare("INSERT INTO `$table` ($columns) VALUES ($markers)")->execute(array_values($values));
        $id=(int)$pdo->lastInsertId();audit_mutation($pdo,'create',$table,$id);
    }
    if ($module==='medical_records') save_record_prescription($pdo,$id,$input);
    return $id;
}

function clinical_create_post(string $module): never {
    global $pdo;
    require_role(clinical_modules()[$module]);verify_csrf();
    $fields=create_definitions()[$module]['fields'];
    $visitId=clinical_id($_POST['visit_id']??'');
    $return=$module.'/create.php'.($visitId&&$module!=='appointments'?'?visit_id='.$visitId:'');
    try {
        $pdo->beginTransaction();
        clinical_write_record($pdo,$module,$fields,$_POST);
        $pdo->commit();
        flash('تمت إضافة السجل بنجاح.');
        redirect($visitId&&$module!=='appointments'?'appointments/visit.php?id='.$visitId:$module.'/index.php');
    } catch(Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        if ($module==='medical_records') {
            // Only bounded input values are preserved in this short-lived session.
            $rx=hospital_rx_recovery($_POST);
            if ($rx!==null) $_SESSION['clinical_rx_recovery'][$return]=$rx;
        }
        preserve_form_failure($return,$fields,$error instanceof DomainException?$error->getMessage():operation_error($error,'تعذرت الإضافة. راجع البيانات وأعد المحاولة.'));
    }
}

function clinical_select_options(PDO $pdo,array $spec,string $field,?array $current=null): array {
    if ($spec[1]==='enum')return $spec[2];
    $rows=$spec[2]==='doctors'?hospital_eligible_doctors($pdo):
        $pdo->query('SELECT * FROM '.managed_table_sql($spec[2]).' WHERE archived_at IS NULL ORDER BY '.$spec[3].',id')->fetchAll();
    $options=[];
    foreach($rows as $row)$options[(int)$row['id']]=($spec[2]==='patients'?$row['patient_number'].' — ':'').$row[$spec[3]];
    // Legacy doctor shown for the current record only (cannot select for a new one).
    if ($spec[2]==='doctors' && $current && !isset($options[(int)$current['doctor_id']])) {
        $s=$pdo->prepare('SELECT full_name FROM doctors WHERE id=? AND archived_at IS NULL');$s->execute([$current['doctor_id']]);
        $name=$s->fetchColumn();if ($name!==false)$options[(int)$current['doctor_id']]=$name.' (سجل سابق، يحتاج استكمال الملف)';
    }
    return $options;
}

function clinical_fixed_label(PDO $pdo,string $field,int $id): string {
    $table=$field==='doctor_id'?'doctors':'patients';
    $s=$pdo->prepare("SELECT full_name FROM `$table` WHERE id=? AND archived_at IS NULL");$s->execute([$id]);
    return (string)($s->fetchColumn()?:'غير متاح');
}
