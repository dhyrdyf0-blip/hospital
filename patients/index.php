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
<?php render_page_heading('إدارة المرضى', 'ملفات المرضى وبيانات التواصل في سجل موحّد.', 'patients', ['label'=>'إضافة مريض', 'path'=>'patients/create.php']); ?>

<div class="panel"><h2 class="section-heading"><span>ملفات المرضى</span><span class="section-count"><?= count($rows) ?> سجل</span></h2><div class="table-wrap" role="region" tabindex="0" aria-label="ملفات المرضى"><table><tr><th>#</th><th>رقم الملف</th><th>اسم المريض</th><th>الجنس</th><th>تاريخ الميلاد</th><th>رقم الهاتف</th><th>العنوان</th><th>فصيلة الدم</th><th>هاتف للطوارئ</th><th>تاريخ الإضافة</th></tr><?php table_empty_state($rows, 10, 'لا توجد سجلات حتى الآن. استخدم زر «إضافة مريض» أعلى الصفحة للبدء.'); ?><?php foreach($rows as $r): ?><tr><td><?= (int)$r['id'] ?></td><td><?= e($r["patient_number"]) ?></td><td><?= e($r["full_name"]) ?></td><td><?= e(display_label((string)$r['gender'])) ?></td><td><?= e($r["birth_date"]) ?></td><td><?= e($r["phone"]) ?></td><td><?= e($r["address"]) ?></td><td><?= e($r["blood_type"]) ?></td><td><?= e($r["emergency_contact"]) ?></td><td><?= e($r['created_at'] ?? $r['appointment_date'] ?? $r['record_date'] ?? '') ?></td></tr><?php endforeach; ?>
</table></div></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
