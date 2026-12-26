<?php
require_once __DIR__.'/../includes/functions.php';
require_once __DIR__.'/../includes/billing.php';
require_role(['admin','accountant','reception']);
$values=recovery_values('billing/create.php');
$lines=$values['lines']??[];
$patients=$pdo->query('SELECT id,patient_number,full_name FROM patients WHERE archived_at IS NULL ORDER BY full_name,id')->fetchAll();
$page_title='إنشاء فاتورة';
require __DIR__.'/../includes/header.php';
?>
<div class="form-page"><?php render_page_heading($page_title,'أضف الخدمات والكميات وسعر الوحدة. يُحسب المبلغ من البنود.','billing',['label'=>'العودة إلى القائمة','path'=>'billing/index.php','secondary'=>true]); ?>
<div class="panel"><h2>بيانات الفاتورة</h2>
<form method="post" action="<?= e(BASE_URL) ?>/billing/index.php" class="form-grid">
<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="invoice">
<label class="wide">المريض<select name="patient_id" required><option value="">اختر</option><?php foreach ($patients as $p): ?><option value="<?= (int)$p['id'] ?>"<?= (string)($values['patient_id']??'')===(string)$p['id']?' selected':'' ?>><?= e($p['patient_number'].' — '.$p['full_name']) ?></option><?php endforeach; ?></select></label>
<?php hospital_invoice_render_lines($lines); ?>
<div class="form-actions"><button class="btn primary">حفظ السجل</button><a class="btn" href="<?= e(BASE_URL) ?>/billing/index.php">إلغاء والعودة</a></div>
</form></div></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
