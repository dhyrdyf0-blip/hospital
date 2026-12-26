<?php
require_once __DIR__.'/../includes/functions.php';
require_once __DIR__.'/../includes/billing.php';
require_role(['admin','accountant','reception']);
$id=filter_var($_GET['id']??'',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$query=$pdo->prepare('SELECT * FROM invoices WHERE archived_at IS NULL AND id=?');
$query->execute([$id?:0]);
$invoice=$query->fetch();
if (!$invoice) render_error(404,'الفاتورة غير موجودة','تحقق من الفاتورة ثم عد إلى قائمة الفواتير.');
$lines=hospital_invoice_lines($pdo,(int)$id);
$structured=(bool)$lines;
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    try {
        hospital_invoice_edit($pdo,(int)$id,$_POST);
        flash('تم حفظ التعديلات بنجاح.');
        redirect('billing/index.php');
    } catch (Throwable $exception) {
        $error=$exception instanceof DomainException?$exception->getMessage():operation_error($exception,'تعذر حفظ التعديلات.');
        if (is_string($_POST['patient_id']??null)) $invoice['patient_id']=$_POST['patient_id'];
        if ($structured) $lines=hospital_invoice_draft_lines($_POST);
        elseif (is_string($_POST['total_amount']??null)) $invoice['total_amount']=$_POST['total_amount'];
    }
}
$patients=$pdo->query('SELECT id,patient_number,full_name FROM patients WHERE archived_at IS NULL ORDER BY full_name,id')->fetchAll();
$page_title='تعديل الفاتورة';
require __DIR__.'/../includes/header.php';
?>
<div class="form-page"><?php render_page_heading($page_title,'راجع البيانات ثم احفظ التعديلات.','billing',['label'=>'العودة إلى القائمة','path'=>'billing/index.php','secondary'=>true]); ?>
<div class="panel"><h2>بيانات الفاتورة</h2>
<p class="muted">المبلغ المدفوع: <?= money($invoice['paid_amount']) ?>. تُسجّل المدفوعات من إجراء تسجيل دفعة.</p>
<?php if ($error): ?><div class="alert danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<form method="post" class="form-grid"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
<label class="wide">المريض<select name="patient_id" required><option value="">اختر</option><?php foreach ($patients as $p): ?><option value="<?= (int)$p['id'] ?>"<?= (string)$invoice['patient_id']===(string)$p['id']?' selected':'' ?>><?= e($p['patient_number'].' — '.$p['full_name']) ?></option><?php endforeach; ?></select></label>
<?php if ($structured): hospital_invoice_render_lines($lines); else: ?>
<p class="muted wide">فاتورة قديمة لا تتضمن تفاصيل بنود الخدمات. لا تتغير أرصدتها تلقائيًا ولا تُنشأ لها بنود تخمينية.</p>
<label>إجمالي الفاتورة<input type="number" name="total_amount" min="0" max="99999999.99" step=".01" value="<?= e($invoice['total_amount']) ?>" required></label>
<?php endif; ?>
<div class="form-actions"><button class="btn primary">حفظ التعديلات</button><a class="btn" href="<?= e(BASE_URL) ?>/billing/index.php">إلغاء والعودة</a></div>
</form></div></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
