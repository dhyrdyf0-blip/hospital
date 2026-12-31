<?php
declare(strict_types=1);

function patient_team_id($value): int {
    return is_string($value)||is_int($value)?(int)(filter_var($value,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>2147483647]])?:0):0;
}
function patient_team_doctor(PDO $pdo,bool $lock=false): array {
    if(($_SESSION['role']??'')!=='doctor')throw new DomainException('إدارة فريق الرعاية متاحة للطبيب فقط.');
    $doctor=hospital_active_doctor($pdo,(int)($_SESSION['user_id']??0),$lock);
    if(!$doctor)throw new DomainException('ملف الطبيب غير مكتمل أو الحساب غير فعال.');
    return $doctor;
}
function patient_team_responsibilities(string $role): string {
    return $role==='nurse'?'متابعة المرضى المكلّف بهم، العلامات الحيوية وملاحظات التمريض، تنفيذ مهام الطبيب.':'تنظيم مواعيد المرضى المكلّف بهم، تجهيز ملفات الزيارة، تنفيذ مهام الطبيب.';
}
/** Current team membership (not all staff in the hospital). Inactive linked profiles are shown as inactive, not selectable. */
function patient_team_members(PDO $pdo,int $doctorId): array {
    $s=$pdo->prepare("SELECT s.id,u.full_name,u.role,dep.name department,s.contact_phone,
        CASE WHEN s.archived_at IS NULL AND u.archived_at IS NULL AND u.is_active=1 AND dep.archived_at IS NULL AND s.department_id=d.department_id THEN 1 ELSE 0 END is_active,
        (SELECT COUNT(*) FROM patient_team_assignments pt JOIN patients p ON p.id=pt.patient_id AND p.archived_at IS NULL
            WHERE pt.doctor_id=d.id AND (u.role='nurse' AND pt.nurse_profile_id=s.id OR u.role='physician_assistant' AND pt.assistant_profile_id=s.id)) patient_count
        FROM clinical_staff_assignments a JOIN doctors d ON d.id=a.doctor_id
        JOIN staff_profiles s ON s.id=a.staff_profile_id JOIN users u ON u.id=s.user_id
        LEFT JOIN departments dep ON dep.id=s.department_id
        WHERE a.doctor_id=? AND a.is_active=1 AND u.role IN ('nurse','physician_assistant')
        ORDER BY u.role,u.full_name,s.id");
    $s->execute([$doctorId]);return $s->fetchAll();
}
function patient_team_eligible_member(PDO $pdo,int $doctorId,int $profileId,string $role,bool $lock=false): bool {
    if(!$profileId||!in_array($role,['nurse','physician_assistant'],true))return false;
    $s=$pdo->prepare("SELECT s.id FROM clinical_staff_assignments a JOIN staff_profiles s ON s.id=a.staff_profile_id AND s.archived_at IS NULL
        JOIN users u ON u.id=s.user_id AND u.role=? AND u.is_active=1 AND u.archived_at IS NULL
        JOIN doctors d ON d.id=a.doctor_id AND d.department_id=s.department_id AND d.archived_at IS NULL
        JOIN users du ON du.id=d.user_id AND du.role='doctor' AND du.is_active=1 AND du.archived_at IS NULL
        JOIN departments dep ON dep.id=d.department_id AND dep.archived_at IS NULL
        JOIN specialties sp ON sp.id=d.specialty_id AND sp.archived_at IS NULL
        WHERE a.doctor_id=? AND a.staff_profile_id=? AND a.is_active=1".($lock?' FOR UPDATE':''));
    $s->execute([$role,$doctorId,$profileId]);return (bool)$s->fetchColumn();
}
function patient_team_current(PDO $pdo,int $patientId,int $doctorId,bool $lock=false): ?array {
    $s=$pdo->prepare('SELECT * FROM patient_team_assignments WHERE patient_id=? AND doctor_id=?'.($lock?' FOR UPDATE':''));
    $s->execute([$patientId,$doctorId]);$row=$s->fetch();return $row?:null;
}
function patient_team_notify(PDO $pdo,int $profile,int $patient,int $doctor,string $kind,?int $task=null): void {
    if(!$pdo->inTransaction())throw new LogicException('Notification requires the same transaction.');
    $pdo->prepare('INSERT INTO clinical_team_notifications(staff_profile_id,patient_id,doctor_id,kind,task_id) VALUES(?,?,?,?,?)')->execute([$profile,$patient,$doctor,$kind,$task]);
}

/** Mandatory selections evaluated against current team and role inside the clinical write.
 * A physician-patient assignment is independent of appointments and does not grant cross-physician access.
 */
function patient_team_apply(PDO $pdo,int $patientId,int $doctorId,array $input): void {
    if(!$pdo->inTransaction())throw new LogicException('Patient team mutation requires a transaction.');
    $doctor=patient_team_doctor($pdo,true);
    if((int)$doctor['id']!==$doctorId)throw new DomainException('لا يمكن تعيين فريق طبيب آخر.');
    $nurse=patient_team_id($input['nurse_profile_id']??null);$assistant=patient_team_id($input['assistant_profile_id']??null);
    if(!$nurse||!$assistant)throw new DomainException('حدد الممرض ومساعد الطبيب المسؤولين عن المريض من فريقك.');
    if(!patient_team_eligible_member($pdo,$doctorId,$nurse,'nurse',true)||!patient_team_eligible_member($pdo,$doctorId,$assistant,'physician_assistant',true))
        throw new DomainException('اختر ممرضًا ومساعدًا فعالين من فريقك فقط.');
    $s=$pdo->prepare('SELECT id FROM patients WHERE id=? AND archived_at IS NULL FOR UPDATE');$s->execute([$patientId]);
    if(!$s->fetchColumn())throw new DomainException('ملف المريض غير متاح.');
    $old=patient_team_current($pdo,$patientId,$doctorId,true);
    if($old&&(int)$old['nurse_profile_id']===$nurse&&(int)$old['assistant_profile_id']===$assistant)return;
    if($old){
        $pdo->prepare('UPDATE patient_team_assignments SET nurse_profile_id=?,assistant_profile_id=?,updated_at=NOW() WHERE id=?')->execute([$nurse,$assistant,$old['id']]);$assignmentId=(int)$old['id'];
    }else{
        $pdo->prepare('INSERT INTO patient_team_assignments(patient_id,doctor_id,nurse_profile_id,assistant_profile_id) VALUES(?,?,?,?)')->execute([$patientId,$doctorId,$nurse,$assistant]);$assignmentId=(int)$pdo->lastInsertId();
    }
    foreach(['nurse'=>[$nurse,'nurse_profile_id'],'physician_assistant'=>[$assistant,'assistant_profile_id']] as $role=>[$profile,$field]){
        if($old&&(int)$old[$field]===$profile)continue;
        patient_team_notify($pdo,$profile,$patientId,$doctorId,'patient_assigned');
        // Pending work follows the new responsibility; completed execution remains attributable to its original executor.
        $q=$pdo->prepare("SELECT id FROM clinical_team_tasks WHERE patient_id=? AND doctor_id=? AND assigned_role=? AND status<>'completed' ORDER BY id FOR UPDATE");
        $q->execute([$patientId,$doctorId,$role]);
        foreach($q->fetchAll(PDO::FETCH_COLUMN) as $taskId){
            $pdo->prepare("UPDATE clinical_team_tasks SET assigned_profile_id=?,status='new',started_at=NULL WHERE id=?")->execute([$profile,$taskId]);
            patient_team_notify($pdo,$profile,$patientId,$doctorId,'task_assigned',(int)$taskId);
            audit_event($pdo,'reassign','clinical_team_tasks',(int)$taskId);
        }
    }
    audit_event($pdo,$old?'update':'create','patient_team_assignments',$assignmentId);
}
function patient_team_field(string $role): string {
    return match($role){'nurse'=>'nurse_profile_id','physician_assistant'=>'assistant_profile_id',default=>throw new InvalidArgumentException('Invalid clinical role.')};
}
/** Scope contains only validated live doctor links from clinical_staff_scope().
 * Expressions are internal SQL aliases, never user input. Patient and doctor must match the same assignment.
 */
function patient_team_scope_sql(array $scope,string $patientExpression,?string $doctorExpression=null): string {
    $field=patient_team_field($scope['role']);$profile=(int)($scope['profile_id']??0);
    $ids=array_map('intval',array_column($scope['doctors'],'id'));$list=$ids?implode(',',$ids):'0';
    return "EXISTS(SELECT 1 FROM patient_team_assignments pt WHERE pt.patient_id=$patientExpression
        AND pt.$field=$profile AND pt.doctor_id IN ($list)".($doctorExpression!==null?" AND pt.doctor_id=$doctorExpression":"").")";
}
function patient_team_assignment_rows(PDO $pdo,array $scope,int $patient): array {
    $s=$pdo->prepare("SELECT t.*,d.full_name doctor FROM patient_team_assignments t JOIN doctors d ON d.id=t.doctor_id
        WHERE t.patient_id=? AND ".patient_team_scope_sql($scope,'t.patient_id','t.doctor_id')." ORDER BY d.full_name,t.id");
    $s->execute([$patient]);return $s->fetchAll();
}
function patient_team_staff_records(PDO $pdo,array $scope,int $patient): array {
    $s=$pdo->prepare("SELECT m.id,m.doctor_id,m.diagnosis,m.prescription,m.record_date,d.full_name doctor FROM medical_records m
        JOIN doctors d ON d.id=m.doctor_id JOIN patients p ON p.id=m.patient_id AND p.archived_at IS NULL
        WHERE m.patient_id=? AND m.archived_at IS NULL AND ".patient_team_scope_sql($scope,'m.patient_id','m.doctor_id')." ORDER BY m.record_date DESC,m.id DESC");
    $s->execute([$patient]);return $s->fetchAll();
}
function patient_team_task_statuses(): array {return ['new'=>'جديدة','in_progress'=>'قيد التنفيذ','completed'=>'منجزة'];}

/** Numbered tasks belong to a real clinical record. Only its doctor can append instructions. */
function patient_team_add_tasks(PDO $pdo,int $recordId,array $input): void {
    $pdo->beginTransaction();
    try{
        $doctor=patient_team_doctor($pdo,true);$s=$pdo->prepare('SELECT m.* FROM medical_records m JOIN patients p ON p.id=m.patient_id AND p.archived_at IS NULL WHERE m.id=? AND m.doctor_id=? AND m.archived_at IS NULL FOR UPDATE');
        $s->execute([$recordId,$doctor['id']]);$record=$s->fetch();
        if(!$record)throw new DomainException('السجل الطبي غير متاح.');
        $assignment=patient_team_current($pdo,(int)$record['patient_id'],(int)$doctor['id'],true);
        if(!$assignment)throw new DomainException('حدد الفريق المسؤول عن المريض أولًا.');
        foreach(['nurse','physician_assistant'] as $role){
            if(!patient_team_eligible_member($pdo,(int)$doctor['id'],(int)$assignment[patient_team_field($role)],$role,true))
                throw new DomainException('حدد ممرضًا ومساعدًا فعالين للمريض أولًا.');
        }
        $texts=$input['task_text']??null;$roles=$input['task_role']??null;
        if(!is_array($texts)||!is_array($roles)||!array_is_list($texts)||!array_is_list($roles)||count($texts)!==count($roles)||count($texts)>20)
            throw new DomainException('تحقق من قائمة التعليمات.');
        $items=[];
        foreach($texts as $i=>$text){
            if(!is_string($text)||!preg_match('/^.{0,3000}$/us',$text)||str_contains($text,"\0"))throw new DomainException('نص المهمة غير صالح.');
            $text=trim($text);if($text==='')continue;
            $role=$roles[$i];if(!is_string($role)||!in_array($role,['nurse','physician_assistant'],true))throw new DomainException('حدد دور المسؤول عن كل مهمة.');
            $profile=(int)$assignment[patient_team_field($role)];
            if(!patient_team_eligible_member($pdo,(int)$doctor['id'],$profile,$role,true))throw new DomainException('المسؤول غير فعال ضمن فريقك. عدّل تكليف المريض أولًا.');
            $items[]=[$role,$profile,$text];
        }
        if(!$items)throw new DomainException('أضف مهمة واحدة على الأقل.');
        $s=$pdo->prepare('SELECT COALESCE(MAX(task_number),0) FROM clinical_team_tasks WHERE medical_record_id=?');$s->execute([$recordId]);$number=(int)$s->fetchColumn();
        $insert=$pdo->prepare('INSERT INTO clinical_team_tasks(medical_record_id,patient_id,doctor_id,task_number,assigned_role,assigned_profile_id,task_text) VALUES(?,?,?,?,?,?,?)');
        foreach($items as [$role,$profile,$text]){
            $insert->execute([$recordId,$record['patient_id'],$doctor['id'],++$number,$role,$profile,$text]);
            $task=(int)$pdo->lastInsertId();patient_team_notify($pdo,$profile,(int)$record['patient_id'],(int)$doctor['id'],'task_assigned',$task);audit_event($pdo,'create','clinical_team_tasks',$task);
        }
        $pdo->commit();
    }catch(Throwable $error){if($pdo->inTransaction())$pdo->rollBack();throw $error;}
}
function patient_team_tasks_query(PDO $pdo,string $where,array $parameters): array {
    $s=$pdo->prepare("SELECT t.*,assigned.full_name assignee,executor.full_name executor,d.full_name doctor
        FROM clinical_team_tasks t JOIN medical_records m ON m.id=t.medical_record_id AND m.patient_id=t.patient_id AND m.doctor_id=t.doctor_id AND m.archived_at IS NULL
        JOIN patients p ON p.id=t.patient_id AND p.archived_at IS NULL JOIN doctors d ON d.id=t.doctor_id
        JOIN staff_profiles a ON a.id=t.assigned_profile_id JOIN users assigned ON assigned.id=a.user_id
        LEFT JOIN staff_profiles x ON x.id=t.executed_by_profile_id LEFT JOIN users executor ON executor.id=x.user_id
        WHERE ".$where." ORDER BY t.medical_record_id DESC,t.task_number");
    $s->execute($parameters);return $s->fetchAll();
}
function patient_team_doctor_tasks(PDO $pdo,int $recordId,int $doctorId): array {
    $doctor=patient_team_doctor($pdo);
    if((int)$doctor['id']!==$doctorId)throw new DomainException('السجل الطبي غير متاح.');
    return patient_team_tasks_query($pdo,'t.medical_record_id=? AND t.doctor_id=?',[$recordId,$doctorId]);
}
function patient_team_staff_tasks(PDO $pdo,array $scope,int $patient): array {
    return patient_team_tasks_query($pdo,'t.patient_id=? AND t.assigned_profile_id=? AND t.assigned_role=? AND '.patient_team_scope_sql($scope,'t.patient_id','t.doctor_id'),[$patient,$scope['profile_id'],$scope['role']]);
}
function patient_team_transition(PDO $pdo,int $taskId,string $next): int {
    require_once __DIR__.'/clinical_staff.php';
    $pdo->beginTransaction();
    try{
        $scope=clinical_staff_scope($pdo,true);
        $s=$pdo->prepare("SELECT t.* FROM clinical_team_tasks t JOIN medical_records m ON m.id=t.medical_record_id AND m.patient_id=t.patient_id AND m.doctor_id=t.doctor_id AND m.archived_at IS NULL
            JOIN patients p ON p.id=t.patient_id AND p.archived_at IS NULL WHERE t.id=? AND t.assigned_profile_id=? AND t.assigned_role=? AND ".patient_team_scope_sql($scope,'t.patient_id','t.doctor_id')." FOR UPDATE");
        $s->execute([$taskId,$scope['profile_id'],$scope['role']]);$t=$s->fetch();
        if(!$t)throw new DomainException('المهمة غير متاحة ضمن تكليفك.');
        if($t['status']==='new'&&$next==='in_progress')$pdo->prepare("UPDATE clinical_team_tasks SET status='in_progress',started_at=NOW() WHERE id=?")->execute([$taskId]);
        elseif($t['status']==='in_progress'&&$next==='completed')
            $pdo->prepare("UPDATE clinical_team_tasks SET status='completed',executed_by_profile_id=?,executed_at=NOW() WHERE id=?")->execute([$scope['profile_id'],$taskId]);
        else throw new DomainException('انتقال حالة المهمة غير مسموح.');
        audit_event($pdo,$next,'clinical_team_tasks',$taskId);$pdo->commit();return (int)$t['patient_id'];
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
function patient_team_notifications_where(array $scope): string {
    return 'n.staff_profile_id='.(int)$scope['profile_id'].' AND '.patient_team_scope_sql($scope,'n.patient_id','n.doctor_id').
        " AND (n.task_id IS NULL OR EXISTS(SELECT 1 FROM clinical_team_tasks t JOIN medical_records m ON m.id=t.medical_record_id AND m.archived_at IS NULL AND m.patient_id=t.patient_id AND m.doctor_id=t.doctor_id WHERE t.id=n.task_id AND t.assigned_profile_id=n.staff_profile_id AND t.patient_id=n.patient_id AND t.doctor_id=n.doctor_id))";
}
function patient_team_notifications(PDO $pdo,array $scope): array {
    return $pdo->query("SELECT n.*,p.full_name patient,d.full_name doctor,t.task_number FROM clinical_team_notifications n
        JOIN patients p ON p.id=n.patient_id AND p.archived_at IS NULL JOIN doctors d ON d.id=n.doctor_id
        LEFT JOIN clinical_team_tasks t ON t.id=n.task_id WHERE ".patient_team_notifications_where($scope)." ORDER BY n.id DESC")->fetchAll();
}
function patient_team_unread_count(PDO $pdo,array $scope): int {
    return (int)$pdo->query("SELECT COUNT(*) FROM clinical_team_notifications n JOIN patients p ON p.id=n.patient_id AND p.archived_at IS NULL WHERE n.read_at IS NULL AND ".patient_team_notifications_where($scope))->fetchColumn();
}
function patient_team_mark_read(PDO $pdo,int $id): void {
    require_once __DIR__.'/clinical_staff.php';
    $pdo->beginTransaction();
    try{
        $scope=clinical_staff_scope($pdo,true);$s=$pdo->prepare("SELECT n.id FROM clinical_team_notifications n JOIN patients p ON p.id=n.patient_id AND p.archived_at IS NULL WHERE n.id=? AND ".patient_team_notifications_where($scope)." FOR UPDATE");
        $s->execute([$id]);if(!$s->fetchColumn())throw new DomainException('الإشعار غير متاح.');
        $pdo->prepare('UPDATE clinical_team_notifications SET read_at=COALESCE(read_at,NOW()) WHERE id=?')->execute([$id]);$pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}
