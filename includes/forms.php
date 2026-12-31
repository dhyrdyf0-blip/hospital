<?php
require_once __DIR__.'/record_edit_definitions.php';
function create_definitions(): array {
    $definitions=record_edit_definitions();
    $definitions['patients']=['table'=>'patients','title'=>'إضافة مريض','roles'=>['admin','reception','doctor'],'fields'=>[
        'patient_number'=>['رقم الملف','text',30,true],'full_name'=>['اسم المريض','text',150,true],
        'gender'=>['الجنس','enum',['male'=>'ذكر','female'=>'أنثى']],'birth_date'=>['تاريخ الميلاد','date',false],
        'phone'=>['رقم الهاتف','text',30,false],'address'=>['العنوان','text',255,false],
        'blood_type'=>['فصيلة الدم','text',5,false],'emergency_contact'=>['هاتف للطوارئ','text',30,false]]];
    $definitions['auth']=['table'=>'users','title'=>'إضافة مستخدم','roles'=>['admin'],'fields'=>[
        'full_name'=>['الاسم الكامل','text',150,true],'username'=>['اسم المستخدم','text',80,true],
        'password'=>['كلمة المرور','password',72,true],
        'role'=>['الصلاحية','enum',hospital_role_labels()]]];
    foreach($definitions as $module=>&$definition)$definition['title']=['departments'=>'إضافة قسم','doctors'=>'إضافة طبيب','appointments'=>'حجز موعد','medical_records'=>'إضافة سجل طبي','laboratory'=>'طلب فحص','pharmacy'=>'إضافة دواء','admissions'=>'تنويم مريض','billing'=>'إنشاء فاتورة','patients'=>'إضافة مريض','auth'=>'إضافة مستخدم'][$module];unset($definition);
    unset($definitions['appointments']['fields']['status'],$definitions['laboratory']['fields']['status'],$definitions['laboratory']['fields']['result'],$definitions['admissions']['fields']['admission_date'],$definitions['admissions']['fields']['discharge_date']);
    return $definitions;
}
function validate_form_fields(PDO $pdo,array $fields,array $input): array {
    $values=[];
    foreach($fields as $field=>$spec){
        $raw=$input[$field]??'';if(!is_string($raw))throw new DomainException('قيمة غير صالحة في الحقل: '.$spec[0]);
        $value=$spec[1]==='password'?$raw:trim($raw);$valid=true;
        switch($spec[1]){
            case 'reference':
                $valid=(bool)preg_match('/^[1-9]\d{0,9}$/D',$value);
                if($valid){$s=$pdo->prepare('SELECT id FROM '.managed_table_sql($spec[2]).' WHERE archived_at IS NULL AND id=?');$s->execute([$value]);$valid=(bool)$s->fetchColumn();}break;
            case 'enum':$valid=isset($spec[2][$value]);break;
            case 'money':if($value==='')$value='0';$valid=(bool)preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D',$value);break;
            case 'integer':if($value==='')$value='0';$valid=(bool)preg_match('/^\d{1,10}$/D',$value)&&(int)$value<=2147483647;break;
            case 'date':
                $valid=$value===''&&!$spec[2];
                if(preg_match('/^\d{4}-\d{2}-\d{2}$/D',$value)){$date=DateTimeImmutable::createFromFormat('!Y-m-d',$value);$valid=$date&&$date->format('Y-m-d')===$value&&substr($value,0,4)>='1000';}
                if($value==='')$value=null;break;
            case 'time':$valid=(bool)preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d)?$/D',$value);break;
            case 'password':$valid=password_policy_error($value)==='';break;
            default:
                $valid=(!($spec[3]??false)||$value!=='')&&!str_contains($value,"\0")&&(bool)preg_match('//u',$value);
                if($spec[1]==='textarea')$valid=$valid&&strlen($value)<=65535;
                else $valid=$valid&&(bool)preg_match('/^.{0,'.$spec[2].'}$/us',$value);
                if($spec[1]==='email'&&$value!=='')$valid=$valid&&filter_var($value,FILTER_VALIDATE_EMAIL)!==false;
        }
        if(!$valid)throw new DomainException($spec[1]==='password'?(password_policy_error($value)?:'كلمة المرور غير صالحة.'):'تحقق من بيانات الحقل: '.$spec[0]);
        $values[$field]=$value;
    }
    return $values;
}
function lock_form_references(PDO $pdo,array $fields,array $values): void {
    $locks=[];foreach($fields as $field=>$spec)if($spec[1]==='reference')$locks[$spec[2].':'.$values[$field]]=[$spec[2],$values[$field]];
    ksort($locks);foreach($locks as [$table,$id]){$s=$pdo->prepare("SELECT id FROM `$table` WHERE archived_at IS NULL AND id=? FOR UPDATE");$s->execute([$id]);if(!$s->fetchColumn())throw new DomainException('أحد السجلات المختارة لم يعد متاحًا.');}
}
function preserve_form_failure(string $path,array $fields,string $message): never {
    $values=[];foreach($fields as $field=>$spec){if($spec[1]==='password'||str_contains($field,'password'))continue;$value=$_POST[$field]??'';if(is_string($value))$values[$field]=substr($value,0,65535);}
    $_SESSION['form_recovery'][$path]=$values;flash($message,'danger');redirect($path);
}
function recovery_values(string $path): array {
    $values=$_SESSION['form_recovery'][$path]??[];unset($_SESSION['form_recovery'][$path]);return is_array($values)?$values:[];
}
function handle_record_creation(string $module): never {
    global $pdo;$definitions=create_definitions();if(!isset($definitions[$module]))show_error_page(404);$definition=$definitions[$module];require_role($definition['roles']);verify_csrf();
    try{
        $values=validate_form_fields($pdo,$definition['fields'],$_POST);
        if($module==='auth')$values['password']=password_hash($values['password'],PASSWORD_DEFAULT);
        $pdo->beginTransaction();lock_form_references($pdo,$definition['fields'],$values);
        if($module==='admissions'){
            $s=$pdo->prepare('SELECT status FROM `rooms` WHERE archived_at IS NULL AND (id=?) FOR UPDATE');$s->execute([$values['room_id']]);
            if($s->fetchColumn()!=='available')throw new DomainException('الغرفة المختارة غير متاحة.');
            $values['admission_date']=date('Y-m-d');
        }
        $table=$definition['table'];$columns=implode(',',array_keys($values));$marks=implode(',',array_fill(0,count($values),'?'));
        $pdo->prepare("INSERT INTO `$table` ($columns) VALUES ($marks)")->execute(array_values($values));
        $newId=(int)$pdo->lastInsertId();
        audit_mutation($pdo, 'create', $table, $newId);
        if($module==='auth') hospital_sync_staff_account($pdo,$newId);
        if($module==='patients'&&($_SESSION['role']??'')==='doctor'){
            require_once __DIR__.'/patient_team.php';
            $doctor=patient_team_doctor($pdo,true);
            patient_team_apply($pdo,$newId,(int)$doctor['id'],$_POST);
        }
        if($module==='admissions') {
            $pdo->prepare("UPDATE rooms SET status='occupied' WHERE id=?")->execute([$values['room_id']]);
            audit_mutation($pdo, 'update', 'rooms', (int)$values['room_id']);
        }
        $pdo->commit();flash('تمت إضافة السجل بنجاح.');redirect($module.'/'.($module==='auth'?'users.php':'index.php'));
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();preserve_form_failure($module.'/create.php',$definition['fields'],$e instanceof DomainException?$e->getMessage():operation_error($e,'تعذرت الإضافة. راجع البيانات وأعد المحاولة.'));}
}

function form_money_cents(string $value): int {
    $parts=explode('.',$value);return (int)$parts[0]*100+(int)str_pad($parts[1]??'',2,'0');
}
