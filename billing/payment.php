<?php
require_once __DIR__.'/../includes/functions.php';
require_role(['admin','accountant','reception']);
$id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
$stmt = $pdo->prepare('SELECT i.*,p.full_name patient FROM `invoices` i JOIN `patients` p ON p.id=i.patient_id WHERE i.archived_at IS NULL AND p.archived_at IS NULL AND (i.id=?)');
$stmt->execute([$id ?: 0]);
$invoice = $stmt->fetch();
if (!$invoice) render_error(404, 'الفاتورة غير موجودة', 'تحقق من الفاتورة ثم عد إلى قائمة الفواتير.');
$remaining = (float)$invoice['total_amount'] - (float)$invoice['paid_amount'];
if ($remaining <= 0) render_error(409, 'الفاتورة مدفوعة بالكامل', 'لا توجد دفعات متبقية على هذه الفاتورة.');
$recovered=recovery_values('billing/payment.php?id='.$id);
$page_title='تسجيل دفعة';
require __DIR__.'/../includes/header.php';
?>
<div class="form-page">
<?php render_page_heading('تسجيل دفعة', 'راجع الفاتورة ثم أدخل مبلغ الدفعة وطريقة الدفع.', 'billing', ['label'=>'العودة إلى الفواتير', 'path'=>'billing/index.php', 'secondary'=>true]); ?>
<div class="panel"><h2>ملخص الفاتورة</h2><dl class="record-summary"><div><dt>رقم الفاتورة</dt><dd>#<?= (int)$invoice['id'] ?></dd></div><div><dt>المريض</dt><dd><?= e($invoice['patient']) ?></dd></div><div><dt>الإجمالي</dt><dd><?= money($invoice['total_amount']) ?></dd></div><div><dt>المدفوع</dt><dd><?= money($invoice['paid_amount']) ?></dd></div><div><dt>المتبقي</dt><dd class="amount-due"><?= money($remaining) ?></dd></div></dl>
<form action="<?= BASE_URL ?>/billing/index.php" method="post" class="form-grid"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="payment"><input type="hidden" name="invoice_id" value="<?= (int)$invoice['id'] ?>">
<label>مبلغ الدفعة<input type="number" name="amount" value="<?= e($recovered['amount']??'') ?>" step=".01" min=".01" max="<?= e(number_format($remaining, 2, '.', '')) ?>" required></label><label>طريقة الدفع<select name="payment_method"><option value="cash"<?= ($recovered['payment_method']??'cash')==='cash'?' selected':'' ?>>نقدًا</option><option value="card"<?= ($recovered['payment_method']??'cash')==='card'?' selected':'' ?>>بطاقة</option><option value="transfer"<?= ($recovered['payment_method']??'cash')==='transfer'?' selected':'' ?>>تحويل</option></select></label>
<div class="form-actions"><button class="btn primary">تسجيل الدفعة</button><a class="btn" href="<?= BASE_URL ?>/billing/index.php">إلغاء والعودة</a></div></form></div></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
