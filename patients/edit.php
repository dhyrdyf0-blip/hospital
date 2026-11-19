<?php
require_once __DIR__.'/../includes/functions.php';
require_role(['admin','reception','doctor']);
$id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
$statement = $pdo->prepare('SELECT * FROM patients WHERE id=?');
$statement->execute([$id ?: 0]);
$patient = $statement->fetch();
if (!$patient) render_error(404, 'ملف المريض غير موجود', 'تحقق من الملف ثم عد إلى قائمة المرضى.');
$error = '';
$fields = ['patient_number'=>30,'full_name'=>150,'gender'=>6,'birth_date'=>10,'phone'=>30,'address'=>255,'blood_type'=>5,'emergency_contact'=>30];
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    foreach ($fields as $field=>$maximum) {
        if (!is_string($_POST[$field] ?? null)) {
            $error = 'تحقق من البيانات المدخلة.';
            continue;
        }
        $patient[$field] = trim($_POST[$field]);
        if (!preg_match('/^.{0,'.$maximum.'}$/us', $patient[$field])) $error = 'تجاوز أحد الحقول الطول المسموح أو يحتوي بيانات غير صالحة.';
    }
    if ($patient['patient_number']==='' || $patient['full_name']==='' || !in_array($patient['gender'], ['male','female'], true)) $error = 'رقم الملف واسم المريض والجنس بيانات مطلوبة.';
    $birthDate = $patient['birth_date'];
    if ($birthDate !== '' && $birthDate !== null) {
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/D', $birthDate) ? DateTimeImmutable::createFromFormat('!Y-m-d', $birthDate) : false;
        if (!$date || $date->format('Y-m-d') !== $birthDate || $date->format('Y') < '1000') $error = 'تاريخ الميلاد غير صالح.';
    }
    if (!$error) {
        try {
            $values = [];
            foreach ($fields as $field=>$maximum) $values[] = $field==='birth_date' && $patient[$field]==='' ? null : $patient[$field];
            $values[] = $patient['id'];
            $pdo->prepare('UPDATE patients SET patient_number=?,full_name=?,gender=?,birth_date=?,phone=?,address=?,blood_type=?,emergency_contact=? WHERE id=?')->execute($values);
            flash('تم تحديث ملف المريض بنجاح.');
            redirect('patients/index.php');
        } catch (PDOException $exception) {
            $error = operation_error($exception, 'تعذر تحديث ملف المريض.');
        }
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
</form></div></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
