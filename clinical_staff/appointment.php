<?php
require_once __DIR__.'/../includes/functions.php';
require_once __DIR__.'/../includes/clinical_staff.php';
require_role(['physician_assistant']);$scope=clinical_staff_scope($pdo);
$id=isset($_GET['id'])?clinical_staff_id($_GET['id']):null;$current=null;
if($id!==null){
    try{$current=clinical_staff_appointment($pdo,$scope,$id);}
    catch(DomainException $e){render_error(403,'الموعد غير متاح',$e->getMessage());}
}
if(!$scope['doctors'])render_error(403,'صلاحية الحجز غير متاحة','لا يوجد طبيب فعال مرتبط بحسابك.');
$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    try{$saved=clinical_staff_schedule($pdo,$_POST,$id);flash('تم حفظ الموعد بنجاح.');redirect('clinical_staff/detail.php?id='.$saved);}
    catch(Throwable $e){$error=$e instanceof DomainException?$e->getMessage():operation_error($e,'تعذر حفظ الموعد. قد يكون التوقيت محجوزًا لهذا الطبيب.');}
}
$patients=$pdo->query('SELECT p.id,p.patient_number,p.full_name FROM patients p WHERE p.archived_at IS NULL AND '.clinical_staff_patient_predicate(clinical_staff_doctor_ids($scope)).' ORDER BY p.full_name,p.id')->fetchAll();
$page_title=$current?'تنظيم الموعد':'حجز موعد';require __DIR__.'/../includes/header.php';?>
<div class="form-page"><?php render_page_heading($page_title,'الحجز للمرضى المرتبطين بالطبيب المحدد فقط. لا يمكن إكمال زيارة طبية أو نقل الموعد إلى مريض أو طبيب آخر.','appointments',['label'=>'عودة إلى القائمة','path'=>'clinical_staff/index.php','secondary'=>true]);?>
<div class="panel"><?php if($error):?><div class="alert danger" role="alert"><?=e($error)?></div><?php endif;?>
<form method="post" class="form-grid"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
<?php if($current):?><dl class="record-summary wide"><div><dt>المريض</dt><dd><?=e($current['patient'])?></dd></div><div><dt>الطبيب</dt><dd><?=e($current['doctor'])?></dd></div></dl>
<?php else:?><label>المريض<select name="patient_id" required><option value="">اختر</option><?php foreach($patients as $p):?><option value="<?=e($p['id'])?>"><?=e($p['patient_number'].' — '.$p['full_name'])?></option><?php endforeach;?></select></label>
<label>الطبيب<select name="doctor_id" required><option value="">اختر</option><?php foreach($scope['doctors'] as $d):?><option value="<?=e($d['id'])?>"><?=e($d['full_name'])?></option><?php endforeach;?></select></label><?php endif;?>
<label>تاريخ الموعد<input type="date" name="appointment_date" required value="<?=e($current['appointment_date']??'')?>"></label>
<label>وقت الموعد<input type="time" name="appointment_time" required value="<?=e(substr($current['appointment_time']??'',0,5))?>"></label>
<?php if($current):?><label>الحالة<select name="status"><option value="scheduled">محجوز</option><option value="cancelled">ملغى</option></select></label><?php endif;?>
<label class="wide">ملاحظات إدارية<textarea name="notes" maxlength="3000" rows="4"><?=e($current['notes']??'')?></textarea></label>
<div class="form-actions"><button class="btn primary" <?=($current&&$current['status']!=='scheduled')?'disabled':''?>>حفظ الموعد</button><a class="btn" href="<?=e(BASE_URL.'/clinical_staff/index.php')?>">إلغاء</a></div></form></div></div>
<?php require __DIR__.'/../includes/footer.php';?>
