<?php
require_once __DIR__.'/../includes/functions.php';
require_once __DIR__.'/../includes/clinical.php';require_role(['admin','reception','doctor']);
if ($_SERVER['REQUEST_METHOD']==='POST') handle_record_creation('patients');
$doctor=clinical_require_doctor($pdo);$scope='';
if($doctor){
    $did=(int)$doctor['id'];
    $scope=" AND (EXISTS(SELECT 1 FROM patient_team_assignments pt WHERE pt.patient_id=patients.id AND pt.doctor_id=$did)
        OR EXISTS(SELECT 1 FROM appointments a WHERE a.patient_id=patients.id AND a.doctor_id=$did AND a.archived_at IS NULL)
        OR EXISTS(SELECT 1 FROM medical_records m WHERE m.patient_id=patients.id AND m.doctor_id=$did AND m.archived_at IS NULL)
        OR EXISTS(SELECT 1 FROM lab_requests l WHERE l.patient_id=patients.id AND l.doctor_id=$did AND l.archived_at IS NULL))";
}
$page_title='إدارة المرضى'; require __DIR__.'/../includes/header.php';
$patients_table=paginate_table($pdo, "SELECT * FROM `patients` WHERE archived_at IS NULL".$scope, ['id'=>'#','patient_number'=>'رقم الملف','full_name'=>'اسم المريض','gender'=>'الجنس','birth_date'=>'تاريخ الميلاد','phone'=>'رقم الهاتف','address'=>'العنوان','blood_type'=>'فصيلة الدم','emergency_contact'=>'هاتف للطوارئ','created_at'=>'تاريخ الإضافة','__actions'=>'الإجراءات'], 'patients', 'ملفات المرضى', ['id'=>'desc']);
$rows=$patients_table['rows'];
?>
<?php render_page_heading('إدارة المرضى', 'ملفات المرضى وبيانات التواصل في سجل موحّد.', 'patients', ['label'=>'إضافة مريض', 'path'=>'patients/create.php']); ?>

<div class="panel">
<h2 class="section-heading"><span>ملفات المرضى</span><span class="section-count"><?= $patients_table['filtered'] ?> سجل</span></h2>
<?php render_table_controls($patients_table); ?>
<!-- Sort buttons in the desktop heading are replaced by this compact accessible control on small screens. -->
<form class="patient-mobile-sort table-tools" method="get" action="<?= e($_SERVER['SCRIPT_NAME']) ?>#table-patients" aria-label="ترتيب ملفات المرضى">
<?php foreach(table_query_state() as $key=>$value): if (in_array($key,['patients_sort','patients_dir','patients_page'],true)) continue; ?>
<input type="hidden" name="<?= e($key) ?>" value="<?= e($value) ?>">
<?php endforeach; ?>
<input type="hidden" name="patients_page" value="1">
<label>ترتيب حسب <select name="patients_sort"><option value="">الأحدث أولًا</option><?php foreach($patients_table['columns'] as $field=>$label): if($field==='__actions')continue; ?><option value="<?= e($field) ?>"<?= $patients_table['sort']===$field?' selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
<label>الاتجاه <select name="patients_dir"><option value="asc"<?= $patients_table['dir']==='asc'?' selected':'' ?>>تصاعدي</option><option value="desc"<?= $patients_table['dir']==='desc'?' selected':'' ?>>تنازلي</option></select></label>
<button class="btn small">ترتيب</button>
</form>
<div class="table-wrap patients-table" id="<?= e($patients_table['id']) ?>" role="region" tabindex="0" aria-label="ملفات المرضى">
<table role="table">
<?php render_table_header($patients_table); ?>
<tbody role="rowgroup">
<?php table_empty_state($rows, 11, 'لا توجد سجلات حتى الآن. استخدم زر «إضافة مريض» أعلى الصفحة للبدء.'); ?>
<?php foreach($rows as $r): ?>
<tr role="row">
<td role="cell" data-label="#"><?= (int)$r['id'] ?></td>
<td role="cell" data-label="رقم الملف"><?= e($r['patient_number']) ?></td>
<td role="cell" data-label="اسم المريض" class="patient-name"><?= e($r['full_name']) ?></td>
<td role="cell" data-label="الجنس"><?= e(display_label((string)$r['gender'])) ?></td>
<td role="cell" data-label="تاريخ الميلاد"><?= e($r['birth_date']) ?></td>
<td role="cell" data-label="رقم الهاتف"><?= e($r['phone']) ?></td>
<td role="cell" data-label="العنوان"><?= e($r['address']) ?></td>
<td role="cell" data-label="فصيلة الدم"><?= e($r['blood_type']) ?></td>
<td role="cell" data-label="هاتف للطوارئ"><?= e($r['emergency_contact']) ?></td>
<td role="cell" data-label="تاريخ الإضافة"><?= e($r['created_at']) ?></td>
<td role="cell" data-label="الإجراءات" class="patient-actions-cell"><div class="row-actions">
<a class="btn small patient-action" href="<?= BASE_URL ?>/patients/edit.php?id=<?= (int)$r['id'] ?>" aria-label="تعديل ملف <?= e($r['full_name']) ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="m15 5 4 4M4 20l4-1L20 7a2.8 2.8 0 0 0-4-4L4 15z"/></svg><span>تعديل</span></a>
<?php if($doctor):?><a class="btn small patient-action" href="<?=e(BASE_URL.'/patients/profile.php?id='.(int)$r['id'])?>">ملف المريض والفريق</a><?php endif;?>
<?php if (($_SESSION['role'] ?? '')==='admin'): ?><a class="btn small danger-outline patient-action" href="<?= BASE_URL ?>/patients/delete.php?id=<?= (int)$r['id'] ?>" aria-label="أرشفة ملف <?= e($r['full_name']) ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M3 3h18v5H3zM5 8v13h14V8M10 12h4"/></svg><span>أرشفة</span></a><?php endif; ?>
</div></td>
</tr>
<?php endforeach; ?>
</tbody></table></div>
<?php render_table_pagination($patients_table); ?>
</div>
<?php require __DIR__.'/../includes/footer.php'; ?>
