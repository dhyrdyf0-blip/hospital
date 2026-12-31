<?php
require_once __DIR__.'/../includes/functions.php';
require_once __DIR__.'/../includes/clinical_staff.php';
require_role(clinical_staff_roles());
$scope=clinical_staff_scope($pdo);$ids=clinical_staff_doctor_ids($scope);$list=clinical_staff_sql_ids($ids);
$appointments=paginate_table($pdo,"SELECT a.id,a.appointment_date,a.appointment_time,a.status,p.full_name patient,d.full_name doctor,p.id patient_id
 FROM appointments a JOIN patients p ON p.id=a.patient_id AND p.archived_at IS NULL JOIN doctors d ON d.id=a.doctor_id AND d.archived_at IS NULL
 WHERE a.archived_at IS NULL AND a.doctor_id IN ($list)",
 ['patient'=>'المريض','doctor'=>'الطبيب','appointment_date'=>'التاريخ','appointment_time'=>'الوقت','status'=>'الحالة','__actions'=>'الإجراءات'],'staffappointments','مواعيد أطبائي',['appointment_date'=>'desc','appointment_time'=>'desc','id'=>'desc']);
$patients=paginate_table($pdo,'SELECT p.id,p.patient_number,p.full_name,p.gender,p.phone FROM patients p WHERE p.archived_at IS NULL AND '.clinical_staff_patient_predicate($ids),
 ['patient_number'=>'رقم الملف','full_name'=>'اسم المريض','gender'=>'الجنس','phone'=>'الهاتف','__actions'=>'الإجراءات'],'staffpatients','مرضى أطبائي',['full_name'=>'asc','id'=>'desc']);
$assistant=$scope['role']==='physician_assistant';$page_title='مرضى ومواعيد أطبائي';require __DIR__.'/../includes/header.php';?>
<?php render_page_heading($page_title,$assistant?'تنظيم المواعيد وتجهيز ملف الزيارة دون تشخيص أو وصفة.':'متابعة المرضى وتسجيل العلامات الحيوية وملاحظات التمريض.','appointments',
 $assistant&&$ids?['label'=>'حجز موعد','path'=>'clinical_staff/appointment.php']:null);?>
<?php if(!$ids):?><div class="alert info" role="status">لا يوجد طبيب فعال مرتبط بقسمك. اطلب من مسؤول النظام استكمال ملف الطاقم وتعيين الأطباء.</div><?php else:?><div class="panel"><h2>الأطباء المرتبطون</h2><p><?=e(implode('، ',array_column($scope['doctors'],'full_name')))?></p></div><?php endif;?>
<div class="panel"><h2 class="section-heading"><span>مواعيد أطبائي</span><span class="section-count"><?=$appointments['filtered']?> سجل</span></h2>
<?php render_table_controls($appointments);?>
<div class="table-wrap" id="<?=e($appointments['id'])?>" role="region" tabindex="0" aria-label="مواعيد أطبائي"><table><?php render_table_header($appointments);?><tbody>
<?php table_empty_state($appointments['rows'],6,'لا توجد مواعيد ضمن نطاق أطبائك.');foreach($appointments['rows'] as $a):?>
<tr><td><?=e($a['patient'])?></td><td><?=e($a['doctor'])?></td><td><?=e($a['appointment_date'])?></td><td><?=e($a['appointment_time'])?></td><td><?=status_badge($a['status'])?></td>
<td><div class="row-actions"><a class="btn small" href="<?=e(BASE_URL.'/clinical_staff/patient.php?id='.(int)$a['patient_id'])?>">ملف المريض</a><a class="btn small primary" href="<?=e(BASE_URL.'/clinical_staff/detail.php?id='.(int)$a['id'])?>"><?=$assistant?'تجهيز الزيارة':'تسجيل التمريض'?></a>
<?php if($assistant&&$a['status']==='scheduled'):?><a class="btn small" href="<?=e(BASE_URL.'/clinical_staff/appointment.php?id='.(int)$a['id'])?>">تنظيم الموعد</a><?php endif;?></div></td></tr>
<?php endforeach;?></tbody></table></div><?php render_table_pagination($appointments);?></div>
<div class="panel"><h2 class="section-heading"><span>مرضى أطبائي</span><span class="section-count"><?=$patients['filtered']?> سجل</span></h2>
<?php render_table_controls($patients);?>
<div class="table-wrap" id="<?=e($patients['id'])?>" role="region" tabindex="0" aria-label="مرضى أطبائي"><table><?php render_table_header($patients);?><tbody>
<?php table_empty_state($patients['rows'],5,'لا يوجد مرضى ضمن نطاق أطبائك.');foreach($patients['rows'] as $p):?><tr><td><?=e($p['patient_number'])?></td><td><?=e($p['full_name'])?></td><td><?=e(display_label($p['gender']))?></td><td><?=e($p['phone'])?></td><td><a class="btn small" href="<?=e(BASE_URL.'/clinical_staff/patient.php?id='.(int)$p['id'])?>">فتح الملف</a></td></tr><?php endforeach;?>
</tbody></table></div><?php render_table_pagination($patients);?></div>
<?php require __DIR__.'/../includes/footer.php';?>
