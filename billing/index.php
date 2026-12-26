<?php
require_once __DIR__.'/../includes/functions.php'; require_once __DIR__.'/../includes/billing.php'; require_role(['admin','accountant','reception']);
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    if (($_POST['action']??'')==='invoice') {
        try {
            $id=hospital_invoice_create($pdo,$_POST);
            flash('تم إنشاء الفاتورة.');
            redirect('billing/view.php?id='.$id);
        } catch (Throwable $error) {
            $_SESSION['form_recovery']['billing/create.php']=['patient_id'=>is_string($_POST['patient_id']??null)?substr($_POST['patient_id'],0,10):'','lines'=>hospital_invoice_draft_lines($_POST)];
            flash($error instanceof DomainException?$error->getMessage():operation_error($error,'تعذر إنشاء الفاتورة.'),'danger');
            redirect('billing/create.php');
        }
    }
    if (($_POST['action']??'')!=='payment') render_error(400,'عملية غير صالحة','استخدم النموذج المخصص.');
    $id=filter_var($_POST['invoice_id']??'',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    if(!$id) render_error(400,'فاتورة غير صالحة','اختر فاتورة صحيحة.');
    $fields=['amount'=>['مبلغ الدفعة','money'],'payment_method'=>['طريقة الدفع','enum',['cash'=>'نقدًا','card'=>'بطاقة','transfer'=>'تحويل']]];
    try {
        $values=validate_form_fields($pdo,$fields,$_POST);
        $amount=form_money_cents($values['amount']);if($amount<=0)throw new DomainException('مبلغ الدفعة يجب أن يكون أكبر من صفر.');
        $pdo->beginTransaction();$s=$pdo->prepare('SELECT total_amount,paid_amount FROM `invoices` WHERE archived_at IS NULL AND (id=?) FOR UPDATE');$s->execute([$id]);$invoice=$s->fetch();
        if(!$invoice)throw new DomainException('الفاتورة لم تعد متاحة.');
        $paid=form_money_cents($invoice['paid_amount'])+$amount;$total=form_money_cents($invoice['total_amount']);
        if($paid>$total)throw new DomainException('مبلغ الدفعة أكبر من المبلغ المتبقي.');
        $pdo->prepare('INSERT INTO payments(invoice_id,amount,payment_method) VALUES(?,?,?)')->execute([$id,$values['amount'],$values['payment_method']]);
        audit_mutation($pdo, 'create', 'payments', (int)$pdo->lastInsertId());
        $pdo->prepare('UPDATE invoices SET paid_amount=?,status=? WHERE id=?')->execute([sprintf('%d.%02d',intdiv($paid,100),$paid%100),$paid===$total?'paid':'partial',$id]);
        audit_mutation($pdo, 'update', 'invoices', (int)$id);
        $pdo->commit();flash('تم تسجيل الدفعة.');redirect('billing/index.php');
    } catch(Throwable $e) {if($pdo->inTransaction())$pdo->rollBack();preserve_form_failure('billing/payment.php?id='.$id,$fields,$e instanceof DomainException?$e->getMessage():operation_error($e,'تعذر تسجيل الدفعة.'));}
}
$page_title='الفواتير والمدفوعات';require __DIR__.'/../includes/header.php';$billing_table=paginate_table($pdo, 'SELECT i.*,i.total_amount-i.paid_amount remaining,p.full_name patient FROM `invoices` i JOIN `patients` p ON p.id=i.patient_id WHERE i.archived_at IS NULL AND p.archived_at IS NULL', ['id'=>'#','patient'=>'المريض','total_amount'=>'الإجمالي','paid_amount'=>'المدفوع','remaining'=>'المتبقي','status'=>'الحالة','__actions'=>'الإجراءات'], 'billing', 'الفواتير', ['id'=>'desc']);
$rows=$billing_table['rows'];
?>
<?php render_page_heading('الفواتير والمدفوعات', 'إنشاء الفواتير وتسجيل الدفعات ومتابعة المستحقات.', 'billing', ['label'=>'إنشاء فاتورة', 'path'=>'billing/create.php']); ?>
<div class="panel"><h2 class="section-heading"><span>الفواتير</span><span class="section-count"><?= $billing_table['filtered'] ?> سجل</span></h2><?php render_table_controls($billing_table); ?><div class="table-wrap" id="<?= e($billing_table['id']) ?>" role="region" tabindex="0" aria-label="الفواتير"><table><?php render_table_header($billing_table); ?><tbody><?php table_empty_state($rows, 7, 'لا توجد سجلات حتى الآن. استخدم زر «إنشاء فاتورة» أعلى الصفحة للبدء.'); ?><?php foreach($rows as $r): ?><tr><td><?= $r['id'] ?></td><td><?= e($r['patient']) ?></td><td><?= money($r['total_amount']) ?></td><td><?= money($r['paid_amount']) ?></td><td><?= money($r['remaining']) ?></td><td><?= status_badge((string)$r['status']) ?></td><td><div class="row-actions"><a class="btn small" href="<?= e(BASE_URL) ?>/billing/view.php?id=<?= (int)$r['id'] ?>">تفاصيل الفاتورة</a><?php render_record_edit_link('billing', (int)$r['id']); render_record_delete_link('billing', (int)$r['id']); ?><?php if($r['status']!=='paid'): ?><a class="btn small" href="<?= BASE_URL ?>/billing/payment.php?id=<?= (int)$r['id'] ?>">تسجيل دفعة</a><?php else: ?><span class="muted">لا توجد دفعات متبقية</span><?php endif; ?></div></td></tr><?php endforeach; ?></tbody></table></div><?php render_table_pagination($billing_table); ?></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
