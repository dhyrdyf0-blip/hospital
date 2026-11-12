<?php
require_once __DIR__.'/../includes/functions.php'; require_role(['admin','reception','doctor']);
if ($_SERVER['REQUEST_METHOD']==='POST') {
 verify_csrf();
 $vals=[];
 $vals[] = trim((string)($_POST['patient_number'] ?? ''));
 $vals[] = trim((string)($_POST['full_name'] ?? ''));
 $vals[] = trim((string)($_POST['gender'] ?? ''));
 $vals[] = trim((string)($_POST['birth_date'] ?? ''));
 $vals[] = trim((string)($_POST['phone'] ?? ''));
 $vals[] = trim((string)($_POST['address'] ?? ''));
 $vals[] = trim((string)($_POST['blood_type'] ?? ''));
 $vals[] = trim((string)($_POST['emergency_contact'] ?? ''));
 try {
  $stmt=$pdo->prepare("INSERT INTO patients (patient_number,full_name,gender,birth_date,phone,address,blood_type,emergency_contact) VALUES (?,?,?,?,?,?,?,?)");
  $stmt->execute($vals); flash('تمت إضافة السجل بنجاح.');
 } catch(PDOException $e) { flash('تعذر حفظ السجل. راجعي البيانات المدخلة.','danger'); }
 redirect('patients/index.php');
}
$page_title='إدارة المرضى'; require __DIR__.'/../includes/header.php';
$rows=$pdo->query("SELECT * FROM patients ORDER BY id DESC LIMIT 100")->fetchAll();
?>
<?php render_page_heading('إدارة المرضى', 'ملفات المرضى وبيانات التواصل في سجل موحّد.', 'patients'); ?>
<div class="panel"><h2>إضافة المريض</h2><form method="post" class="form-grid">
<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
<label>رقم الملف<input type="text" name="patient_number" required></label><label>اسم المريض<input type="text" name="full_name" required></label><label>الجنس<select name="gender" required><option value="">اختر</option><option value="male">ذكر</option><option value="female">أنثى</option></select></label><label>تاريخ الميلاد<input type="date" name="birth_date" ></label><label>رقم الهاتف<input type="text" name="phone" ></label><label>العنوان<input type="text" name="address" ></label><label>فصيلة الدم<input type="text" name="blood_type" ></label><label>هاتف للطوارئ<input type="text" name="emergency_contact" ></label>
<div class="form-actions"><button class="btn primary">حفظ بيانات المريض</button></div></form></div>
<div class="panel"><h2 class="section-heading"><span>ملفات المرضى</span><span class="section-count"><?= count($rows) ?> سجل</span></h2><div class="table-wrap" role="region" tabindex="0" aria-label="ملفات المرضى"><table><tr><th>#</th><th>رقم الملف</th><th>اسم المريض</th><th>الجنس</th><th>تاريخ الميلاد</th><th>رقم الهاتف</th><th>العنوان</th><th>فصيلة الدم</th><th>هاتف للطوارئ</th><th>تاريخ الإضافة</th></tr><?php table_empty_state($rows, 10, 'لا توجد سجلات حتى الآن. يمكنك إضافة سجل من النموذج أعلاه.'); ?><?php foreach($rows as $r): ?><tr><td><?= (int)$r['id'] ?></td><td><?= e($r["patient_number"]) ?></td><td><?= e($r["full_name"]) ?></td><td><?= e(display_label((string)$r['gender'])) ?></td><td><?= e($r["birth_date"]) ?></td><td><?= e($r["phone"]) ?></td><td><?= e($r["address"]) ?></td><td><?= e($r["blood_type"]) ?></td><td><?= e($r["emergency_contact"]) ?></td><td><?= e($r['created_at'] ?? $r['appointment_date'] ?? $r['record_date'] ?? '') ?></td></tr><?php endforeach; ?>
</table></div></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
