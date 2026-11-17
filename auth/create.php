<?php
require_once __DIR__.'/../includes/functions.php';
require_role(['admin']);

$page_title='إضافة مستخدم';
require __DIR__.'/../includes/header.php';
?>
<div class="form-page">
<?php render_page_heading('إضافة مستخدم', 'إنشاء حساب لفريق العمل وتحديد صلاحية الوصول.', 'auth', ['label'=>'العودة إلى القائمة', 'path'=>'auth/users.php', 'secondary'=>true]); ?>
<div class="panel"><h2>بيانات المستخدم</h2><form action="<?= BASE_URL ?>/auth/users.php" method="post" class="form-grid">
<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
<label>الاسم الكامل<input name="full_name" required></label><label>اسم المستخدم<input name="username" required></label>
<label>كلمة المرور (12 حرفًا على الأقل، تتضمن حروفًا كبيرة وصغيرة ورقمًا ورمزًا)<input type="password" name="password" minlength="12" maxlength="72" required></label>
<label>الصلاحية<select name="role"><?php foreach(['admin'=>'مدير','doctor'=>'طبيب','reception'=>'استقبال','pharmacist'=>'صيدلي','accountant'=>'محاسب','lab'=>'مختبر'] as $k=>$v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?></select></label>
<div class="form-actions"><button class="btn primary">حفظ المستخدم</button><a class="btn" href="<?= BASE_URL ?>/auth/users.php">إلغاء والعودة</a></div></form></div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
