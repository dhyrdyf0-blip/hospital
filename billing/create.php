<?php
require_once __DIR__.'/../includes/functions.php';
require_role(['admin','accountant','reception']);
$patients=$pdo->query('SELECT id,full_name FROM patients ORDER BY full_name')->fetchAll();
$page_title='إنشاء فاتورة';
require __DIR__.'/../includes/header.php';
?>
<div class="form-page">
<?php render_page_heading('إنشاء فاتورة', 'اختيار المريض وتسجيل إجمالي الفاتورة.', 'billing', ['label'=>'العودة إلى القائمة', 'path'=>'billing/index.php', 'secondary'=>true]); ?>
<div class="panel"><h2>بيانات الفاتورة</h2><form action="<?= BASE_URL ?>/billing/index.php" method="post" class="form-grid"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="invoice"><label>المريض<select name="patient_id" required><?php foreach($patients as $p): ?><option value="<?= $p['id'] ?>"><?= e($p['full_name']) ?></option><?php endforeach; ?></select></label><label>إجمالي الفاتورة<input type="number" step=".01" min=".01" name="total_amount" required></label><div class="form-actions"><button class="btn primary">إنشاء الفاتورة</button><a class="btn" href="<?= BASE_URL ?>/billing/index.php">إلغاء والعودة</a></div></form></div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
