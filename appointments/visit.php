<?php
require_once __DIR__.'/../includes/functions.php';
require_once __DIR__.'/../includes/clinical.php';
require_once __DIR__.'/../includes/clinical_staff.php';
require_once __DIR__.'/../includes/clinical_staff_entries_view.php';
require_role(['admin','doctor']);clinical_require_doctor($pdo);
$id=clinical_id($_GET['id']??'');
if (!$id) render_error(404,'الزيارة غير موجودة','اختر زيارة صالحة.');
try { $visit=clinical_visit($pdo,$id); }
catch(DomainException $error) { render_error(403,'الزيارة غير متاحة',$error->getMessage()); }
$s=$pdo->prepare('SELECT id,archived_at FROM medical_records WHERE visit_id=?');$s->execute([$id]);$record=$s->fetch();
$s=$pdo->prepare("SELECT lr.*,t.test_name FROM lab_requests lr JOIN lab_tests t ON t.id=lr.test_id
    WHERE lr.visit_id=? AND lr.archived_at IS NULL AND t.archived_at IS NULL
    AND lr.patient_id=? AND lr.doctor_id=? ORDER BY lr.id DESC");
$s->execute([$id,$visit['patient_id'],$visit['doctor_id']]);$requests=$s->fetchAll();
$nursing=clinical_staff_entries($pdo,$visit,'nursing');$preparations=clinical_staff_entries($pdo,$visit,'preparations');
$page_title='الزيارة الطبية';require __DIR__.'/../includes/header.php';
?>
<div class="form-page">
<?php render_page_heading('الزيارة الطبية','متابعة السجل الطبي والطلبات المرتبطة بالموعد نفسه.','appointments',['label'=>'العودة إلى المواعيد','path'=>'appointments/index.php','secondary'=>true]); ?>
<div class="panel"><h2>زيارة رقم <?= $id ?></h2>
<dl class="record-summary"><div><dt>المريض</dt><dd><?= e($visit['patient']) ?> — <?= e($visit['patient_number']) ?></dd></div><div><dt>الطبيب</dt><dd><?= e($visit['doctor']) ?></dd></div><div><dt>الموعد</dt><dd><?= e($visit['appointment_date']) ?> <?= e($visit['appointment_time']) ?></dd></div></dl>
<div class="form-actions">
<a class="btn" href="<?= e(BASE_URL.'/patients/profile.php?id='.(int)$visit['patient_id']) ?>">ملف المريض</a>
<?php if (!$record): ?><a class="btn primary" href="<?= e(BASE_URL.'/medical_records/create.php?visit_id='.$id) ?>">إضافة سجل طبي</a>
<?php elseif ($record['archived_at']===null): ?><a class="btn primary" href="<?= e(BASE_URL.'/medical_records/edit.php?id='.(int)$record['id']) ?>">فتح السجل الطبي</a><a class="btn" href="<?= e(BASE_URL.'/medical_records/prescription.php?record_id='.(int)$record['id']) ?>">الوصفة والصرف</a><?php if(($_SESSION['role']??'')==='doctor'):?><a class="btn" href="<?=e(BASE_URL.'/medical_records/tasks.php?record_id='.(int)$record['id'])?>">تعليمات ومهام الفريق</a><?php endif;?>
<?php else: ?><span class="muted">السجل الطبي مؤرشف؛ راجع المسؤول لاستعادته.</span><?php endif; ?>
<a class="btn" href="<?= e(BASE_URL.'/laboratory/create.php?visit_id='.$id) ?>">طلب فحص مختبر</a></div></div>
<div class="panel"><h2>الفحوصات المرتبطة بالزيارة</h2>
<div class="table-wrap"><table><thead><tr><th>الفحص</th><th>الحالة</th><th>النتيجة</th><th>الإجراء</th></tr></thead><tbody>
<?php table_empty_state($requests,4,'لا توجد طلبات فحوصات لهذه الزيارة.'); foreach($requests as $request): ?>
<tr><td><?= e($request['test_name']) ?></td><td><?= status_badge((string)$request['status']) ?></td><td><?= e($request['result']) ?></td><td><?php render_record_edit_link('laboratory',(int)$request['id']); ?></td></tr>
<?php endforeach; ?></tbody></table></div></div>
<?php clinical_staff_render_nursing($nursing);clinical_staff_render_preparations($preparations);?></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
