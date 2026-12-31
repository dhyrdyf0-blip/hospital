<?php
require_once __DIR__.'/../includes/functions.php';
require_once __DIR__.'/../includes/clinical.php';
require_role(['admin','reception','doctor']);
$id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
if(($_SESSION['role']??'')==='doctor'){clinical_require_doctor($pdo);if(!$id||!clinical_patient_access($pdo,(int)$id))render_error(403,'ملف المريض غير متاح','اختر مريضًا مرتبطًا بك.');}
$statement = $pdo->prepare('SELECT * FROM `patients` WHERE archived_at IS NULL AND (id=?)');
$statement->execute([$id ?: 0]);
$patient = $statement->fetch();
if (!$patient) render_error(404, 'ملف المريض غير موجود', 'تحقق من الملف ثم عد إلى قائمة المرضى.');
$error = '';
$fields = create_definitions()['patients']['fields'];
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    foreach($fields as $field=>$spec) if(is_string($_POST[$field]??null)) $patient[$field]=trim($_POST[$field]);
    try {
        $values=validate_form_fields($pdo,$fields,$_POST);
        $pdo->beginTransaction();
        if(($_SESSION['role']??'')==='doctor'&&!clinical_patient_access($pdo,(int)$id))throw new DomainException('ملف المريض غير متاح.');
        $statement=$pdo->prepare('SELECT id FROM `patients` WHERE archived_at IS NULL AND (id=?) FOR UPDATE');$statement->execute([$id]);
        if(!$statement->fetchColumn())throw new DomainException('الملف لم يعد متاحًا للتعديل.');
        $pdo->prepare('UPDATE patients SET patient_number=?,full_name=?,gender=?,birth_date=?,phone=?,address=?,blood_type=?,emergency_contact=? WHERE id=?')->execute([...array_values($values),$id]);
        audit_mutation($pdo, 'update', 'patients', (int)$id);
        $pdo->commit();flash('تم تحديث ملف المريض بنجاح.');redirect('patients/index.php');
    } catch(Throwable $exception) {
        if($pdo->inTransaction())$pdo->rollBack();
        $error=$exception instanceof DomainException?$exception->getMessage():operation_error($exception,'تعذر تحديث ملف المريض.');
    }
}
$page_title = 'تعديل ملف المريض';
require __DIR__.'/../includes/header.php';
?>
<div class="form-page">
<?php render_page_heading('تعديل ملف المريض', 'تحديث بيانات الملف ومعلومات التواصل.', 'patients', ['label'=>'العودة إلى المرضى','path'=>'patients/index.php','secondary'=>true]); ?>
<div class="panel"><h2>بيانات المريض</h2>
<?php if ($error): ?><div class="alert danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<form method="post" class="form-grid">
<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
<label>رقم الملف<input name="patient_number" maxlength="30" value="<?= e($patient['patient_number']) ?>" required></label>
<label>اسم المريض<input name="full_name" maxlength="150" value="<?= e($patient['full_name']) ?>" required></label>
<label>الجنس<select name="gender" required><option value="male"<?= $patient['gender']==='male' ? ' selected' : '' ?>>ذكر</option><option value="female"<?= $patient['gender']==='female' ? ' selected' : '' ?>>أنثى</option></select></label>
<label>تاريخ الميلاد<input type="date" name="birth_date" value="<?= e($patient['birth_date']) ?>"></label>
<label>رقم الهاتف<input type="tel" name="phone" maxlength="30" value="<?= e($patient['phone']) ?>"></label>
<label>العنوان<input name="address" maxlength="255" value="<?= e($patient['address']) ?>"></label>
<label>فصيلة الدم<input name="blood_type" maxlength="5" value="<?= e($patient['blood_type']) ?>"></label>
<label>هاتف للطوارئ<input type="tel" name="emergency_contact" maxlength="30" value="<?= e($patient['emergency_contact']) ?>"></label>
<div class="form-actions"><button class="btn primary">حفظ التعديلات</button><a class="btn" href="<?= BASE_URL ?>/patients/index.php">إلغاء والعودة</a></div>
</form><?php if(($_SESSION['role']??'')==='doctor'):?><a class="btn" href="<?=e(BASE_URL.'/patients/team.php?id='.(int)$id)?>">تعديل الفريق المسؤول</a><?php endif;?></div></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
