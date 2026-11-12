<?php
require_once __DIR__.'/../includes/functions.php';
require_role(['admin','reception','doctor']);

$page_title='إضافة مريض';
require __DIR__.'/../includes/header.php';
?>
<div class="form-page">
<?php render_page_heading('إضافة مريض', 'تسجيل ملف المريض وبيانات التواصل.', 'patients', ['label'=>'العودة إلى القائمة', 'path'=>'patients/index.php', 'secondary'=>true]); ?>
<div class="panel"><h2>بيانات المريض</h2><form action="<?= BASE_URL ?>/patients/index.php" method="post" class="form-grid">
<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
<label>رقم الملف<input type="text" name="patient_number" required></label><label>اسم المريض<input type="text" name="full_name" required></label><label>الجنس<select name="gender" required><option value="">اختر</option><option value="male">ذكر</option><option value="female">أنثى</option></select></label><label>تاريخ الميلاد<input type="date" name="birth_date" ></label><label>رقم الهاتف<input type="text" name="phone" ></label><label>العنوان<input type="text" name="address" ></label><label>فصيلة الدم<input type="text" name="blood_type" ></label><label>هاتف للطوارئ<input type="text" name="emergency_contact" ></label>
<div class="form-actions"><button class="btn primary">حفظ بيانات المريض</button><a class="btn" href="<?= BASE_URL ?>/patients/index.php">إلغاء والعودة</a></div></form></div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
