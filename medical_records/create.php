<?php
require_once __DIR__.'/../includes/functions.php';
require_role(['admin','doctor']);
$patients=$pdo->query('SELECT id,full_name FROM patients ORDER BY full_name')->fetchAll();
$doctors=$pdo->query('SELECT id,full_name FROM doctors ORDER BY full_name')->fetchAll();
$page_title='إضافة سجل طبي';
require __DIR__.'/../includes/header.php';
?>
<div class="form-page">
<?php render_page_heading('إضافة سجل طبي', 'تسجيل التشخيص والعلاج والوصفة للمريض.', 'medical_records', ['label'=>'العودة إلى القائمة', 'path'=>'medical_records/index.php', 'secondary'=>true]); ?>
<div class="panel"><h2>بيانات السجل الطبي</h2><form action="<?= BASE_URL ?>/medical_records/index.php" method="post" class="form-grid"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
<label>المريض<select name="patient_id" required><option value="">اختاري</option><?php foreach($patients as $p): ?><option value="<?= $p['id'] ?>"><?= e($p['full_name']) ?></option><?php endforeach; ?></select></label>
<label>الطبيب<select name="doctor_id" required><option value="">اختاري</option><?php foreach($doctors as $d): ?><option value="<?= $d['id'] ?>"><?= e($d['full_name']) ?></option><?php endforeach; ?></select></label>
<label class="wide">التشخيص<textarea name="diagnosis" required></textarea></label><label class="wide">العلاج<textarea name="treatment"></textarea></label><label class="wide">الوصفة<textarea name="prescription"></textarea></label><div class="form-actions"><button class="btn primary">حفظ السجل</button><a class="btn" href="<?= BASE_URL ?>/medical_records/index.php">إلغاء والعودة</a></div></form></div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
