<?php
declare(strict_types=1);
require_once __DIR__.'/patient_team.php';

/** This module deliberately never grants the broad patient/appointment/medical-record routes. */
function clinical_staff_roles(): array { return ['nurse','physician_assistant']; }
function clinical_staff_id($raw): int {
    return is_int($raw)||is_string($raw) ? (int)(filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]])?:0) : 0;
}

/** Administrative writes reuse existing account profiles; no second staff identity. */
function clinical_staff_save_assignments(PDO $pdo,int $profileId,array $input): void {
    if (!$pdo->inTransaction()) throw new LogicException('Staff assignment write requires a transaction.');
    $q=$pdo->prepare("SELECT s.id,s.user_id,u.role FROM staff_profiles s JOIN users u ON u.id=s.user_id
        WHERE s.id=? AND s.archived_at IS NULL AND u.archived_at IS NULL
        AND u.role IN ('nurse','physician_assistant') FOR UPDATE");
    $q->execute([$profileId]);$profile=$q->fetch();
    if (!$profile) throw new DomainException('ملف الطاقم غير متاح.');
    $department=hospital_staff_reference($pdo,'departments',hospital_staff_text($input,'department_id',10),'القسم');
    $raw=$input['doctor_ids']??null;
    if (!is_array($raw)||!array_is_list($raw)||!$raw||count($raw)>200) throw new DomainException('اختر طبيبًا واحدًا على الأقل من القسم.');
    $ids=[];
    foreach($raw as $value){$id=clinical_staff_id($value);if(!$id)throw new DomainException('اختيار الطبيب غير صحيح.');$ids[$id]=$id;}
    $ids=array_values($ids);sort($ids,SORT_NUMERIC);
    $s=$pdo->prepare("SELECT d.id FROM doctors d JOIN users u ON u.id=d.user_id AND u.role='doctor' AND u.is_active=1 AND u.archived_at IS NULL
        JOIN departments dep ON dep.id=d.department_id AND dep.archived_at IS NULL
        JOIN specialties sp ON sp.id=d.specialty_id AND sp.archived_at IS NULL
        WHERE d.id=? AND d.department_id=? AND d.archived_at IS NULL FOR UPDATE");
    foreach($ids as $id){$s->execute([$id,$department]);if(!$s->fetchColumn())throw new DomainException('كل الأطباء المختارين يجب أن يكونوا فعالين ومكتملين في القسم نفسه.');}
    $contact=array_key_exists('contact_phone',$input)?hospital_staff_text($input,'contact_phone',30):null;
    if($contact!==null && $contact!=='' && !preg_match('/^[0-9+() .-]+$/D',$contact))throw new DomainException('تحقق من رقم التواصل.');
    if($contact===null)$pdo->prepare('UPDATE staff_profiles SET department_id=? WHERE id=?')->execute([$department,$profileId]);
    else $pdo->prepare('UPDATE staff_profiles SET department_id=?,contact_phone=? WHERE id=?')->execute([$department,$contact?:null,$profileId]);
    // No history-bearing assignment row is deleted. Deselection revokes its access immediately.
    $pdo->prepare('UPDATE clinical_staff_assignments SET is_active=0,updated_at=NOW() WHERE staff_profile_id=? AND is_active=1')->execute([$profileId]);
    $up=$pdo->prepare('INSERT INTO clinical_staff_assignments(staff_profile_id,doctor_id) VALUES (?,?) ON DUPLICATE KEY UPDATE is_active=1,updated_at=NOW()');
    foreach($ids as $id)$up->execute([$profileId,$id]);
    audit_event($pdo,'update','staff_profiles',$profileId);
    audit_event($pdo,'assign','clinical_staff_assignments',$profileId);
}

/** Bound to the session's actual account and current active role, as well as its configured department.
 * All eligibility reads can be locked for a mutation, including account, department, doctor and link rows.
 */
function clinical_staff_scope(PDO $pdo,bool $lock=false): array {
    $userId=(int)($_SESSION['user_id']??0);
    $role=(string)($_SESSION['role']??'');
    if (!$userId || !in_array($role,clinical_staff_roles(),true)) throw new DomainException('لا تتوفر صلاحية طاقم الرعاية.');
    if ($lock&&!$pdo->inTransaction()) throw new LogicException('Scoped write requires a transaction.');
    $suffix=$lock?' FOR UPDATE':'';
    $q=$pdo->prepare("SELECT s.id,s.department_id FROM staff_profiles s JOIN users u ON u.id=s.user_id
        JOIN departments dep ON dep.id=s.department_id AND dep.archived_at IS NULL
        WHERE s.user_id=? AND u.role=? AND u.archived_at IS NULL AND u.is_active=1 AND s.archived_at IS NULL".$suffix);
    $q->execute([$userId,$role]);$profile=$q->fetch();
    if (!$profile) return ['profile_id'=>0,'doctors'=>[],'role'=>$role];
    $q=$pdo->prepare("SELECT d.id,d.full_name FROM clinical_staff_assignments a
        JOIN doctors d ON d.id=a.doctor_id AND d.archived_at IS NULL AND d.department_id=?
        JOIN users u ON u.id=d.user_id AND u.role='doctor' AND u.is_active=1 AND u.archived_at IS NULL
        JOIN specialties sp ON sp.id=d.specialty_id AND sp.archived_at IS NULL
        WHERE a.staff_profile_id=? AND a.is_active=1 ORDER BY d.id".$suffix);
    $q->execute([$profile['department_id'],$profile['id']]);
    return ['profile_id'=>(int)$profile['id'],'doctors'=>$q->fetchAll(),'role'=>$role];
}
function clinical_staff_doctor_ids(array $scope): array { return array_map('intval',array_column($scope['doctors'],'id')); }
function clinical_staff_sql_ids(array $ids): string {
    return $ids?implode(',',array_map('intval',$ids)):'0'; // exclusively server-derived integers
}
function clinical_staff_patient_predicate(array $scope,string $alias='p'): string {
    if ($alias!=='p') throw new InvalidArgumentException('Invalid patient alias.');
    return patient_team_scope_sql($scope,'p.id');
}
function clinical_staff_patient(PDO $pdo,array $scope,int $patientId,bool $lock=false): array {
    $q=$pdo->prepare('SELECT p.id,p.patient_number,p.full_name,p.gender,p.birth_date,p.phone FROM patients p WHERE p.id=? AND p.archived_at IS NULL AND '
        .clinical_staff_patient_predicate($scope).($lock?' FOR UPDATE':''));
    $q->execute([$patientId]);$row=$q->fetch();
    if (!$row) throw new DomainException('المريض غير متاح ضمن اختصاص أطبائك.');
    return $row;
}
function clinical_staff_appointment(PDO $pdo,array $scope,int $appointmentId,bool $lock=false): array {
    $list=clinical_staff_sql_ids(clinical_staff_doctor_ids($scope));
    $q=$pdo->prepare("SELECT a.*,p.full_name patient,p.patient_number,d.full_name doctor FROM appointments a
        JOIN patients p ON p.id=a.patient_id AND p.archived_at IS NULL
        JOIN doctors d ON d.id=a.doctor_id AND d.archived_at IS NULL
        WHERE a.id=? AND a.archived_at IS NULL AND a.doctor_id IN ($list) AND ".patient_team_scope_sql($scope,'a.patient_id','a.doctor_id').($lock?' FOR UPDATE':''));
    $q->execute([$appointmentId]);$row=$q->fetch();
    if (!$row) throw new DomainException('الموعد غير متاح ضمن اختصاص أطبائك.');
    return $row;
}

/** Assistant scheduling does not permit clinical completion, identity change, or cancelling
 * a visit already started. A new booking is only for a patient already assigned to that physician.
 */
function clinical_staff_schedule(PDO $pdo,array $input,?int $appointmentId=null): int {
    $pdo->beginTransaction();
    try{
        $scope=clinical_staff_scope($pdo,true);
        if ($scope['role']!=='physician_assistant')throw new DomainException('حجز وتنظيم المواعيد مخصص لمساعد الطبيب.');
        $current=$appointmentId===null?null:clinical_staff_appointment($pdo,$scope,$appointmentId,true);
        $patient=$current?(int)$current['patient_id']:clinical_staff_id($input['patient_id']??null);
        $doctor=$current?(int)$current['doctor_id']:clinical_staff_id($input['doctor_id']??null);
        if(!in_array($doctor,clinical_staff_doctor_ids($scope),true))throw new DomainException('اختر طبيبًا ضمن التعيينات الخاصة بك.');
        // Validate the actual existing patient-to-physician relationship, not a submitted dropdown.
        $selectedScope=$scope;$selectedScope['doctors']=[['id'=>$doctor]];
        clinical_staff_patient($pdo,$selectedScope,$patient,true);
        if($current&&($current['status']!=='scheduled'||(isset($input['patient_id'])&&clinical_staff_id($input['patient_id'])!==$patient)
            ||(isset($input['doctor_id'])&&clinical_staff_id($input['doctor_id'])!==$doctor)))
            throw new DomainException('يمكن تعديل موعد محجوز فقط دون تغيير المريض أو الطبيب.');
        if($current){
            $q=$pdo->prepare('SELECT id FROM visits WHERE appointment_id=? FOR UPDATE');$q->execute([$appointmentId]);
            if($q->fetchColumn())throw new DomainException('بدأت الزيارة ولا يمكن للمساعد تغيير الموعد.');
        }
        $date=hospital_staff_text($input,'appointment_date',10);$time=hospital_staff_text($input,'appointment_time',5);
        if(!preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D',$date,$m)||!checkdate((int)$m[2],(int)$m[3],(int)$m[1])||(int)$m[1]<1000
            ||!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$time))throw new DomainException('تحقق من تاريخ ووقت الموعد.');
        $status=$input['status']??'scheduled';
        if (!is_string($status)||!in_array($status,$current?['scheduled','cancelled']:['scheduled'],true))throw new DomainException('لا يمكن للمساعد إكمال زيارة طبية.');
        $notes=hospital_staff_text($input,'notes',3000);
        if($current){
            $pdo->prepare('UPDATE appointments SET appointment_date=?,appointment_time=?,status=?,notes=? WHERE id=?')->execute([$date,$time,$status,$notes,$appointmentId]);
            $id=$appointmentId;audit_mutation($pdo,'update','appointments',$id);
        }else{
            $pdo->prepare("INSERT INTO appointments(patient_id,doctor_id,appointment_date,appointment_time,status,notes) VALUES(?,?,?,?,'scheduled',?)")->execute([$patient,$doctor,$date,$time,$notes]);
            $id=(int)$pdo->lastInsertId();audit_mutation($pdo,'create','appointments',$id);
        }
        $pdo->commit();return $id;
    }catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
}
function clinical_staff_number(array $input,string $key,int $max,bool $decimal=false): ?string {
    $value=$input[$key]??'';
    if($value==='')return null;
    if(!is_string($value)||!preg_match($decimal?'/^\d{1,3}(?:\.\d)?$/D':'/^\d{1,3}$/D',$value)||(float)$value<0||(float)$value>$max)
        throw new DomainException('تحقق من تنسيق وقيمة العلامة الحيوية.');
    return $value;
}
/** The only nursing write path. Numeric validation is structural, not a diagnosis. */
function clinical_staff_record_nursing(PDO $pdo,int $appointmentId,array $input): int {
    $pdo->beginTransaction();
    try{
        $scope=clinical_staff_scope($pdo,true);
        if($scope['role']!=='nurse')throw new DomainException('تسجيل التمريض متاح للممرض فقط.');
        $a=clinical_staff_appointment($pdo,$scope,$appointmentId,true);
        if($a['status']==='cancelled')throw new DomainException('لا يمكن تسجيل التمريض لموعد ملغى.');
        $v=[clinical_staff_number($input,'temperature',100,true),clinical_staff_number($input,'pulse',500),
            clinical_staff_number($input,'respiratory_rate',500),clinical_staff_number($input,'bp_systolic',500),
            clinical_staff_number($input,'bp_diastolic',500),clinical_staff_number($input,'oxygen_saturation',100,true)];
        if(($v[3]===null)!==($v[4]===null))throw new DomainException('أدخل رقمي ضغط الدم معًا أو اتركهما فارغين.');
        $notes=hospital_staff_text($input,'notes',3000);
        if($notes===''&&!array_filter($v,static fn($x)=>$x!==null))throw new DomainException('أدخل علامة حيوية أو ملاحظة تمريضية.');
        $pdo->prepare('INSERT INTO clinical_staff_nursing(appointment_id,patient_id,doctor_id,staff_profile_id,temperature,pulse,respiratory_rate,bp_systolic,bp_diastolic,oxygen_saturation,notes) VALUES(?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$appointmentId,$a['patient_id'],$a['doctor_id'],$scope['profile_id'],...$v,$notes?:null]);
        $id=(int)$pdo->lastInsertId();audit_event($pdo,'create','clinical_staff_nursing',$id);$pdo->commit();return $id;
    }catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
}
function clinical_staff_prepare(PDO $pdo,int $appointmentId,array $input): int {
    $pdo->beginTransaction();
    try{
        $scope=clinical_staff_scope($pdo,true);
        if($scope['role']!=='physician_assistant')throw new DomainException('تجهيز ملف الزيارة متاح لمساعد الطبيب فقط.');
        $a=clinical_staff_appointment($pdo,$scope,$appointmentId,true);
        if($a['status']!=='scheduled')throw new DomainException('تجهيز الملف متاح للمواعيد المحجوزة فقط.');
        $reason=hospital_staff_text($input,'patient_reason',1000);$notes=hospital_staff_text($input,'notes',3000);
        $ready=$input['documents_ready']??'0';
        if(!is_string($ready)||!in_array($ready,['0','1'],true))throw new DomainException('حالة الأوراق غير صالحة.');
        $pdo->prepare('INSERT INTO clinical_staff_preparations(appointment_id,patient_id,doctor_id,staff_profile_id,patient_reason,documents_ready,notes) VALUES(?,?,?,?,?,?,?)')
            ->execute([$appointmentId,$a['patient_id'],$a['doctor_id'],$scope['profile_id'],$reason?:null,(int)$ready,$notes?:null]);
        $id=(int)$pdo->lastInsertId();audit_event($pdo,'create','clinical_staff_preparations',$id);$pdo->commit();return $id;
    }catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
}

/** Caller must have already authorized this exact appointment/visit; never select by patient alone. */
function clinical_staff_entries(PDO $pdo,array $appointment,string $kind): array {
    $table=['nursing'=>'clinical_staff_nursing','preparations'=>'clinical_staff_preparations'][$kind]??null;
    if(!$table)throw new InvalidArgumentException('Unknown clinical staff entry.');
    $s=$pdo->prepare("SELECT n.*,u.full_name author FROM `$table` n JOIN staff_profiles sp ON sp.id=n.staff_profile_id
        JOIN users u ON u.id=sp.user_id WHERE n.appointment_id=? AND n.patient_id=? AND n.doctor_id=? ORDER BY n.id DESC LIMIT 100");
    $s->execute([$appointment['appointment_id']??$appointment['id'],$appointment['patient_id'],$appointment['doctor_id']]);return $s->fetchAll();
}
