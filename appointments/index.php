<?php
require_once __DIR__.'/../includes/functions.php';
require_once __DIR__.'/../includes/clinical.php';
require_role(['admin','reception','doctor']);
$doctor=clinical_require_doctor($pdo);
if ($_SERVER['REQUEST_METHOD']==='POST') clinical_create_post('appointments');
$scope=$doctor?' AND a.doctor_id='.(int)$doctor['id']:'';
$page_title='المواعيد'; require __DIR__.'/../includes/header.php';


$appointments_table=paginate_table($pdo, 'SELECT a.*,p.full_name patient,d.full_name doctor,v.id visit_id FROM `appointments` a JOIN `patients` p ON p.id=a.patient_id JOIN `doctors` d ON d.id=a.doctor_id LEFT JOIN visits v ON v.appointment_id=a.id AND v.archived_at IS NULL WHERE a.archived_at IS NULL AND p.archived_at IS NULL AND d.archived_at IS NULL'.$scope, ['patient'=>'المريض','doctor'=>'الطبيب','appointment_date'=>'التاريخ','appointment_time'=>'الوقت','status'=>'الحالة','notes'=>'ملاحظات','__actions'=>'الإجراءات'], 'appointments', 'المواعيد', ['appointment_date'=>'desc','appointment_time'=>'desc','id'=>'desc']);
$rows=$appointments_table['rows'];
?>
<?php render_page_heading('إدارة المواعيد', 'حجز المواعيد ومتابعة جدول الزيارات وحالتها.', 'appointments', ['label'=>'حجز موعد', 'path'=>'appointments/create.php']); ?>
<div class="panel"><h2 class="section-heading"><span>قائمة المواعيد</span><span class="section-count"><?= $appointments_table['filtered'] ?> سجل</span></h2><?php render_table_controls($appointments_table); ?><div class="table-wrap" id="<?= e($appointments_table['id']) ?>" role="region" tabindex="0" aria-label="قائمة المواعيد"><table><?php render_table_header($appointments_table); ?><tbody><?php table_empty_state($rows, 7, 'لا توجد سجلات حتى الآن. استخدم زر «حجز موعد» أعلى الصفحة للبدء.'); ?><?php foreach($rows as $r): ?><tr><td><?= e($r['patient']) ?></td><td><?= e($r['doctor']) ?></td><td><?= e($r['appointment_date']) ?></td><td><?= e($r['appointment_time']) ?></td><td><?= status_badge((string)$r['status']) ?></td><td><?= e($r['notes']) ?></td><td><div class="row-actions"><?php render_record_edit_link('appointments',(int)$r['id']); render_record_delete_link('appointments',(int)$r['id']); ?>
<a class="btn small" href="<?= e(BASE_URL.'/patients/profile.php?id='.(int)$r['patient_id']) ?>">ملف المريض</a>
<?php if(in_array($_SESSION['role'],['admin','doctor'],true)): ?>
<?php if($r['visit_id']): ?><a class="btn small primary" href="<?= e(BASE_URL.'/appointments/visit.php?id='.(int)$r['visit_id']) ?>">فتح الزيارة</a>
<?php elseif($r['status']==='scheduled' && clinical_eligible_doctor($pdo,(int)$r['doctor_id'])): ?><form method="post" action="<?= e(BASE_URL.'/appointments/start_visit.php') ?>"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="appointment_id" value="<?= (int)$r['id'] ?>"><button class="btn small primary" type="submit">بدء الزيارة</button></form>
<?php endif; endif; ?></div></td></tr><?php endforeach; ?></tbody></table></div><?php render_table_pagination($appointments_table); ?></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
