<?php
require_once __DIR__.'/../includes/functions.php';
require_once __DIR__.'/../includes/clinical_staff.php';
require_once __DIR__.'/../includes/prescriptions.php';
require_once __DIR__.'/../includes/patient_team_view.php';
require_role(clinical_staff_roles());$scope=clinical_staff_scope($pdo);
try{$patient=clinical_staff_patient($pdo,$scope,clinical_staff_id($_GET['id']??null));}
catch(DomainException $e){render_error(403,'ملف المريض غير متاح',$e->getMessage());}
$list=clinical_staff_sql_ids(clinical_staff_doctor_ids($scope));
$appointments=paginate_table($pdo,"SELECT a.id,a.appointment_date,a.appointment_time,a.status,d.full_name doctor FROM appointments a
 JOIN doctors d ON d.id=a.doctor_id AND d.archived_at IS NULL WHERE a.archived_at IS NULL AND a.patient_id=".(int)$patient['id']." AND a.doctor_id IN ($list) AND ".patient_team_scope_sql($scope,'a.patient_id','a.doctor_id'),
 ['doctor'=>'الطبيب','appointment_date'=>'التاريخ','appointment_time'=>'الوقت','status'=>'الحالة','__actions'=>'الإجراءات'],'staffpatientappointments','المواعيد ضمن أطبائي',['appointment_date'=>'desc','id'=>'desc']);
$teamRows=patient_team_assignment_rows($pdo,$scope,(int)$patient['id']);
$records=patient_team_staff_records($pdo,$scope,(int)$patient['id']);
$tasks=patient_team_staff_tasks($pdo,$scope,(int)$patient['id']);
$page_title='ملف المريض';require __DIR__.'/../includes/header.php';?>
<div class="form-page"><?php render_page_heading($page_title,'بيانات المريض ومواعيده لدى الأطباء المرتبطين بحسابك فقط.','patients',['label'=>'عودة إلى القائمة','path'=>'clinical_staff/index.php','secondary'=>true]);?>
<div class="panel"><h2><?=e($patient['full_name'])?></h2><dl class="record-summary">
<div><dt>رقم الملف</dt><dd><?=e($patient['patient_number'])?></dd></div><div><dt>الجنس</dt><dd><?=e(display_label($patient['gender']))?></dd></div>
<div><dt>تاريخ الميلاد</dt><dd><?=e($patient['birth_date'])?></dd></div><div><dt>الهاتف</dt><dd><?=e($patient['phone'])?></dd></div></dl></div>
<div class="panel"><h2>المواعيد ضمن أطبائي</h2><?php render_table_controls($appointments);?>
<div class="table-wrap" id="<?=e($appointments['id'])?>" role="region" tabindex="0"><table><?php render_table_header($appointments);?><tbody>
<?php table_empty_state($appointments['rows'],5,'لا توجد مواعيد متاحة للعرض.');foreach($appointments['rows'] as $a):?><tr><td><?=e($a['doctor'])?></td><td><?=e($a['appointment_date'])?></td><td><?=e($a['appointment_time'])?></td><td><?=status_badge($a['status'])?></td><td><a class="btn small" href="<?=e(BASE_URL.'/clinical_staff/detail.php?id='.(int)$a['id'])?>">فتح الموعد</a></td></tr><?php endforeach;?></tbody></table></div><?php render_table_pagination($appointments);?></div>
<div class="panel"><h2>الأطباء المكلّف بخدمة مرضاهم</h2><p><?=e(implode('، ',array_column($teamRows,'doctor')))?></p></div>
<div class="panel"><h2>التشخيصات والوصفات — للقراءة فقط</h2>
<?php if(!$records):?><p>لا توجد تشخيصات ضمن تكليفك حتى الآن.</p><?php endif;?>
<?php foreach($records as $m):?><div class="panel"><strong><?=e($m['doctor'])?> · <?=e($m['record_date'])?></strong><p><b>التشخيص:</b> <?=nl2br(e($m['diagnosis']))?></p><p><b>الوصفة النصية:</b> <?=nl2br(e($m['prescription']))?></p><?php render_record_prescription($pdo,(int)$m['id']);?></div><?php endforeach;?></div>
<?php patient_team_render_tasks($tasks,true);?></div>
<?php require __DIR__.'/../includes/footer.php';?>
