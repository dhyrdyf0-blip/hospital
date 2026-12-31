<?php
require_once __DIR__.'/../includes/functions.php';
require_once __DIR__.'/../includes/clinical_staff.php';
require_once __DIR__.'/../includes/prescriptions.php';
require_role(clinical_staff_roles());
$scope=clinical_staff_scope($pdo);$ids=clinical_staff_doctor_ids($scope);$list=clinical_staff_sql_ids($ids);
$appointments=paginate_table($pdo,"SELECT a.id,a.appointment_date,a.appointment_time,a.status,p.full_name patient,d.full_name doctor,p.id patient_id
 FROM appointments a JOIN patients p ON p.id=a.patient_id AND p.archived_at IS NULL JOIN doctors d ON d.id=a.doctor_id AND d.archived_at IS NULL
 WHERE a.archived_at IS NULL AND a.doctor_id IN ($list) AND ".patient_team_scope_sql($scope,'a.patient_id','a.doctor_id'),
 ['patient'=>'المريض','doctor'=>'الطبيب','appointment_date'=>'التاريخ','appointment_time'=>'الوقت','status'=>'الحالة','__actions'=>'الإجراءات'],'staffappointments','مواعيد أطبائي',['appointment_date'=>'desc','appointment_time'=>'desc','id'=>'desc']);
$patients=paginate_table($pdo,'SELECT p.id,p.patient_number,p.full_name,p.gender,p.phone FROM patients p WHERE p.archived_at IS NULL AND '.clinical_staff_patient_predicate($scope),
 ['patient_number'=>'رقم الملف','full_name'=>'اسم المريض','gender'=>'الجنس','phone'=>'الهاتف','__actions'=>'الطبيب والتشخيص والوصفة والمهام'],'staffpatients','مرضاي',['full_name'=>'asc','id'=>'desc']);
$assistant=$scope['role']==='physician_assistant';$page_title='مرضاي';require __DIR__.'/../includes/header.php';?>
<?php render_page_heading($page_title,$assistant?'تنظيم المواعيد وتجهيز ملف الزيارة دون تشخيص أو وصفة.':'متابعة المرضى وتسجيل العلامات الحيوية وملاحظات التمريض.','appointments',
 $assistant&&$ids?['label'=>'حجز موعد','path'=>'clinical_staff/appointment.php']:null);?>
<?php $unread=patient_team_unread_count($pdo,$scope);?><div class="panel"><a class="btn" href="<?=e(BASE_URL.'/clinical_staff/notifications.php')?>">الإشعارات (<?=$unread?> جديد)</a><p>تظهر فقط الملفات المكلّف بها أنت شخصيًا، وليس جميع مرضى الطبيب.</p></div>
<?php if(!$ids):?><div class="alert info" role="status">لا يوجد طبيب فعال مرتبط بقسمك. اطلب من مسؤول النظام استكمال ملف الطاقم وتعيين الأطباء.</div><?php else:?><div class="panel"><h2>الأطباء المرتبطون</h2><p><?=e(implode('، ',array_column($scope['doctors'],'full_name')))?></p></div><?php endif;?>
<div class="panel"><h2 class="section-heading"><span>مواعيد أطبائي</span><span class="section-count"><?=$appointments['filtered']?> سجل</span></h2>
<?php render_table_controls($appointments);?>
<div class="table-wrap" id="<?=e($appointments['id'])?>" role="region" tabindex="0" aria-label="مواعيد أطبائي"><table><?php render_table_header($appointments);?><tbody>
<?php table_empty_state($appointments['rows'],6,'لا توجد مواعيد ضمن نطاق أطبائك.');foreach($appointments['rows'] as $a):?>
<tr><td><?=e($a['patient'])?></td><td><?=e($a['doctor'])?></td><td><?=e($a['appointment_date'])?></td><td><?=e($a['appointment_time'])?></td><td><?=status_badge($a['status'])?></td>
<td><div class="row-actions"><a class="btn small" href="<?=e(BASE_URL.'/clinical_staff/patient.php?id='.(int)$a['patient_id'])?>">ملف المريض</a><a class="btn small primary" href="<?=e(BASE_URL.'/clinical_staff/detail.php?id='.(int)$a['id'])?>"><?=$assistant?'تجهيز الزيارة':'تسجيل التمريض'?></a>
<?php if($assistant&&$a['status']==='scheduled'):?><a class="btn small" href="<?=e(BASE_URL.'/clinical_staff/appointment.php?id='.(int)$a['id'])?>">تنظيم الموعد</a><?php endif;?></div></td></tr>
<?php endforeach;?></tbody></table></div><?php render_table_pagination($appointments);?></div>
<div class="panel"><h2 class="section-heading"><span>مرضاي</span><span class="section-count"><?=$patients['filtered']?> سجل</span></h2>
<?php render_table_controls($patients);?>
<div class="table-wrap" id="<?=e($patients['id'])?>" role="region" tabindex="0" aria-label="مرضى أطبائي"><table><?php render_table_header($patients);?><tbody>
<?php table_empty_state($patients['rows'],5,'لا يوجد مرضى ضمن نطاق أطبائك.');foreach($patients['rows'] as $p):?><tr><td><?=e($p['patient_number'])?></td><td><?=e($p['full_name'])?></td><td><?=e(display_label($p['gender']))?></td><td><?=e($p['phone'])?></td><td><?php $patientId=(int)$p['id'];$teamRows=patient_team_assignment_rows($pdo,$scope,$patientId);$records=patient_team_staff_records($pdo,$scope,$patientId);$tasks=patient_team_staff_tasks($pdo,$scope,$patientId);?>
<div><strong>الطبيب:</strong> <?=e(implode('، ',array_column($teamRows,'doctor')))?></div>
<?php $shown=[];foreach($records as $m):if(isset($shown[$m['doctor_id']]))continue;$shown[$m['doctor_id']]=true;?><div><strong><?=e($m['doctor'])?> · التشخيص:</strong> <?=e($m['diagnosis'])?></div><div><strong>الوصفة النصية:</strong> <?=e($m['prescription'])?></div>
<?php render_record_prescription($pdo,(int)$m['id']);endforeach;?>
<div>مهامي: <?=count($tasks)?> · <?=count(array_filter($tasks,static fn($t)=>$t['status']!=='completed'))?> غير منجزة</div>
<a class="btn small" href="<?=e(BASE_URL.'/clinical_staff/patient.php?id='.$patientId)?>">فتح الملف والمهام</a></td></tr><?php endforeach;?>
</tbody></table></div><?php render_table_pagination($patients);?></div>
<?php require __DIR__.'/../includes/footer.php';?>
