<?php
$editing=$doctor_record!==null;
$values=$doctor_record??[];
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    foreach (['user_id','department_id','specialty_id','phone','email','consultation_fee'] as $field) if(is_string($_POST[$field]??null))$values[$field]=$_POST[$field];
    try {
        hospital_save_doctor_profile($pdo,$_POST,$editing?(int)$doctor_record['id']:null);
        flash('تم حفظ ملف الطبيب وربطه بالحساب بنجاح.');redirect('doctors/index.php');
    } catch(Throwable $e) {
        $error=$e instanceof DomainException?$e->getMessage():operation_error($e,'تعذر حفظ ملف الطبيب.');
    }
}
$accounts=hospital_doctor_accounts($pdo);
$departments=hospital_staff_profile_options($pdo,'departments');
$specialties=hospital_staff_profile_options($pdo,'specialties');
$linkedId=$editing?(int)($doctor_record['user_id']??0):0;
$options=[];
foreach($accounts as $account) {
    if($linkedId && (int)$account['id']!==$linkedId)continue;
    $existing=(int)($account['doctor_id']??0);
    $own=$editing&&$existing===(int)$doctor_record['id'];
    $pending=!$existing||($account['department_id']===null||$account['specialty_id']===null);
    $transfer=$editing&&!$linkedId && $existing && (int)$account['account_stub']===1 && $account['department_id']===null && $account['specialty_id']===null;
    $eligible=(int)$account['is_active']===1 && $account['doctor_archived_at']===null && ($own || (!$editing && $pending) || ($editing && !$existing) || $transfer);
    $status= !$account['is_active']?'موقوف':($account['doctor_archived_at']!==null?'ملف مؤرشف':($existing?($pending?'مربوط — يحتاج استكمال الملف':'مربوط بملف مكتمل'):'غير مربوط'));
    $options[]=['id'=>$account['id'],'label'=>$account['full_name'].' ('.$account['username'].') — '.$status,'eligible'=>$eligible];
}
$hasEligible=(bool)array_filter($options,fn($a)=>$a['eligible']);
$page_title=$editing?'استكمال أو تعديل ملف الطبيب':'إضافة طبيب';
require __DIR__.'/header.php';
?>
<div class="form-page">
<?php render_page_heading($page_title,'اختر حساب الطبيب ثم استكمل التخصص والقسم والبيانات المهنية.','doctors',['label'=>'العودة إلى الطاقم الطبي','path'=>'doctors/index.php','secondary'=>true]); ?>
<div class="panel">
<?php if($error):?><div class="alert danger" role="alert"><?=e($error)?></div><?php endif;?>
<?php if(!$hasEligible):?><div class="alert warning">لا توجد حسابات أطباء مؤهلة للربط أو الاستكمال. <?php if(hospital_role_can('auth',$_SESSION['role'])):?><a href="<?=e(BASE_URL.'/auth/create.php')?>">أضف حساب طبيب</a><?php else:?>اطلب من مسؤول النظام إضافة حساب طبيب.<?php endif;?> إن كان الحساب مربوطًا بملف مكتمل فافتح تعديله من القائمة؛ والملفات المؤرشفة تُستعاد من الأرشيف أولًا.</div><?php endif;?>
<?php if($editing&&!$linkedId):?><p class="muted">سجل سابق غير مربوط: <?=e($doctor_record['full_name'])?>. اختر الحساب الصحيح يدويًا؛ لا يقوم النظام بالمطابقة بالاسم.</p><?php endif;?>
<?php if($editing&&!empty($doctor_record['legacy_specialization'])):?><p class="muted">التخصص السابق المحفوظ للمراجعة: <?=e($doctor_record['legacy_specialization'])?></p><?php elseif($editing&&!$doctor_record['specialty_id']&&!empty($doctor_record['specialization'])):?><p class="muted">التخصص السابق المحفوظ للمراجعة: <?=e($doctor_record['specialization'])?></p><?php endif;?>
<form method="post" class="form-grid">
<input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
<label>حساب الطبيب
<select name="user_id" required><option value="">اختر حساب الطبيب</option>
<?php foreach($options as $option):?><option value="<?=e($option['id'])?>"<?= (string)($values['user_id']??'')===(string)$option['id']?' selected':''?><?= !$option['eligible']?' disabled':''?>><?=e($option['label'])?></option><?php endforeach;?>
</select></label>
<label>القسم<select name="department_id" required><option value="">اختر القسم</option><?php foreach($departments as $dep):?><option value="<?=e($dep['id'])?>"<?= (string)($values['department_id']??'')===(string)$dep['id']?' selected':''?>><?=e($dep['name'])?></option><?php endforeach;?></select></label>
<label>التخصص<select name="specialty_id" required><option value="">اختر التخصص</option><?php foreach($specialties as $sp):?><option value="<?=e($sp['id'])?>"<?= (string)($values['specialty_id']??'')===(string)$sp['id']?' selected':''?>><?=e($sp['name'])?></option><?php endforeach;?></select></label>
<label>هاتف<input name="phone" value="<?=e($values['phone']??'')?>" maxlength="30"></label>
<label>البريد الإلكتروني<input name="email" type="email" value="<?=e($values['email']??'')?>" maxlength="150"></label>
<label>رسوم المعاينة<input name="consultation_fee" type="number" min="0" step="0.01" max="99999999.99" value="<?=e($values['consultation_fee']??'0')?>"></label>
<div class="form-actions"><button class="btn primary" <?= (!$hasEligible||!$departments||!$specialties)?'disabled':''?>>حفظ الملف</button><a class="btn" href="<?=e(BASE_URL.'/doctors/index.php')?>">إلغاء والعودة</a></div>
</form></div></div>
<?php require __DIR__.'/footer.php';?>
