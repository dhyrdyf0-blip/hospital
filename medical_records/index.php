<?php
require_once __DIR__.'/../includes/functions.php';
require_once __DIR__.'/../includes/clinical.php';
require_once __DIR__.'/../includes/prescriptions.php';
require_role(['admin','doctor']);
$doctor=clinical_require_doctor($pdo);
if ($_SERVER['REQUEST_METHOD']==='POST') clinical_create_post('medical_records');
$scope=$doctor?' AND m.doctor_id='.(int)$doctor['id']:'';
$page_title='السجلات الطبية'; require __DIR__.'/../includes/header.php';

$records_table=paginate_table($pdo, 'SELECT m.*,p.full_name patient,d.full_name doctor FROM `medical_records` m JOIN `patients` p ON p.id=m.patient_id JOIN `doctors` d ON d.id=m.doctor_id WHERE m.archived_at IS NULL AND p.archived_at IS NULL AND d.archived_at IS NULL'.$scope, ['patient'=>'المريض','doctor'=>'الطبيب','diagnosis'=>'التشخيص','treatment'=>'العلاج','prescription'=>'الوصفة','record_date'=>'التاريخ','__actions'=>'الإجراءات'], 'records', 'السجلات الطبية', ['record_date'=>'desc','id'=>'desc']);
$rows=$records_table['rows'];
?>
<?php render_page_heading('السجلات الطبية', 'التشخيصات والعلاجات والوصفات المرتبطة بكل مريض.', 'medical_records', ['label'=>'إضافة سجل طبي', 'path'=>'medical_records/create.php']); ?>
<div class="panel"><h2 class="section-heading"><span>السجلات السابقة</span><span class="section-count"><?= $records_table['filtered'] ?> سجل</span></h2><?php render_table_controls($records_table); ?><div class="table-wrap" id="<?= e($records_table['id']) ?>" role="region" tabindex="0" aria-label="السجلات السابقة"><table><?php render_table_header($records_table); ?><tbody><?php table_empty_state($rows, 7, 'لا توجد سجلات حتى الآن. استخدم زر «إضافة سجل طبي» أعلى الصفحة للبدء.'); ?><?php foreach($rows as $r): ?><tr><td><?= e($r['patient']) ?></td><td><?= e($r['doctor']) ?></td><td><?= e($r['diagnosis']) ?></td><td><?= e($r['treatment']) ?></td><td><?= e($r['prescription']) ?></td><td><?= e($r['record_date']) ?></td><td><div class="row-actions"><?php render_record_edit_link('medical_records',(int)$r['id']); render_record_delete_link('medical_records',(int)$r['id']); ?>
<a class="btn small" href="<?= e(BASE_URL.'/medical_records/prescription.php?record_id='.(int)$r['id']) ?>">الوصفة والصرف</a>
<?php if($doctor):?><a class="btn small" href="<?=e(BASE_URL.'/medical_records/tasks.php?record_id='.(int)$r['id'])?>">تعليمات ومهام الفريق</a><?php endif;?>
<?php if($r['visit_id']): ?><a class="btn small" href="<?= e(BASE_URL.'/appointments/visit.php?id='.(int)$r['visit_id']) ?>">فتح الزيارة</a><?php endif; ?></div>
<?php render_record_prescription($pdo,(int)$r['id']); ?></td></tr><?php endforeach; ?></tbody></table></div><?php render_table_pagination($records_table); ?></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
