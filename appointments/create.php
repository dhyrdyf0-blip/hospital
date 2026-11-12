<?php
require_once __DIR__.'/../includes/functions.php';
require_role(['admin','reception','doctor']);
$patients=$pdo->query('SELECT id,patient_number,full_name FROM patients ORDER BY full_name')->fetchAll();
$doctors=$pdo->query('SELECT id,full_name FROM doctors ORDER BY full_name')->fetchAll();
$page_title='حجز موعد';
require __DIR__.'/../includes/header.php';
?>
<div class="form-page">
<?php render_page_heading('حجز موعد', 'اختيار المريض والطبيب وتحديد تاريخ الزيارة ووقتها.', 'appointments', ['label'=>'العودة إلى القائمة', 'path'=>'appointments/index.php', 'secondary'=>true]); ?>
<div class="panel"><h2>بيانات الموعد</h2><form action="<?= BASE_URL ?>/appointments/index.php" method="post" class="form-grid"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
<label>المريض<select name="patient_id" required><option value="">اختاري المريض</option><?php foreach($patients as $p): ?><option value="<?= $p['id'] ?>"><?= e($p['patient_number'].' - '.$p['full_name']) ?></option><?php endforeach; ?></select></label>
<label>الطبيب<select name="doctor_id" required><option value="">اختاري الطبيب</option><?php foreach($doctors as $d): ?><option value="<?= $d['id'] ?>"><?= e($d['full_name']) ?></option><?php endforeach; ?></select></label>
<label>التاريخ<input type="date" name="appointment_date" required></label><label>الوقت<input type="time" name="appointment_time" required></label><label class="wide">ملاحظات<textarea name="notes"></textarea></label><div class="form-actions"><button class="btn primary">حجز الموعد</button><a class="btn" href="<?= BASE_URL ?>/appointments/index.php">إلغاء والعودة</a></div></form></div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
