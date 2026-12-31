<?php
require_once __DIR__.'/../includes/functions.php';
require_once __DIR__.'/../includes/clinical.php';
require_role(['admin','reception','doctor']);
$doctor=clinical_require_doctor($pdo);
$id=clinical_id($_GET['id']??'');
if (!$id || !clinical_patient_access($pdo,$id)) render_error($doctor?403:404,'ملف المريض غير متاح','تحقق من الملف ومن صلاحية الاطلاع عليه.');
$s=$pdo->prepare('SELECT * FROM patients WHERE archived_at IS NULL AND id=?');$s->execute([$id]);$patient=$s->fetch();
if (!$patient) render_error(404,'ملف المريض غير موجود','تحقق من الملف.');
$scope=$doctor?' AND a.doctor_id='.(int)$doctor['id']:'';
$s=$pdo->prepare("SELECT a.id,a.appointment_date,a.appointment_time,a.status,d.full_name doctor
    FROM appointments a JOIN doctors d ON d.id=a.doctor_id
    WHERE a.patient_id=? AND a.archived_at IS NULL AND d.archived_at IS NULL".$scope.' ORDER BY a.appointment_date DESC,a.appointment_time DESC LIMIT 50');
$s->execute([$id]);$appointments=$s->fetchAll();
$clinical=in_array($_SESSION['role'],['admin','doctor'],true);
$records=[];$requests=[];
if ($clinical) {
    $scope=$doctor?' AND m.doctor_id='.(int)$doctor['id']:'';
    $s=$pdo->prepare("SELECT m.*,d.full_name doctor FROM medical_records m JOIN doctors d ON d.id=m.doctor_id
        WHERE m.patient_id=? AND m.archived_at IS NULL AND d.archived_at IS NULL".$scope.' ORDER BY m.record_date DESC LIMIT 50');
    $s->execute([$id]);$records=$s->fetchAll();
    $scope=$doctor?' AND lr.doctor_id='.(int)$doctor['id']:'';
    $s=$pdo->prepare("SELECT lr.*,t.test_name FROM lab_requests lr JOIN lab_tests t ON t.id=lr.test_id
        JOIN doctors d ON d.id=lr.doctor_id WHERE lr.patient_id=? AND lr.archived_at IS NULL AND t.archived_at IS NULL AND d.archived_at IS NULL".$scope.' ORDER BY lr.request_date DESC LIMIT 50');
    $s->execute([$id]);$requests=$s->fetchAll();
}
$page_title='ملف المريض';require __DIR__.'/../includes/header.php';
?>
<div class="form-page"><?php render_page_heading('ملف المريض','البيانات والمواعيد المرتبطة بهذا الملف.','patients',['label'=>'العودة إلى المواعيد','path'=>'appointments/index.php','secondary'=>true]);?>
<div class="panel"><h2><?= e($patient['full_name']) ?></h2><dl class="record-summary">
<div><dt>رقم الملف</dt><dd><?= e($patient['patient_number']) ?></dd></div><div><dt>الجنس</dt><dd><?= e(display_label($patient['gender'])) ?></dd></div><div><dt>تاريخ الميلاد</dt><dd><?= e($patient['birth_date']??'غير محدد') ?></dd></div><div><dt>الهاتف</dt><dd><?= e($patient['phone']) ?></dd></div><div><dt>العنوان</dt><dd><?= e($patient['address']) ?></dd></div><div><dt>فصيلة الدم</dt><dd><?= e($patient['blood_type']) ?></dd></div><div><dt>هاتف الطوارئ</dt><dd><?= e($patient['emergency_contact']) ?></dd></div>
</dl><?php if($doctor):?><a class="btn primary" href="<?=e(BASE_URL.'/patients/team.php?id='.$id)?>">تحديد أو تعديل الفريق المسؤول عن المريض</a><?php endif;?></div>
<div class="panel"><h2>أحدث المواعيد</h2><div class="table-wrap"><table><thead><tr><th>التاريخ</th><th>الوقت</th><th>الطبيب</th><th>الحالة</th></tr></thead><tbody>
<?php table_empty_state($appointments,4,'لا توجد مواعيد متاحة للعرض.'); foreach($appointments as $appointment):?><tr><td><?= e($appointment['appointment_date']) ?></td><td><?= e($appointment['appointment_time']) ?></td><td><?= e($appointment['doctor']) ?></td><td><?= status_badge((string)$appointment['status']) ?></td></tr><?php endforeach;?></tbody></table></div></div>
<?php if ($clinical): ?>
<div class="panel"><h2>أحدث السجلات الطبية</h2><div class="table-wrap"><table><thead><tr><th>التاريخ</th><th>الطبيب</th><th>التشخيص</th><th>العلاج</th><th>الوصفة النصية</th><th>الإجراء</th></tr></thead><tbody>
<?php table_empty_state($records,6,'لا توجد سجلات طبية متاحة للعرض.'); foreach($records as $record):?><tr><td><?= e($record['record_date']) ?></td><td><?= e($record['doctor']) ?></td><td><?= e($record['diagnosis']) ?></td><td><?= e($record['treatment']) ?></td><td><?= e($record['prescription']) ?></td><td><a class="btn small" href="<?= e(BASE_URL.'/medical_records/edit.php?id='.(int)$record['id']) ?>">فتح السجل</a><?php if($doctor):?><a class="btn small" href="<?=e(BASE_URL.'/medical_records/tasks.php?record_id='.(int)$record['id'])?>">مهام الفريق</a><?php endif;?></td></tr><?php endforeach;?></tbody></table></div></div>
<div class="panel"><h2>أحدث نتائج المختبر</h2><div class="table-wrap"><table><thead><tr><th>الفحص</th><th>الحالة</th><th>النتيجة</th><th>التاريخ</th></tr></thead><tbody>
<?php table_empty_state($requests,4,'لا توجد طلبات فحوصات متاحة للعرض.'); foreach($requests as $request):?><tr><td><?= e($request['test_name']) ?></td><td><?= status_badge((string)$request['status']) ?></td><td><?= e($request['result']) ?></td><td><?= e($request['request_date']) ?></td></tr><?php endforeach;?></tbody></table></div></div>
<?php endif; ?></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
