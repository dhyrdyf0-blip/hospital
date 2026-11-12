<?php
require_once __DIR__.'/../includes/functions.php'; require_role(['admin','doctor','lab']);
if ($_SERVER['REQUEST_METHOD']==='POST') {
 verify_csrf();
 if (($_POST['action']??'')==='request') {
  $s=$pdo->prepare('INSERT INTO lab_requests(patient_id,doctor_id,test_id) VALUES(?,?,?)');
  try{$s->execute([(int)$_POST['patient_id'],(int)$_POST['doctor_id'],(int)$_POST['test_id']]);flash('تم تسجيل طلب الفحص.');}catch(PDOException $e){flash('تعذر تسجيل الطلب.','danger');}
 } else {
  $s=$pdo->prepare("UPDATE lab_requests SET result=?,status='completed' WHERE id=?");
  $s->execute([trim($_POST['result']), (int)$_POST['request_id']]); flash('تم حفظ نتيجة الفحص.');
 }
 redirect('laboratory/index.php');
}
$page_title='المختبر'; require __DIR__.'/../includes/header.php';
$patients=$pdo->query('SELECT id,full_name FROM patients ORDER BY full_name')->fetchAll(); $doctors=$pdo->query('SELECT id,full_name FROM doctors ORDER BY full_name')->fetchAll(); $tests=$pdo->query('SELECT * FROM lab_tests ORDER BY test_name')->fetchAll();
$rows=$pdo->query('SELECT lr.*,p.full_name patient,d.full_name doctor,t.test_name FROM lab_requests lr JOIN patients p ON p.id=lr.patient_id JOIN doctors d ON d.id=lr.doctor_id JOIN lab_tests t ON t.id=lr.test_id ORDER BY lr.request_date DESC')->fetchAll();
?>
<?php render_page_heading('المختبر والفحوصات', 'طلبات الفحوصات ونتائجها في مكان واحد.', 'laboratory'); ?><div class="panel"><h2>طلب فحص</h2><form method="post" class="form-grid"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="request">
<label>المريض<select name="patient_id" required><?php foreach($patients as $p): ?><option value="<?= $p['id'] ?>"><?= e($p['full_name']) ?></option><?php endforeach; ?></select></label>
<label>الطبيب<select name="doctor_id" required><?php foreach($doctors as $d): ?><option value="<?= $d['id'] ?>"><?= e($d['full_name']) ?></option><?php endforeach; ?></select></label>
<label>الفحص<select name="test_id" required><?php foreach($tests as $t): ?><option value="<?= $t['id'] ?>"><?= e($t['test_name']) ?> - <?= money($t['price']) ?></option><?php endforeach; ?></select></label><div class="form-actions"><button class="btn primary">تسجيل الطلب</button></div></form></div>
<div class="panel"><h2 class="section-heading"><span>طلبات الفحص والنتائج</span><span class="section-count"><?= count($rows) ?> سجل</span></h2><div class="table-wrap" role="region" tabindex="0" aria-label="طلبات الفحص والنتائج"><table><tr><th>المريض</th><th>الفحص</th><th>الطبيب</th><th>الحالة</th><th>النتيجة / تحديث</th></tr><?php table_empty_state($rows, 5, 'لا توجد سجلات حتى الآن. يمكنك إضافة سجل من النموذج أعلاه.'); ?><?php foreach($rows as $r): ?><tr><td><?= e($r['patient']) ?></td><td><?= e($r['test_name']) ?></td><td><?= e($r['doctor']) ?></td><td><?= status_badge((string)$r['status']) ?></td><td><?php if($r['status']==='pending'): ?><form method="post" class="inline-form"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="result"><input type="hidden" name="request_id" value="<?= $r['id'] ?>"><input name="result" aria-label="نتيجة الفحص" placeholder="النتيجة" required><button class="btn small">حفظ النتيجة</button></form><?php else: ?><?= e($r['result']) ?><?php endif; ?></td></tr><?php endforeach; ?></table></div></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
