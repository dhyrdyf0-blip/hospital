<?php
require_once __DIR__.'/../includes/functions.php';
require_role(['admin','reception']);

$page_title='إضافة طبيب';
require __DIR__.'/../includes/header.php';
?>
<div class="form-page">
<?php render_page_heading('إضافة طبيب', 'تسجيل بيانات الطبيب والتخصص ورسوم المعاينة.', 'doctors', ['label'=>'العودة إلى القائمة', 'path'=>'doctors/index.php', 'secondary'=>true]); ?>
<div class="panel"><h2>بيانات الطبيب</h2><form action="<?= BASE_URL ?>/doctors/index.php" method="post" class="form-grid">
<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
<label>رقم القسم<input type="number" name="department_id" required></label><label>اسم الطبيب<input type="text" name="full_name" required></label><label>التخصص<input type="text" name="specialization" ></label><label>الهاتف<input type="text" name="phone" ></label><label>البريد الإلكتروني<input type="email" name="email" ></label><label>رسوم المعاينة<input type="number" name="consultation_fee" ></label>
<div class="form-actions"><button class="btn primary">حفظ بيانات الطبيب</button><a class="btn" href="<?= BASE_URL ?>/doctors/index.php">إلغاء والعودة</a></div></form></div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
