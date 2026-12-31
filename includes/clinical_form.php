<?php
require_once __DIR__.'/functions.php';
require_once __DIR__.'/clinical.php';
require_once __DIR__.'/prescriptions.php';
require_once __DIR__.'/patient_team_view.php';
if (!isset($clinical_module) || !isset(clinical_modules()[$clinical_module])) show_error_page(404);
require_role(clinical_modules()[$clinical_module]);
$doctor=clinical_require_doctor($pdo);
$isEdit=($clinical_mode ?? '')==='edit';
$definition=($isEdit?record_edit_definitions():create_definitions())[$clinical_module];
$fields=$definition['fields'];
$id=$isEdit?clinical_id($_GET['id']??''):0;
$original=null;
$visit=null;
$error='';
$loadError=false;
$record=[];
if ($isEdit) {
    if (!$id) render_error(404,'السجل غير موجود','تحقق من السجل ثم عد إلى القائمة.');
    try { $original=clinical_record($pdo,$clinical_module,$id); }
    catch (DomainException $exception) {
        render_error($doctor?403:404,$doctor?'الوصول غير متاح':'السجل غير موجود',$exception->getMessage());
    }
    $record=$original;
}
$visitId=$isEdit?(int)($original['visit_id']??0):clinical_id($_GET['visit_id']??'');
if (!$isEdit && isset($_GET['visit_id']) && ($clinical_module==='appointments' || !$visitId || !in_array($_SESSION['role'],['admin','doctor'],true))) {
    render_error(403,'سياق الزيارة غير متاح','افتح الزيارة من الموعد المخصص.');
}
if ($visitId) {
    try { $visit=clinical_visit($pdo,$visitId); }
    catch (DomainException $exception) { render_error(403,'سياق الزيارة غير متاح',$exception->getMessage()); }
}
$path=$clinical_module.'/'.($isEdit?'edit.php?id='.$id:'create.php'.($visitId?'?visit_id='.$visitId:''));
$rxPost=null;
if (!$isEdit) {
    $record=recovery_values($path);
    $rxPost=$_SESSION['clinical_rx_recovery'][$path]??null;
    unset($_SESSION['clinical_rx_recovery'][$path]);
}
if ($isEdit && $_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();$rxPost=$_POST;
    foreach ($fields as $field=>$spec) if (is_string($_POST[$field]??null)) $record[$field]=trim($_POST[$field]);
    try {
        $pdo->beginTransaction();
        $current=clinical_record($pdo,$clinical_module,$id,true);
        clinical_write_record($pdo,$clinical_module,$fields,$_POST,$current);
        $pdo->commit();
        flash('تم حفظ التعديلات بنجاح.');
        redirect($visitId&&in_array($_SESSION['role'],['admin','doctor'],true)?'appointments/visit.php?id='.$visitId:$clinical_module.'/index.php');
    } catch(Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error=$exception instanceof DomainException?$exception->getMessage():operation_error($exception,'تعذر حفظ التعديلات.');
    }
}
$fixed=[];
if ($visit) { $fixed['patient_id']=(int)$visit['patient_id']; $fixed['doctor_id']=(int)$visit['doctor_id']; }
if ($doctor) $fixed['doctor_id']=(int)$doctor['id'];
$options=[];
try {
    foreach ($fields as $field=>$spec) {
        if (!isset($fixed[$field]) && in_array($spec[1],['reference','enum'],true)) $options[$field]=clinical_select_options($pdo,$spec,$field,$original);
    }
} catch(Throwable $exception) {
    $loadError=true;
    $error=operation_error($exception,'تعذّر تحميل قوائم الاختيار. أعد تحميل الصفحة أو راجع مسؤول النظام.');
}
$missing=[];
if (!$loadError) foreach ($options as $field=>$list) if (!$list) $missing[]=$field;
$blocked=$loadError||$missing;
$role=$_SESSION['role'];
$return=$visitId&&in_array($role,['admin','doctor'],true)?'appointments/visit.php?id='.$visitId:$clinical_module.'/index.php';
$page_title=$definition['title'];
require __DIR__.'/header.php';
?>
<div class="form-page">
<?php render_page_heading($page_title,$isEdit?'راجع البيانات ثم احفظ التعديلات.':'أدخل البيانات المطلوبة ثم احفظ السجل.',$clinical_module,['label'=>'العودة إلى القائمة','path'=>$return,'secondary'=>true]);?>
<div class="panel"><h2>بيانات السجل</h2>
<?php if ($visit): ?><p class="field-hint">الزيارة رقم <?= (int)$visit['id'] ?> · الموعد <?= e($visit['appointment_date']) ?> <?= e($visit['appointment_time']) ?>. المريض والطبيب مرتبطان بالموعد ولا يمكن تغييرهما.</p><?php endif; ?>
<?php if ($error): ?><div class="alert danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<?php if ($missing): ?><div class="alert danger" role="alert">لا يمكن حفظ السجل حتى تتوفر البيانات المطلوبة:
<ul><?php foreach ($missing as $field): ?>
<?php if ($field==='patient_id'): ?><li>لا توجد ملفات مرضى متاحة. <?php if (in_array($role,['admin','doctor','reception'],true)): ?><a href="<?= e(BASE_URL.'/patients/create.php') ?>">إضافة مريض</a><?php else: ?>اطلب من المسؤول إضافة المريض.<?php endif; ?></li>
<?php elseif ($field==='doctor_id'): ?><li>لا يوجد أطباء مؤهلون للحجز (حساب فعال مرتبط بملف مكتمل). <?php if (in_array($role,['admin','reception'],true)): ?><a href="<?= e(BASE_URL.'/doctors/index.php') ?>">استكمال ملف الطبيب أو إضافة حساب طبيب</a><?php else: ?>اطلب من المسؤول إنشاء حساب الطبيب واستكمال ملفه.<?php endif; ?></li>
<?php else: ?><li>لا توجد خيارات متاحة لحقل <?= e($fields[$field][0]) ?>؛ اطلب من المسؤول استكمال البيانات.</li><?php endif; ?>
<?php endforeach; ?></ul></div><?php endif; ?>
<form method="post" action="<?= e(BASE_URL.'/'.$clinical_module.'/'.($isEdit?'edit.php?id='.$id:'index.php')) ?>" class="form-grid">
<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
<?php if (!$isEdit && $clinical_module==='laboratory'): ?><input type="hidden" name="action" value="request"><?php endif; ?>
<?php if ($visit): ?><input type="hidden" name="visit_id" value="<?= (int)$visit['id'] ?>"><?php endif; ?>
<?php foreach($fields as $field=>$spec):$value=$record[$field]??'';?>
<label><?= e($spec[0]) ?>
<?php if(isset($fixed[$field])): ?>
<input type="text" value="<?= e(clinical_fixed_label($pdo,$field,$fixed[$field])) ?>" readonly aria-label="<?= e($spec[0]) ?> (محدد من السياق)">
<input type="hidden" name="<?= e($field) ?>" value="<?= $fixed[$field] ?>">
<?php elseif(in_array($spec[1],['reference','enum'],true)): ?>
<select name="<?= e($field) ?>" required><option value="">اختر</option>
<?php foreach($options[$field]??[] as $key=>$label):?><option value="<?= e($key) ?>"<?= (string)$value===(string)$key?' selected':'' ?>><?= e($label) ?></option><?php endforeach;?>
</select>
<?php elseif($spec[1]==='textarea'):?><textarea name="<?= e($field) ?>" rows="4"<?= ($spec[3]??false)?' required':'' ?>><?= e($value) ?></textarea>
<?php else:$type=in_array($spec[1],['money','integer'],true)?'number':$spec[1];?>
<input type="<?= e($type) ?>" name="<?= e($field) ?>" value="<?= e($value) ?>"<?php if(in_array($spec[1],['money','integer'],true)):?> min="0" max="<?= $spec[1]==='money'?'99999999.99':'2147483647' ?>" step="<?= $spec[1]==='money'?'0.01':'1' ?>"<?php elseif(in_array($spec[1],['text','email','password'],true)):?> maxlength="<?= (int)$spec[2] ?>"<?= ($spec[3]??false)?' required':'' ?><?php elseif($spec[1]==='time'||($spec[1]==='date'&&$spec[2])):?> required<?php endif;?>>
<?php endif;?></label><?php endforeach;?>
<?php if ($clinical_module==='medical_records'):?>
<?php if($doctor)patient_team_render_fields($pdo,(int)$doctor['id'],(int)($fixed['patient_id']??$record['patient_id']??0)?:null);?>
<?php prescription_fields($pdo,$isEdit?$id:null,$rxPost);?>
<?php if($doctor&&$isEdit):?><a class="btn wide" href="<?=e(BASE_URL.'/medical_records/tasks.php?record_id='.$id)?>">تعليمات الطبيب ومتابعة المهام</a><?php endif;?>
<?php endif;?>
<div class="form-actions"><button class="btn primary"<?= $blocked?' disabled aria-disabled="true"':'' ?>><?= $isEdit?'حفظ التعديلات':'حفظ السجل' ?></button><a class="btn" href="<?= e(BASE_URL.'/'.$return) ?>">إلغاء والعودة</a></div>
</form></div></div>
<?php require __DIR__.'/footer.php';?>
