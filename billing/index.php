<?php
require_once __DIR__.'/../includes/functions.php'; require_role(['admin','accountant','reception']);
if ($_SERVER['REQUEST_METHOD']==='POST') {
 verify_csrf();
 if(($_POST['action']??'')==='invoice') {
  $s=$pdo->prepare('INSERT INTO invoices(patient_id,total_amount) VALUES(?,?)');
  try{$s->execute([(int)$_POST['patient_id'],(float)$_POST['total_amount']]);flash('تم إنشاء الفاتورة.');}catch(PDOException $e){flash('تعذر إنشاء الفاتورة.','danger');}
 } else {
  try{$pdo->beginTransaction();$id=(int)$_POST['invoice_id'];$amount=(float)$_POST['amount'];if($amount<=0)throw new Exception();$s=$pdo->prepare('SELECT total_amount,paid_amount FROM invoices WHERE id=? FOR UPDATE');$s->execute([$id]);$inv=$s->fetch();if(!$inv||$amount>((float)$inv['total_amount']-(float)$inv['paid_amount']))throw new Exception();$pdo->prepare('INSERT INTO payments(invoice_id,amount,payment_method) VALUES(?,?,?)')->execute([$id,$amount,$_POST['payment_method']]);$paid=(float)$inv['paid_amount']+$amount;$status=$paid >= (float)$inv['total_amount']?'paid':'partial';$pdo->prepare('UPDATE invoices SET paid_amount=?,status=? WHERE id=?')->execute([$paid,$status,$id]);$pdo->commit();flash('تم تسجيل الدفعة.');}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();flash('تعذر تسجيل الدفعة. تحققي من المبلغ ورقم الفاتورة.','danger');}
 }
 redirect('billing/index.php');
}
$page_title='الفواتير والمدفوعات';require __DIR__.'/../includes/header.php';$rows=$pdo->query('SELECT i.*,p.full_name patient FROM invoices i JOIN patients p ON p.id=i.patient_id ORDER BY i.id DESC')->fetchAll();
?>
<?php render_page_heading('الفواتير والمدفوعات', 'إنشاء الفواتير وتسجيل الدفعات ومتابعة المستحقات.', 'billing', ['label'=>'إنشاء فاتورة', 'path'=>'billing/create.php']); ?>
<div class="panel"><h2 class="section-heading"><span>الفواتير</span><span class="section-count"><?= count($rows) ?> سجل</span></h2><div class="table-wrap" role="region" tabindex="0" aria-label="الفواتير"><table><tr><th>#</th><th>المريض</th><th>الإجمالي</th><th>المدفوع</th><th>المتبقي</th><th>الحالة</th><th>تسجيل دفعة</th></tr><?php table_empty_state($rows, 7, 'لا توجد سجلات حتى الآن. استخدم زر «إنشاء فاتورة» أعلى الصفحة للبدء.'); ?><?php foreach($rows as $r): ?><tr><td><?= $r['id'] ?></td><td><?= e($r['patient']) ?></td><td><?= money($r['total_amount']) ?></td><td><?= money($r['paid_amount']) ?></td><td><?= money($r['total_amount']-$r['paid_amount']) ?></td><td><?= status_badge((string)$r['status']) ?></td><td><?php if($r['status']!=='paid'): ?><a class="btn small" href="<?= BASE_URL ?>/billing/payment.php?id=<?= (int)$r['id'] ?>">تسجيل دفعة</a><?php else: ?><span class="muted">لا توجد دفعات متبقية</span><?php endif; ?></td></tr><?php endforeach; ?></table></div></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
