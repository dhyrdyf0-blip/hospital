<?php
require_once __DIR__.'/../includes/functions.php';
require_once __DIR__.'/../includes/prescriptions.php';
require_role(['admin','pharmacist']);
$page_title='طابور صرف الوصفات';
$queue=paginate_table($pdo,"SELECT r.id,p.full_name patient,d.full_name doctor,r.approved_at,r.dispensed_at,CASE r.status WHEN 'approved' THEN 'بانتظار الصرف' ELSE 'تم الصرف' END state FROM prescriptions r JOIN patients p ON p.id=r.patient_id JOIN doctors d ON d.id=r.doctor_id WHERE r.status IN ('approved','dispensed')",['id'=>'رقم الوصفة','patient'=>'المريض','doctor'=>'الطبيب','approved_at'=>'تاريخ الاعتماد','state'=>'الحالة','__actions'=>'تفاصيل وصرف'],'dispensing','الوصفات المعتمدة',['dispensed_at'=>'asc','approved_at'=>'asc','id'=>'asc']);
require __DIR__.'/../includes/header.php';
render_page_heading($page_title,'تظهر الوصفات المعتمدة فقط وتبقى الوصفات المصروفة للمتابعة.','pharmacy',['label'=>'العودة إلى المخزون','path'=>'pharmacy/index.php','secondary'=>true]);
?>
<div class="panel"><h2 class="section-heading"><span>الوصفات المعتمدة</span><span class="section-count"><?= $queue['filtered'] ?> سجل</span></h2>
<?php render_table_controls($queue); ?>
<div class="table-wrap" id="<?= e($queue['id']) ?>" role="region" tabindex="0" aria-label="قائمة الصرف"><table><?php render_table_header($queue); ?><tbody>
<?php table_empty_state($queue['rows'],6,'لا توجد وصفات معتمدة للصرف حاليًا.'); foreach($queue['rows'] as $r): ?>
<tr><td><?= (int)$r['id'] ?></td><td><?= e($r['patient']) ?></td><td><?= e($r['doctor']) ?></td><td><?= e($r['approved_at']) ?></td><td><?= e($r['state']) ?></td><td><a class="btn small" href="<?= e(BASE_URL.'/pharmacy/dispense.php?id='.(int)$r['id']) ?>"><?= $r['dispensed_at']===null?'مراجعة وصرف':'عرض الصرف' ?></a></td></tr>
<?php endforeach;?></tbody></table></div><?php render_table_pagination($queue); ?></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
