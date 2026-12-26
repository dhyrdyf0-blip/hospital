<?php
require_once __DIR__.'/../includes/functions.php';
require_once __DIR__.'/../includes/billing.php';
require_role(['admin','accountant','reception']);
$id=filter_var($_GET['id']??'',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$query=$pdo->prepare('SELECT i.*,p.full_name patient,i.total_amount-i.paid_amount remaining FROM invoices i JOIN patients p ON p.id=i.patient_id WHERE i.archived_at IS NULL AND p.archived_at IS NULL AND i.id=?');
$query->execute([$id?:0]);
$invoice=$query->fetch();
if (!$invoice) render_error(404,'الفاتورة غير موجودة','تحقق من الفاتورة ثم عد إلى قائمة الفواتير.');
$lines=hospital_invoice_lines($pdo,(int)$id);
$page_title='تفاصيل الفاتورة';
require __DIR__.'/../includes/header.php';
render_page_heading($page_title,'عرض الخدمات والمبالغ المستحقة.','billing',['label'=>'العودة إلى القائمة','path'=>'billing/index.php','secondary'=>true]);
?>
<div class="panel"><h2>فاتورة رقم #<?= (int)$id ?></h2>
<dl class="record-summary"><div><dt>المريض</dt><dd><?= e($invoice['patient']) ?></dd></div><div><dt>التاريخ</dt><dd><?= e($invoice['invoice_date']) ?></dd></div><div><dt>الإجمالي</dt><dd><?= money($invoice['total_amount']) ?></dd></div><div><dt>المدفوع</dt><dd><?= money($invoice['paid_amount']) ?></dd></div><div><dt>المتبقي</dt><dd class="amount-due"><?= money($invoice['remaining']) ?></dd></div><div><dt>الحالة</dt><dd><?= status_badge($invoice['status']) ?></dd></div></dl>
<h2>بنود الخدمات</h2>
<?php if (!$lines): ?><p class="muted">فاتورة قديمة لا تتوفر تفاصيل بنودها؛ الإجماليات والأرصدة الأصلية محفوظة.</p>
<?php else: ?><div class="table-wrap" role="region" tabindex="0" aria-label="بنود الفاتورة"><table>
<thead><tr><th>الخدمة</th><th>الكمية</th><th>سعر الوحدة</th><th>إجمالي البند</th></tr></thead>
<tbody><?php foreach ($lines as $line): ?><tr><td><?= e($line['service_name']) ?></td><td><?= (int)$line['quantity'] ?></td><td><?= money($line['unit_price']) ?></td><td><?= money($line['line_total']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?>
<div class="form-actions"><?php render_record_edit_link('billing',(int)$id); if ($invoice['status']!=='paid'): ?><a class="btn primary" href="<?= e(BASE_URL) ?>/billing/payment.php?id=<?= (int)$id ?>">تسجيل دفعة</a><?php endif; ?></div></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
