<?php
require_once __DIR__.'/../includes/functions.php';
require_role(['admin','doctor','lab']);
$patients=$pdo->query('SELECT id,full_name FROM patients ORDER BY full_name')->fetchAll();
$doctors=$pdo->query('SELECT id,full_name FROM doctors ORDER BY full_name')->fetchAll();
$tests=$pdo->query('SELECT * FROM lab_tests ORDER BY test_name')->fetchAll();
$page_title='طلب فحص';
require __DIR__.'/../includes/header.php';
?>
<div class="form-page">
<?php render_page_heading('طلب فحص', 'اختيار المريض والطبيب والفحص المطلوب.', 'laboratory', ['label'=>'العودة إلى القائمة', 'path'=>'laboratory/index.php', 'secondary'=>true]); ?>
<div class="panel"><h2>بيانات طلب الفحص</h2><form action="<?= BASE_URL ?>/laboratory/index.php" method="post" class="form-grid"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="request">
<label>المريض<select name="patient_id" required><?php foreach($patients as $p): ?><option value="<?= $p['id'] ?>"><?= e($p['full_name']) ?></option><?php endforeach; ?></select></label>
<label>الطبيب<select name="doctor_id" required><?php foreach($doctors as $d): ?><option value="<?= $d['id'] ?>"><?= e($d['full_name']) ?></option><?php endforeach; ?></select></label>
<label>الفحص<select name="test_id" required><?php foreach($tests as $t): ?><option value="<?= $t['id'] ?>"><?= e($t['test_name']) ?> - <?= money($t['price']) ?></option><?php endforeach; ?></select></label><div class="form-actions"><button class="btn primary">تسجيل الطلب</button><a class="btn" href="<?= BASE_URL ?>/laboratory/index.php">إلغاء والعودة</a></div></form></div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
