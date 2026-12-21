<?php
require_once __DIR__.'/../includes/functions.php'; require_login();
$page_title='لوحة التحكم';
$counts=[];
foreach (['patients'=>'المرضى','doctors'=>'الأطباء','appointments'=>'المواعيد','medicines'=>'الأدوية','rooms'=>'الغرف','invoices'=>'الفواتير'] as $t=>$label) {
    $counts[$label]=(int)$pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn();
}
$today=$pdo->prepare('SELECT COUNT(*) FROM `appointments` WHERE archived_at IS NULL AND (appointment_date=CURDATE())'); $today->execute(); $todayCount=(int)$today->fetchColumn();
$recent_table=paginate_table($pdo, "SELECT a.id,a.appointment_date,a.appointment_time,a.status,p.full_name patient,d.full_name doctor FROM `appointments` a JOIN `patients` p ON p.id=a.patient_id JOIN `doctors` d ON d.id=a.doctor_id WHERE a.archived_at IS NULL AND p.archived_at IS NULL AND d.archived_at IS NULL", ['patient'=>'المريض','doctor'=>'الطبيب','appointment_date'=>'التاريخ','appointment_time'=>'الوقت','status'=>'الحالة'], 'recent', 'المواعيد المسجلة', ['appointment_date'=>'desc','appointment_time'=>'desc','id'=>'desc']);
$recent=$recent_table['rows'];
require __DIR__.'/../includes/header.php';
?>
<?php render_page_heading('لوحة التحكم', 'نظرة عامة على المرضى والمواعيد وعمليات المستشفى.', 'dashboard'); ?>
<div class="stats"><?php foreach($counts as $label=>$n): ?><div class="stat"><span><?= e($label) ?></span><strong><?= $n ?></strong></div><?php endforeach; ?><div class="stat accent"><span>مواعيد اليوم</span><strong><?= $todayCount ?></strong></div></div>
<div class="panel"><h2 class="section-heading"><span>آخر المواعيد المسجلة</span><span class="section-count"><?= $recent_table['filtered'] ?> سجل</span></h2><?php render_table_controls($recent_table); ?><div class="table-wrap" id="<?= e($recent_table['id']) ?>" role="region" tabindex="0" aria-label="آخر المواعيد المسجلة"><table><?php render_table_header($recent_table); ?><tbody><?php table_empty_state($recent, 5, 'لا توجد مواعيد مسجلة حتى الآن.'); ?><?php foreach($recent as $r): ?><tr><td><?= e($r['patient']) ?></td><td><?= e($r['doctor']) ?></td><td><?= e($r['appointment_date']) ?></td><td><?= e($r['appointment_time']) ?></td><td><?= status_badge((string)$r['status']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php render_table_pagination($recent_table); ?></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
