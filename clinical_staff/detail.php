<?php
require_once __DIR__.'/../includes/functions.php';
require_once __DIR__.'/../includes/clinical_staff.php';
require_once __DIR__.'/../includes/clinical_staff_entries_view.php';
require_role(clinical_staff_roles());$scope=clinical_staff_scope($pdo);$id=clinical_staff_id($_GET['id']??null);
try{$a=clinical_staff_appointment($pdo,$scope,$id);}catch(DomainException $e){render_error(403,'الموعد غير متاح',$e->getMessage());}
$nurse=$scope['role']==='nurse';$action=$nurse?'nursing':'prepare';$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    if(($_POST['action']??null)!==$action)render_error(403,'الإجراء غير متاح','استخدم الإجراءات المسموحة لدورك فقط.');
    try{
        if($nurse)clinical_staff_record_nursing($pdo,$id,$_POST);else clinical_staff_prepare($pdo,$id,$_POST);
        flash($nurse?'تم حفظ قيد التمريض.':'تم حفظ تجهيز ملف الزيارة.');redirect('clinical_staff/detail.php?id='.$id);
    }catch(Throwable $e){$error=$e instanceof DomainException?$e->getMessage():operation_error($e,'تعذر حفظ البيانات.');}
}
$entries=clinical_staff_entries($pdo,$a,$nurse?'nursing':'preparations');
$page_title=$nurse?'متابعة التمريض':'تجهيز ملف الزيارة';require __DIR__.'/../includes/header.php';?>
<div class="form-page"><?php render_page_heading($page_title,'الموعد رقم '.$id.' — لا يتيح هذا النموذج تشخيصًا أو وصفة.', 'appointments',['label'=>'عودة إلى المواعيد','path'=>'clinical_staff/index.php','secondary'=>true]);?>
<div class="panel"><dl class="record-summary"><div><dt>المريض</dt><dd><?=e($a['patient'].' — '.$a['patient_number'])?></dd></div><div><dt>الطبيب</dt><dd><?=e($a['doctor'])?></dd></div><div><dt>الموعد</dt><dd><?=e($a['appointment_date'].' '.$a['appointment_time'])?></dd></div><div><dt>الحالة</dt><dd><?=status_badge($a['status'])?></dd></div></dl>
<a class="btn" href="<?=e(BASE_URL.'/clinical_staff/patient.php?id='.(int)$a['patient_id'])?>">ملف المريض</a>
<?php if(!$nurse&&$a['status']==='scheduled'):?><a class="btn" href="<?=e(BASE_URL.'/clinical_staff/appointment.php?id='.$id)?>">تنظيم الموعد</a><?php endif;?></div>
<?php if($error):?><div class="alert danger" role="alert"><?=e($error)?></div><?php endif;?>
<?php if($a['status']!=='cancelled'&&($nurse||$a['status']==='scheduled')):?>
<div class="panel"><h2><?=$nurse?'إضافة قيد تمريض':'إضافة تجهيز للملف'?></h2><form method="post" class="form-grid"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="action" value="<?=$action?>">
<?php if($nurse):?>
<label>الحرارة °C<input type="number" min="0" max="100" step="0.1" name="temperature"></label>
<label>النبض بالدقيقة<input type="number" min="0" max="500" name="pulse"></label>
<label>معدل التنفس بالدقيقة<input type="number" min="0" max="500" name="respiratory_rate"></label>
<label>الضغط الانقباضي<input type="number" min="0" max="500" name="bp_systolic"></label>
<label>الضغط الانبساطي<input type="number" min="0" max="500" name="bp_diastolic"></label>
<label>تشبع الأكسجين %<input type="number" min="0" max="100" step="0.1" name="oxygen_saturation"></label>
<label class="wide">ملاحظات التمريض<textarea name="notes" maxlength="3000" rows="4"></textarea></label>
<?php else:?>
<label class="wide">سبب الزيارة كما ذكره المريض<textarea name="patient_reason" maxlength="1000" rows="3"></textarea></label>
<label>الأوراق المطلوبة<select name="documents_ready"><option value="0">غير جاهزة</option><option value="1">جاهزة</option></select></label>
<label class="wide">ملاحظات تجهيز إدارية<textarea name="notes" maxlength="3000" rows="4"></textarea></label>
<?php endif;?>
<div class="form-actions"><button class="btn primary">حفظ القيد</button></div></form></div><?php endif;?>
<?php if($nurse)clinical_staff_render_nursing($entries);else clinical_staff_render_preparations($entries);?>
</div><?php require __DIR__.'/../includes/footer.php';?>
