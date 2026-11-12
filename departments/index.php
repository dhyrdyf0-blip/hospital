<?php
require_once __DIR__.'/../includes/functions.php'; require_role(['admin']);
if ($_SERVER['REQUEST_METHOD']==='POST') {
 verify_csrf();
 $vals=[];
 $vals[] = trim((string)($_POST['name'] ?? ''));
 $vals[] = trim((string)($_POST['description'] ?? ''));
 try {
  $stmt=$pdo->prepare("INSERT INTO departments (name,description) VALUES (?,?)");
  $stmt->execute($vals); flash('تمت إضافة السجل بنجاح.');
 } catch(PDOException $e) { flash('تعذر حفظ السجل. راجعي البيانات المدخلة.','danger'); }
 redirect('departments/index.php');
}
$page_title='إدارة الأقسام'; require __DIR__.'/../includes/header.php';
$rows=$pdo->query("SELECT * FROM departments ORDER BY id DESC LIMIT 100")->fetchAll();
?>
<?php render_page_heading('إدارة الأقسام', 'تنظيم أقسام المستشفى وبياناتها التعريفية.', 'departments'); ?>
<div class="panel"><h2>إضافة القسم</h2><form method="post" class="form-grid">
<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
<label>اسم القسم<input type="text" name="name" required></label><label>الوصف<textarea name="description" ></textarea></label>
<div class="form-actions"><button class="btn primary">حفظ بيانات القسم</button></div></form></div>
<div class="panel"><h2 class="section-heading"><span>الأقسام المسجلة</span><span class="section-count"><?= count($rows) ?> سجل</span></h2><div class="table-wrap" role="region" tabindex="0" aria-label="الأقسام المسجلة"><table><tr><th>#</th><th>اسم القسم</th><th>الوصف</th><th>تاريخ الإضافة</th></tr><?php table_empty_state($rows, 4, 'لا توجد سجلات حتى الآن. يمكنك إضافة سجل من النموذج أعلاه.'); ?><?php foreach($rows as $r): ?><tr><td><?= (int)$r['id'] ?></td><td><?= e($r["name"]) ?></td><td><?= e($r["description"]) ?></td><td><?= e($r['created_at'] ?? $r['appointment_date'] ?? $r['record_date'] ?? '') ?></td></tr><?php endforeach; ?>
</table></div></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
