<?php
require_once __DIR__.'/../includes/functions.php'; require_login();
$page_title='لوحة التحكم';
$role=(string)$_SESSION['role'];
$counts=hospital_dashboard_counts($pdo,$role);
$showAppointments=hospital_role_can('appointments',$role);
$todayCount=0;$recent_table=null;$recent=[];
if($showAppointments){
    $scope=$role==='doctor'?' AND d.user_id='.(int)$_SESSION['user_id']:'';
    $base=" FROM appointments a JOIN patients p ON p.id=a.patient_id JOIN doctors d ON d.id=a.doctor_id WHERE a.archived_at IS NULL AND p.archived_at IS NULL AND d.archived_at IS NULL".$scope;
    $todayCount=(int)$pdo->query('SELECT COUNT(*)'.$base.' AND a.appointment_date=CURDATE()')->fetchColumn();
    $recent_table=paginate_table($pdo,"SELECT a.id,a.appointment_date,a.appointment_time,a.status,p.full_name patient,d.full_name doctor".$base,['patient'=>'المريض','doctor'=>'الطبيب','appointment_date'=>'التاريخ','appointment_time'=>'الوقت','status'=>'الحالة'],'recent','المواعيد المسجلة',['appointment_date'=>'desc','appointment_time'=>'desc','id'=>'desc']);
    $recent=$recent_table['rows'];
}
require __DIR__.'/../includes/header.php';
?>
<?php render_page_heading('لوحة التحكم', 'نظرة عامة على المرضى والمواعيد وعمليات الرعاية.', 'dashboard'); ?>
<?php if(hospital_role_can('clinical_staff',$role)):
require_once __DIR__.'/../includes/clinical_staff.php';$staffScope=clinical_staff_scope($pdo);$unread=patient_team_unread_count($pdo,$staffScope);?>
<div class="panel"><h2>مساحة عمل <?=e(display_label($role))?></h2><p>اطّلع على المرضى والمواعيد التابعة للأطباء المرتبطين بحسابك، واستخدم أدوات دورك فقط.</p>
<a class="btn primary" href="<?=e(BASE_URL.'/clinical_staff/index.php')?>">فتح مرضاي</a><a class="btn" href="<?=e(BASE_URL.'/clinical_staff/notifications.php')?>">الإشعارات (<?=$unread?> جديد)</a></div>
<?php elseif($counts||$showAppointments):?><div class="stats"><?php foreach($counts as $label=>$n): ?><div class="stat"><span><?= e($label) ?></span><strong><?= $n ?></strong></div><?php endforeach; ?><?php if($showAppointments):?><div class="stat accent"><span>مواعيد اليوم</span><strong><?= $todayCount ?></strong></div><?php endif;?></div><?php else:?><div class="panel">مرحبًا بك. صلاحيات الوصول لهذا الدور لم تعتمد بعد؛ يمكنك إدارة كلمة المرور أو طلب الصلاحيات من المسؤول.</div><?php endif;?>
<?php if($showAppointments):?><div class="panel"><h2 class="section-heading"><span>آخر المواعيد المسجلة</span><span class="section-count"><?= $recent_table['filtered'] ?> سجل</span></h2><?php render_table_controls($recent_table); ?><div class="table-wrap" id="<?= e($recent_table['id']) ?>" role="region" tabindex="0" aria-label="آخر المواعيد المسجلة"><table><?php render_table_header($recent_table); ?><tbody><?php table_empty_state($recent, 5, 'لا توجد مواعيد مسجلة حتى الآن.'); ?><?php foreach($recent as $r): ?><tr><td><?= e($r['patient']) ?></td><td><?= e($r['doctor']) ?></td><td><?= e($r['appointment_date']) ?></td><td><?= e($r['appointment_time']) ?></td><td><?= status_badge((string)$r['status']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php render_table_pagination($recent_table); ?></div>
<?php endif; require __DIR__.'/../includes/footer.php'; ?>
