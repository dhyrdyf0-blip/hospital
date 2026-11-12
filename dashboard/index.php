<?php
require_once __DIR__.'/../includes/functions.php'; require_login();
$page_title='لوحة التحكم';
$counts=[];
foreach (['patients'=>'المرضى','doctors'=>'الأطباء','appointments'=>'المواعيد','medicines'=>'الأدوية','rooms'=>'الغرف','invoices'=>'الفواتير'] as $t=>$label) {
    $counts[$label]=(int)$pdo->query("SELECT COUNT(*) FROM `$t`")->fetchColumn();
}
$today=$pdo->prepare('SELECT COUNT(*) FROM appointments WHERE appointment_date=CURDATE()'); $today->execute(); $todayCount=(int)$today->fetchColumn();
$recent=$pdo->query("SELECT a.appointment_date,a.appointment_time,a.status,p.full_name patient,d.full_name doctor FROM appointments a JOIN patients p ON p.id=a.patient_id JOIN doctors d ON d.id=a.doctor_id ORDER BY a.appointment_date DESC,a.appointment_time DESC LIMIT 8")->fetchAll();
require __DIR__.'/../includes/header.php';
?>
<h1>لوحة التحكم</h1><p class="muted">نظرة عامة على مؤشرات المستشفى.</p>
<div class="stats"><?php foreach($counts as $label=>$n): ?><div class="stat"><span><?= e($label) ?></span><strong><?= $n ?></strong></div><?php endforeach; ?><div class="stat accent"><span>مواعيد اليوم</span><strong><?= $todayCount ?></strong></div></div>
<div class="panel"><h2>آخر المواعيد المسجلة</h2><div class="table-wrap"><table><tr><th>المريض</th><th>الطبيب</th><th>التاريخ</th><th>الوقت</th><th>الحالة</th></tr>
<?php foreach($recent as $r): ?><tr><td><?= e($r['patient']) ?></td><td><?= e($r['doctor']) ?></td><td><?= e($r['appointment_date']) ?></td><td><?= e($r['appointment_time']) ?></td><td><?= e($r['status']) ?></td></tr><?php endforeach; ?></table></div></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
