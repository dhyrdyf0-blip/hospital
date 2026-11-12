<?php
require_once __DIR__.'/../includes/functions.php'; require_role(['admin','reception','doctor']);
if ($_SERVER['REQUEST_METHOD']==='POST') {
 verify_csrf(); $patient=(int)($_POST['patient_id']??0); $doctor=(int)($_POST['doctor_id']??0);
 $date=$_POST['appointment_date']??''; $time=$_POST['appointment_time']??''; $notes=trim($_POST['notes']??'');
 try {
  $s=$pdo->prepare("INSERT INTO appointments(patient_id,doctor_id,appointment_date,appointment_time,notes) VALUES(?,?,?,?,?)");
  $s->execute([$patient,$doctor,$date,$time,$notes]); flash('تم حجز الموعد.');
 } catch(PDOException $e) { flash('تعذر حجز الموعد. تأكدي من البيانات أو أن الفترة غير محجوزة للطبيب.','danger'); }
 redirect('appointments/index.php');
}
$page_title='المواعيد'; require __DIR__.'/../includes/header.php';
$patients=$pdo->query('SELECT id,patient_number,full_name FROM patients ORDER BY full_name')->fetchAll();
$doctors=$pdo->query('SELECT id,full_name FROM doctors ORDER BY full_name')->fetchAll();
$rows=$pdo->query('SELECT a.*,p.full_name patient,d.full_name doctor FROM appointments a JOIN patients p ON p.id=a.patient_id JOIN doctors d ON d.id=a.doctor_id ORDER BY appointment_date DESC,appointment_time DESC LIMIT 200')->fetchAll();
?>
<?php render_page_heading('إدارة المواعيد', 'حجز المواعيد ومتابعة جدول الزيارات وحالتها.', 'appointments'); ?><div class="panel"><h2>حجز موعد</h2><form method="post" class="form-grid"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
<label>المريض<select name="patient_id" required><option value="">اختاري المريض</option><?php foreach($patients as $p): ?><option value="<?= $p['id'] ?>"><?= e($p['patient_number'].' - '.$p['full_name']) ?></option><?php endforeach; ?></select></label>
<label>الطبيب<select name="doctor_id" required><option value="">اختاري الطبيب</option><?php foreach($doctors as $d): ?><option value="<?= $d['id'] ?>"><?= e($d['full_name']) ?></option><?php endforeach; ?></select></label>
<label>التاريخ<input type="date" name="appointment_date" required></label><label>الوقت<input type="time" name="appointment_time" required></label><label class="wide">ملاحظات<textarea name="notes"></textarea></label><div class="form-actions"><button class="btn primary">حجز الموعد</button></div></form></div>
<div class="panel"><h2 class="section-heading"><span>قائمة المواعيد</span><span class="section-count"><?= count($rows) ?> سجل</span></h2><div class="table-wrap" role="region" tabindex="0" aria-label="قائمة المواعيد"><table><tr><th>المريض</th><th>الطبيب</th><th>التاريخ</th><th>الوقت</th><th>الحالة</th><th>ملاحظات</th></tr><?php table_empty_state($rows, 6, 'لا توجد سجلات حتى الآن. يمكنك إضافة سجل من النموذج أعلاه.'); ?><?php foreach($rows as $r): ?><tr><td><?= e($r['patient']) ?></td><td><?= e($r['doctor']) ?></td><td><?= e($r['appointment_date']) ?></td><td><?= e($r['appointment_time']) ?></td><td><?= status_badge((string)$r['status']) ?></td><td><?= e($r['notes']) ?></td></tr><?php endforeach; ?></table></div></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
