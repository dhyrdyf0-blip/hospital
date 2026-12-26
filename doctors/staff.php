<?php
require_once __DIR__.'/../includes/functions.php';require_role(['admin']);
$id=filter_var($_GET['id']??'',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$sql="SELECT s.*,u.full_name,u.username,u.role FROM staff_profiles s JOIN users u ON u.id=s.user_id WHERE s.id=? AND s.archived_at IS NULL AND u.archived_at IS NULL AND u.role IN ('pharmacist','lab','nurse','physician_assistant')";
$s=$pdo->prepare($sql);$s->execute([$id?:0]);$record=$s->fetch();
if(!$record) render_error(404,'ملف الطاقم غير موجود','تحقق من السجل ثم عد إلى القائمة.');
$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    try {
        if(($_POST['action']??'')==='archive'){
            // Existing archive policy protects parents and supports restoration.
            archive_record($pdo,'staff_profiles',(int)$record['id']);
            flash('تمت أرشفة ملف الطاقم. يمكنك أرشفة الحساب بصورة منفصلة من المستخدمين.');redirect('doctors/index.php');
        }
        $pdo->beginTransaction();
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
require __DIR__.'/../includes/header.php';?>
<div class="form-page"><?php render_page_heading($page_title,'بيانات الحساب والقسم المرتبط.','doctors',['label'=>'العودة إلى الطاقم الطبي','path'=>'doctors/index.php','secondary'=>true]);?>
<div class="panel"><?php if($error):?><div class="alert danger" role="alert"><?=e($error)?></div><?php endif;?>
<dl class="record-summary"><div><dt>الاسم</dt><dd><?=e($record['full_name'])?></dd></div><div><dt>الحساب</dt><dd><?=e($record['username'])?></dd></div><div><dt>الدور</dt><dd><?=e(display_label($record['role']))?></dd></div></dl>
<form method="post" class="form-grid"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
<label>القسم<select name="department_id"><option value="">غير معيّن</option><?php foreach($departments as $dep):?><option value="<?=e($dep['id'])?>"<?= (string)$dep['id']===(string)$record['department_id']?' selected':''?>><?=e($dep['name'])?></option><?php endforeach;?></select></label>
<div class="form-actions"><button class="btn primary">حفظ التعديلات</button></div></form>
<form method="post"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="archive"><p class="muted">الأرشفة لا تحذف الملف. لتعطيل حساب الدخول استخدم إدارة المستخدمين.</p><button class="btn danger-outline">أرشفة الملف</button></form>
</div></div><?php require __DIR__.'/../includes/footer.php';?>
