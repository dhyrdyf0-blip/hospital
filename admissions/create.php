<?php
require_once __DIR__.'/../includes/functions.php';
require_role(['admin','reception']);
$patients=$pdo->query('SELECT id,full_name FROM patients ORDER BY full_name')->fetchAll();
$rooms=$pdo->query("SELECT * FROM rooms WHERE status='available' ORDER BY room_number")->fetchAll();
$page_title='تنويم مريض';
require __DIR__.'/../includes/header.php';
?>
<div class="form-page">
<?php render_page_heading('تنويم مريض', 'اختيار المريض وغرفة متاحة لتسجيل التنويم.', 'admissions', ['label'=>'العودة إلى القائمة', 'path'=>'admissions/index.php', 'secondary'=>true]); ?>
<div class="panel"><h2>بيانات التنويم</h2><form action="<?= BASE_URL ?>/admissions/index.php" method="post" class="form-grid"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="admit">
<label>المريض<select name="patient_id" required><?php foreach($patients as $p): ?><option value="<?= $p['id'] ?>"><?= e($p['full_name']) ?></option><?php endforeach; ?></select></label>
<label>الغرفة المتاحة<select name="room_id" required><?php foreach($rooms as $r): ?><option value="<?= $r['id'] ?>"><?= e($r['room_number'].' - '.$r['room_type'].' - '.money($r['daily_price'])) ?></option><?php endforeach; ?></select></label><div class="form-actions"><button class="btn primary">تسجيل التنويم</button><a class="btn" href="<?= BASE_URL ?>/admissions/index.php">إلغاء والعودة</a></div></form></div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
