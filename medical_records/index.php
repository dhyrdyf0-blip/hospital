<?php
require_once __DIR__.'/../includes/functions.php'; require_role(['admin','doctor']);
if ($_SERVER['REQUEST_METHOD']==='POST') {
 verify_csrf(); $s=$pdo->prepare('INSERT INTO medical_records(patient_id,doctor_id,diagnosis,treatment,prescription) VALUES(?,?,?,?,?)');
 try { $s->execute([(int)$_POST['patient_id'],(int)$_POST['doctor_id'],trim($_POST['diagnosis']),trim($_POST['treatment']),trim($_POST['prescription'])]); flash('تم حفظ السجل الطبي.'); }
 catch(PDOException $e){ flash('تعذر حفظ السجل الطبي.','danger'); } redirect('medical_records/index.php');
}
$page_title='السجلات الطبية'; require __DIR__.'/../includes/header.php';
$patients=$pdo->query('SELECT id,full_name FROM patients ORDER BY full_name')->fetchAll(); $doctors=$pdo->query('SELECT id,full_name FROM doctors ORDER BY full_name')->fetchAll();
$rows=$pdo->query('SELECT m.*,p.full_name patient,d.full_name doctor FROM medical_records m JOIN patients p ON p.id=m.patient_id JOIN doctors d ON d.id=m.doctor_id ORDER BY m.record_date DESC')->fetchAll();
?>
<?php render_page_heading('السجلات الطبية', 'التشخيصات والعلاجات والوصفات المرتبطة بكل مريض.', 'medical_records'); ?><div class="panel"><h2>إضافة سجل طبي</h2><form method="post" class="form-grid"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
<label>المريض<select name="patient_id" required><option value="">اختاري</option><?php foreach($patients as $p): ?><option value="<?= $p['id'] ?>"><?= e($p['full_name']) ?></option><?php endforeach; ?></select></label>
<label>الطبيب<select name="doctor_id" required><option value="">اختاري</option><?php foreach($doctors as $d): ?><option value="<?= $d['id'] ?>"><?= e($d['full_name']) ?></option><?php endforeach; ?></select></label>
<label class="wide">التشخيص<textarea name="diagnosis" required></textarea></label><label class="wide">العلاج<textarea name="treatment"></textarea></label><label class="wide">الوصفة<textarea name="prescription"></textarea></label><div class="form-actions"><button class="btn primary">حفظ السجل</button></div></form></div>
<div class="panel"><h2 class="section-heading"><span>السجلات السابقة</span><span class="section-count"><?= count($rows) ?> سجل</span></h2><div class="table-wrap" role="region" tabindex="0" aria-label="السجلات السابقة"><table><tr><th>المريض</th><th>الطبيب</th><th>التشخيص</th><th>العلاج</th><th>الوصفة</th><th>التاريخ</th></tr><?php table_empty_state($rows, 6, 'لا توجد سجلات حتى الآن. يمكنك إضافة سجل من النموذج أعلاه.'); ?><?php foreach($rows as $r): ?><tr><td><?= e($r['patient']) ?></td><td><?= e($r['doctor']) ?></td><td><?= e($r['diagnosis']) ?></td><td><?= e($r['treatment']) ?></td><td><?= e($r['prescription']) ?></td><td><?= e($r['record_date']) ?></td></tr><?php endforeach; ?></table></div></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
