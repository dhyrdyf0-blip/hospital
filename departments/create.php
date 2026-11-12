<?php
require_once __DIR__.'/../includes/functions.php';
require_role(['admin']);

$page_title='إضافة قسم';
require __DIR__.'/../includes/header.php';
?>
<div class="form-page">
<?php render_page_heading('إضافة قسم', 'تسجيل اسم القسم ووصفه التعريفي.', 'departments', ['label'=>'العودة إلى القائمة', 'path'=>'departments/index.php', 'secondary'=>true]); ?>
<div class="panel"><h2>بيانات القسم</h2><form action="<?= BASE_URL ?>/departments/index.php" method="post" class="form-grid">
<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
<label>اسم القسم<input type="text" name="name" required></label><label>الوصف<textarea name="description" ></textarea></label>
<div class="form-actions"><button class="btn primary">حفظ بيانات القسم</button><a class="btn" href="<?= BASE_URL ?>/departments/index.php">إلغاء والعودة</a></div></form></div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
