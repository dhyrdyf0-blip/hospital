<?php
require_once __DIR__.'/../includes/functions.php';require_once __DIR__.'/../includes/clinical_staff.php';
require_role(clinical_staff_roles());$scope=clinical_staff_scope($pdo);
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();$id=patient_team_id($_POST['notification_id']??null);
    try{patient_team_mark_read($pdo,$id);redirect('clinical_staff/notifications.php');}
    catch(DomainException $error){render_error(403,'الإشعار غير متاح',$error->getMessage());}
    catch(Throwable $error){flash(operation_error($error,'تعذر حفظ حالة الإشعار.'),'danger');redirect('clinical_staff/notifications.php');}
}
$rows=patient_team_notifications($pdo,$scope);$page_title='الإشعارات';require __DIR__.'/../includes/header.php';?>
<?php render_page_heading($page_title,'تكليفات المرضى والمهام الجديدة المرتبطة بحسابك.','appointments',['label'=>'مرضاي','path'=>'clinical_staff/index.php','secondary'=>true]);?>
<div class="panel"><h2>صندوق الإشعارات (<?=count(array_filter($rows,static fn($x)=>$x['read_at']===null))?> جديد)</h2>
<div class="table-wrap"><table><thead><tr><th>الحالة</th><th>التكليف</th><th>المريض</th><th>الطبيب</th><th>الوقت</th><th>الإجراء</th></tr></thead><tbody>
<?php table_empty_state($rows,6,'لا توجد إشعارات لتكليفاتك الحالية.');foreach($rows as $n):?><tr>
<td><?=$n['read_at']===null?'جديد':'مقروء'?></td><td><?=$n['kind']==='task_assigned'?'مهمة جديدة رقم '.(int)$n['task_number']:'تكليف بمريض'?></td><td><?=e($n['patient'])?></td><td><?=e($n['doctor'])?></td><td><?=e($n['created_at'])?></td><td><a class="btn small" href="<?=e(BASE_URL.'/clinical_staff/patient.php?id='.(int)$n['patient_id'])?>">فتح ملف المريض</a>
<?php if($n['read_at']===null):?><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="notification_id" value="<?=(int)$n['id']?>"><button class="btn small">تحديد كمقروء</button></form><?php endif;?></td></tr><?php endforeach;?></tbody></table></div></div>
<?php require __DIR__.'/../includes/footer.php';?>
