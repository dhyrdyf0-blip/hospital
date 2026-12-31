<?php
require_once __DIR__.'/../includes/functions.php';
require_once __DIR__.'/../includes/prescriptions.php';
require_role(['admin','pharmacist']);
if ($_SERVER['REQUEST_METHOD']!=='GET') {header('Allow: GET');show_error_page(405);}
try {$history=hospital_dispensing_history($pdo,$_GET);}catch(DomainException $e){render_error(400,'فلترة غير صالحة',$e->getMessage());}
$page_title='سجل الصرف';
require __DIR__.'/../includes/header.php';
render_page_heading($page_title,'الطلبات المصروفة والملغاة محفوظة للرجوع إليها، حتى بعد أرشفة المريض أو الطبيب.','pharmacy',['label'=>'العودة إلى المخزون','path'=>'pharmacy/index.php','secondary'=>true]);
function history_page_url(array $history,int $page):string {
    return '?'.http_build_query(['patient'=>$history['patient'],'from'=>$history['from'],'to'=>$history['to'],'status'=>$history['status'],'page'=>$page]);
}
?>
<nav aria-label="أقسام الصرف" class="panel"><a class="btn" href="<?= e(BASE_URL.'/pharmacy/queue.php') ?>">طابور الصرف</a> <a class="btn primary" aria-current="page" href="<?= e(BASE_URL.'/pharmacy/history.php') ?>">سجل الصرف</a></nav>
<div class="panel">
<form method="get" class="form-grid" role="search" aria-label="فلترة سجل الصرف">
<label>المريض (الاسم أو رقم الملف)<input type="search" name="patient" maxlength="150" value="<?= e($history['patient']) ?>"></label>
<label>تاريخ الطلب من<input type="date" name="from" value="<?= e($history['from']) ?>"></label>
<label>تاريخ الطلب إلى<input type="date" name="to" value="<?= e($history['to']) ?>"></label>
<label>الحالة<select name="status" data-search="false"><option value="">كل الحالات السابقة</option><option value="dispensed"<?= $history['status']==='dispensed'?' selected':'' ?>>تم الصرف</option><option value="cancelled"<?= $history['status']==='cancelled'?' selected':'' ?>>ملغي</option></select></label>
<div class="form-actions"><button class="btn primary" type="submit">بحث وفلترة</button> <a class="btn" href="<?= e(BASE_URL.'/pharmacy/history.php') ?>">مسح الفلاتر</a></div>
</form>
<h2 class="section-heading"><span>الطلبات المنتهية</span><span class="section-count"><?= $history['total'] ?> سجل</span></h2>
<div class="table-wrap" role="region" tabindex="0" aria-label="سجل الصرف"><table><thead><tr><th>رقم الطلب</th><th>المريض</th><th>الطبيب</th><th>تاريخ ووقت الطلب</th><th>الأدوية والكميات والجرعات</th><th>الحالة</th><th>الصيدلي ووقت الصرف / الإلغاء</th><th>التفاصيل</th></tr></thead><tbody>
<?php table_empty_state($history['rows'],8,'لا توجد طلبات سابقة مطابقة للفلاتر.'); foreach($history['rows'] as $r):?>
<tr>
<td><?= (int)$r['id'] ?></td><td><?= e($r['patient']) ?><br><span class="muted"><?= e($r['patient_number']) ?></span></td><td><?= e($r['doctor']) ?></td><td><?= e($r['approved_at']) ?></td>
<td><?php hospital_rx_render_items($history['items'][(int)$r['id']]??[]); ?></td>
<td><?= e(hospital_rx_labels()[$r['status']]) ?></td>
<td><?php if($r['status']==='dispensed'): ?><?= e($r['pharmacist']??'غير مسجل') ?><br><?= e($r['dispensed_at']) ?><?php else: ?>ألغي بواسطة <?= e($r['cancelled_actor']??'غير مسجل') ?><br><?= e($r['cancelled_at']) ?><?php endif; ?></td>
<td><a class="btn small" href="<?= e(BASE_URL.'/pharmacy/dispense.php?id='.(int)$r['id']) ?>">عرض الطلب</a></td>
</tr>
<?php endforeach; ?>
</tbody></table></div>
<nav class="pagination" aria-label="صفحات سجل الصرف">
<?php if($history['page']>1): ?><a class="page-link" href="<?= e(history_page_url($history,$history['page']-1)) ?>">السابق</a><?php endif; ?>
<span>الصفحة <?= $history['page'] ?> من <?= $history['pages'] ?></span>
<?php if($history['page']<$history['pages']): ?><a class="page-link" href="<?= e(history_page_url($history,$history['page']+1)) ?>">التالي</a><?php endif; ?>
</nav></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
