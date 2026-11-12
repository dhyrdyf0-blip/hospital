<?php
require_once __DIR__.'/../includes/functions.php'; require_role(['admin','reception']);
if ($_SERVER['REQUEST_METHOD']==='POST') {
 verify_csrf();
 $vals=[];
 $vals[] = trim((string)($_POST['department_id'] ?? ''));
 $vals[] = trim((string)($_POST['full_name'] ?? ''));
 $vals[] = trim((string)($_POST['specialization'] ?? ''));
 $vals[] = trim((string)($_POST['phone'] ?? ''));
 $vals[] = trim((string)($_POST['email'] ?? ''));
 $vals[] = trim((string)($_POST['consultation_fee'] ?? ''));
 try {
  $stmt=$pdo->prepare("INSERT INTO doctors (department_id,full_name,specialization,phone,email,consultation_fee) VALUES (?,?,?,?,?,?)");
  $stmt->execute($vals); flash('تمت إضافة السجل بنجاح.');
 } catch(PDOException $e) { flash('تعذر حفظ السجل. راجعي البيانات المدخلة.','danger'); }
 redirect('doctors/index.php');
}
$page_title='إدارة الأطباء'; require __DIR__.'/../includes/header.php';
$rows=$pdo->query("SELECT * FROM doctors ORDER BY id DESC LIMIT 100")->fetchAll();
?>
<?php render_page_heading('إدارة الأطباء', 'بيانات الفريق الطبي وتخصصاته ورسوم المعاينة.', 'doctors'); ?>
<div class="panel"><h2>إضافة الطبيب</h2><form method="post" class="form-grid">
<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
<label>رقم القسم<input type="number" name="department_id" required></label><label>اسم الطبيب<input type="text" name="full_name" required></label><label>التخصص<input type="text" name="specialization" ></label><label>الهاتف<input type="text" name="phone" ></label><label>البريد الإلكتروني<input type="email" name="email" ></label><label>رسوم المعاينة<input type="number" name="consultation_fee" ></label>
<div class="form-actions"><button class="btn primary">حفظ بيانات الطبيب</button></div></form></div>
<div class="panel"><h2 class="section-heading"><span>الفريق الطبي</span><span class="section-count"><?= count($rows) ?> سجل</span></h2><div class="table-wrap" role="region" tabindex="0" aria-label="الفريق الطبي"><table><tr><th>#</th><th>رقم القسم</th><th>اسم الطبيب</th><th>التخصص</th><th>الهاتف</th><th>البريد الإلكتروني</th><th>رسوم المعاينة</th><th>تاريخ الإضافة</th></tr><?php table_empty_state($rows, 8, 'لا توجد سجلات حتى الآن. يمكنك إضافة سجل من النموذج أعلاه.'); ?><?php foreach($rows as $r): ?><tr><td><?= (int)$r['id'] ?></td><td><?= e($r["department_id"]) ?></td><td><?= e($r["full_name"]) ?></td><td><?= e($r["specialization"]) ?></td><td><?= e($r["phone"]) ?></td><td><?= e($r["email"]) ?></td><td><?= money($r['consultation_fee']) ?></td><td><?= e($r['created_at'] ?? $r['appointment_date'] ?? $r['record_date'] ?? '') ?></td></tr><?php endforeach; ?>
</table></div></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
