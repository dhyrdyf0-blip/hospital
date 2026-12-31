<?php
require_once __DIR__.'/../includes/functions.php';
require_once __DIR__.'/../includes/prescriptions.php';
require_role(['admin','pharmacist']);
$page_title='طابور صرف الوصفات';
$queue=paginate_table($pdo,"SELECT r.id,p.full_name patient,d.full_name doctor,COALESCE(r.approved_at,r.created_at) request_at,r.started_at,CASE r.status WHEN 'approved' THEN 'جديد' ELSE 'قيد الصرف' END state FROM prescriptions r JOIN patients p ON p.id=r.patient_id JOIN doctors d ON d.id=r.doctor_id WHERE r.status IN ('approved','in_progress')",['id'=>'رقم الطلب','patient'=>'المريض','doctor'=>'الطبيب','request_at'=>'تاريخ ووقت الطلب','state'=>'الحالة','__actions'=>'الأدوية والجرعات والإجراء'],'dispensing','طلبات الصرف',['request_at'=>'asc','id'=>'asc']);
$items=hospital_rx_grouped_items($pdo,$queue['rows']);
require __DIR__.'/../includes/header.php';
render_page_heading($page_title,'الطلبات الجديدة وقيد الصرف فقط. لا تُحذف الطلبات المنتهية؛ تنتقل إلى سجل الصرف.','pharmacy',['label'=>'العودة إلى المخزون','path'=>'pharmacy/index.php','secondary'=>true]);
?>
<nav aria-label="أقسام الصرف" class="panel"><a class="btn primary" aria-current="page" href="<?= e(BASE_URL.'/pharmacy/queue.php') ?>">طابور الصرف</a> <a class="btn" href="<?= e(BASE_URL.'/pharmacy/history.php') ?>">سجل الصرف</a></nav>
<div class="panel"><h2 class="section-heading"><span>الطلبات الجديدة وقيد الصرف</span><span class="section-count"><?= $queue['filtered'] ?> سجل</span></h2>
<?php render_table_controls($queue); ?>
<div class="table-wrap" id="<?= e($queue['id']) ?>" role="region" tabindex="0" aria-label="قائمة الصرف"><table><?php render_table_header($queue); ?><tbody>
<?php table_empty_state($queue['rows'],6,'لا توجد طلبات جديدة أو قيد الصرف حاليًا.'); foreach($queue['rows'] as $r): ?>
<tr><td><?= (int)$r['id'] ?></td><td><?= e($r['patient']) ?></td><td><?= e($r['doctor']) ?></td><td><?= e($r['request_at']) ?></td><td><?= e($r['state']) ?><?php if($r['started_at']): ?><br><span class="muted"><?= e($r['started_at']) ?></span><?php endif; ?></td><td><?php hospital_rx_render_items($items[(int)$r['id']]??[]); ?><a class="btn small" href="<?= e(BASE_URL.'/pharmacy/dispense.php?id='.(int)$r['id']) ?>">مراجعة وصرف</a></td></tr>
<?php endforeach;?></tbody></table></div><?php render_table_pagination($queue); ?></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
