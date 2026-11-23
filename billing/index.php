<?php
require_once __DIR__.'/../includes/functions.php'; require_role(['admin','accountant','reception']);
if ($_SERVER['REQUEST_METHOD']==='POST') {
 verify_csrf();
 if(($_POST['action']??'')==='invoice') {
  $s=$pdo->prepare('INSERT INTO invoices(patient_id,total_amount) VALUES(?,?)');
  try{$s->execute([(int)$_POST['patient_id'],(float)$_POST['total_amount']]);flash('تم إنشاء الفاتورة.');}catch(PDOException $e){ $operation_exception = $e; flash(operation_error($operation_exception, 'تعذر إنشاء الفاتورة.'),'danger');}
 } else {
  try{$pdo->beginTransaction();$id=(int)$_POST['invoice_id'];$amount=(float)$_POST['amount'];if($amount<=0)throw new Exception();$s=$pdo->prepare('SELECT total_amount,paid_amount FROM invoices WHERE id=? FOR UPDATE');$s->execute([$id]);$inv=$s->fetch();if(!$inv||$amount>((float)$inv['total_amount']-(float)$inv['paid_amount']))throw new Exception();$pdo->prepare('INSERT INTO payments(invoice_id,amount,payment_method) VALUES(?,?,?)')->execute([$id,$amount,$_POST['payment_method']]);$paid=(float)$inv['paid_amount']+$amount;$status=$paid >= (float)$inv['total_amount']?'paid':'partial';$pdo->prepare('UPDATE invoices SET paid_amount=?,status=? WHERE id=?')->execute([$paid,$status,$id]);$pdo->commit();flash('تم تسجيل الدفعة.');}catch(Throwable $e){ $operation_exception = $e; if($pdo->inTransaction())$pdo->rollBack();flash(operation_error($operation_exception, 'تعذر تسجيل الدفعة. تحققي من المبلغ ورقم الفاتورة.'),'danger');}
 }
 redirect('billing/index.php');
}
$page_title='الفواتير والمدفوعات';require __DIR__.'/../includes/header.php';$billing_table=paginate_table($pdo, 'SELECT i.*,i.total_amount-i.paid_amount remaining,p.full_name patient FROM invoices i JOIN patients p ON p.id=i.patient_id', ['id'=>'#','patient'=>'المريض','total_amount'=>'الإجمالي','paid_amount'=>'المدفوع','remaining'=>'المتبقي','status'=>'الحالة','__actions'=>'الإجراءات'], 'billing', 'الفواتير', ['id'=>'desc']);
$rows=$billing_table['rows'];
?>
<?php render_page_heading('الفواتير والمدفوعات', 'إنشاء الفواتير وتسجيل الدفعات ومتابعة المستحقات.', 'billing', ['label'=>'إنشاء فاتورة', 'path'=>'billing/create.php']); ?>
<div class="panel"><h2 class="section-heading"><span>الفواتير</span><span class="section-count"><?= $billing_table['filtered'] ?> سجل</span></h2><?php render_table_controls($billing_table); ?><div class="table-wrap" id="<?= e($billing_table['id']) ?>" role="region" tabindex="0" aria-label="الفواتير"><table><?php render_table_header($billing_table); ?><tbody><?php table_empty_state($rows, 7, 'لا توجد سجلات حتى الآن. استخدم زر «إنشاء فاتورة» أعلى الصفحة للبدء.'); ?><?php foreach($rows as $r): ?><tr><td><?= $r['id'] ?></td><td><?= e($r['patient']) ?></td><td><?= money($r['total_amount']) ?></td><td><?= money($r['paid_amount']) ?></td><td><?= money($r['total_amount']-$r['paid_amount']) ?></td><td><?= status_badge((string)$r['status']) ?></td><td><div class="row-actions"><?php render_record_edit_link('billing', (int)$r['id']); render_record_delete_link('billing', (int)$r['id']); ?><?php if($r['status']!=='paid'): ?><a class="btn small" href="<?= BASE_URL ?>/billing/payment.php?id=<?= (int)$r['id'] ?>">تسجيل دفعة</a><?php else: ?><span class="muted">لا توجد دفعات متبقية</span><?php endif; ?></div></td></tr><?php endforeach; ?></tbody></table></div><?php render_table_pagination($billing_table); ?></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
