<?php
require_once __DIR__.'/../includes/functions.php';
require_once __DIR__.'/../includes/clinical_staff.php';
require_once __DIR__.'/../includes/clinical_staff_admin_form.php';require_role(['admin']);
$id=filter_var($_GET['id']??'',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$sql="SELECT s.*,u.full_name,u.username,u.role,u.is_active FROM staff_profiles s JOIN users u ON u.id=s.user_id WHERE s.id=? AND s.archived_at IS NULL AND u.archived_at IS NULL AND u.role IN ('pharmacist','lab','nurse','physician_assistant')";
$s=$pdo->prepare($sql);$s->execute([$id?:0]);$record=$s->fetch();
if(!$record) render_error(404,'ملف الطاقم غير موجود','تحقق من السجل ثم عد إلى القائمة.');
$error='';$isClinical=in_array($record['role'],clinical_staff_roles(),true);
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    try {
        if(($_POST['action']??'')==='archive'){
            // Existing archive policy protects parents and supports restoration.
            archive_record($pdo,'staff_profiles',(int)$record['id']);
            flash('تمت أرشفة ملف الطاقم. يمكنك أرشفة الحساب بصورة منفصلة من المستخدمين.');redirect('doctors/index.php');
        }
        $pdo->beginTransaction();
        if(($_POST['action']??'')==='status' && $isClinical){
            $active=$_POST['is_active']??null;
            if(!is_string($active)||!in_array($active,['0','1'],true))throw new DomainException('حالة الحساب غير صحيحة.');
            $s=$pdo->prepare($sql.' FOR UPDATE');$s->execute([$record['id']]);$fresh=$s->fetch();
            if(!$fresh||!in_array($fresh['role'],clinical_staff_roles(),true))throw new DomainException('ملف الطاقم غير متاح.');
            $pdo->prepare('UPDATE users SET is_active=? WHERE id=?')->execute([(int)$active,$fresh['user_id']]);
            audit_mutation($pdo,'update','users',(int)$fresh['user_id']);
            $pdo->commit();flash($active==='1'?'تم تفعيل حساب الموظف.':'تم تعطيل الحساب فورًا مع الاحتفاظ بالملف والسجلات.');redirect('doctors/index.php#staff-'.$fresh['role']);
        }
        if($isClinical){
            clinical_staff_save_assignments($pdo,(int)$record['id'],$_POST);
            $pdo->commit();flash('تم حفظ القسم والأطباء المرتبطين.');redirect('doctors/index.php#staff-'.$record['role']);
        }
        $department=hospital_staff_reference($pdo,'departments',hospital_staff_text($_POST,'department_id',10),'القسم',true);
        $s=$pdo->prepare($sql.' FOR UPDATE');$s->execute([$record['id']]);
        if(!$s->fetch())throw new DomainException('ملف الطاقم غير متاح.');
        $pdo->prepare('UPDATE staff_profiles SET department_id=? WHERE id=?')->execute([$department,$record['id']]);
        audit_event($pdo,'update','staff_profiles',(int)$record['id']);
        $pdo->commit();flash('تم تحديث ملف الطاقم.');redirect('doctors/index.php');
    } catch(Throwable $e) {
        if($pdo->inTransaction())$pdo->rollBack();
        $error=$e instanceof DomainException?$e->getMessage():operation_error($e,'تعذر حفظ ملف الطاقم.');
    }
}
$page_title='إدارة ملف الطاقم';$departments=hospital_staff_profile_options($pdo,'departments');
$doctors=[];$selected=[];
if($isClinical){
    $doctors=hospital_eligible_doctors($pdo);
    $s=$pdo->prepare('SELECT doctor_id FROM clinical_staff_assignments WHERE staff_profile_id=? AND is_active=1');$s->execute([$record['id']]);$selected=array_map('intval',$s->fetchAll(PDO::FETCH_COLUMN));
}
require __DIR__.'/../includes/header.php';?>
<div class="form-page"><?php render_page_heading($page_title,'بيانات الحساب والقسم المرتبط.','doctors',['label'=>'العودة إلى الطاقم الطبي','path'=>'doctors/index.php','secondary'=>true]);?>
<div class="panel"><?php if($error):?><div class="alert danger" role="alert"><?=e($error)?></div><?php endif;?>
<dl class="record-summary"><div><dt>الاسم</dt><dd><?=e($record['full_name'])?></dd></div><div><dt>الحساب</dt><dd><?=e($record['username'])?></dd></div><div><dt>الدور</dt><dd><?=e(display_label($record['role']))?></dd></div></dl>
<form method="post" class="form-grid"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
<?php if($isClinical):?><label>رقم التواصل<input type="tel" name="contact_phone" maxlength="30" value="<?=e($record['contact_phone']??'')?>"></label><?php endif;?>
<?php clinical_staff_render_assignments($departments,$doctors,$record['department_id']===null?null:(int)$record['department_id'],$selected,$isClinical);?>
<div class="form-actions"><button class="btn primary">حفظ التعديلات</button></div></form>
<?php if($isClinical):?>
<div class="form-actions"><a class="btn" href="<?=e(BASE_URL.'/auth/edit.php?id='.(int)$record['user_id'])?>">تعديل بيانات حساب الدخول وكلمة المرور</a></div>
<form method="post"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="status"><input type="hidden" name="is_active" value="<?=$record['is_active']?'0':'1'?>"><button type="submit" class="btn <?=$record['is_active']?'danger-outline':'primary'?>"><?=$record['is_active']?'تعطيل حساب الطاقم':'تفعيل حساب الطاقم'?></button></form>
<?php endif;?>
<form method="post"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="archive"><p class="muted">الأرشفة لا تحذف الملف. لتعطيل حساب الدخول استخدم إدارة المستخدمين.</p><button class="btn danger-outline">أرشفة الملف</button></form>
</div></div><?php require __DIR__.'/../includes/footer.php';?>
