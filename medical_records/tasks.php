<?php
require_once __DIR__.'/../includes/functions.php';require_once __DIR__.'/../includes/clinical.php';require_once __DIR__.'/../includes/patient_team_view.php';
require_role(['doctor']);$doctor=clinical_require_doctor($pdo);$id=patient_team_id($_GET['record_id']??null);
try{$record=clinical_record($pdo,'medical_records',$id);if(!clinical_patient_access($pdo,(int)$record['patient_id']))throw new DomainException('المريض غير متاح.');}
catch(DomainException $e){render_error(403,'تعليمات السجل غير متاحة',$e->getMessage());}
$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();try{patient_team_add_tasks($pdo,$id,$_POST);flash('تم إرسال المهام إلى أعضاء الفريق.');redirect('medical_records/tasks.php?record_id='.$id);}
    catch(Throwable $e){$error=$e instanceof DomainException?$e->getMessage():operation_error($e,'تعذر إرسال التعليمات.');}
}
$tasks=patient_team_doctor_tasks($pdo,$id,(int)$doctor['id']);$assignment=patient_team_current($pdo,(int)$record['patient_id'],(int)$doctor['id']);
$canAdd=$assignment&&patient_team_eligible_member($pdo,(int)$doctor['id'],(int)$assignment['nurse_profile_id'],'nurse')&&patient_team_eligible_member($pdo,(int)$doctor['id'],(int)$assignment['assistant_profile_id'],'physician_assistant');
$page_title='تعليمات الطبيب والمهام';require __DIR__.'/../includes/header.php';?>
<?php render_page_heading($page_title,'تعليمات مرقمة للسجل الطبي رقم '.$id.'، مرتبط بالتشخيص والوصفة، مع تتبع التنفيذ.','medical_records',['label'=>'العودة إلى السجل','path'=>'medical_records/edit.php?id='.$id,'secondary'=>true]);?>
<div class="panel"><p><strong>التشخيص:</strong> <?=nl2br(e($record['diagnosis']))?></p>
<a class="btn" href="<?=e(BASE_URL.'/patients/team.php?id='.(int)$record['patient_id'])?>">تحديد أو تعديل المسؤولين عن المريض</a></div>
<?php if($error):?><div class="alert danger" role="alert"><?=e($error)?></div><?php endif;?>
<?php if($canAdd):?><div class="panel"><h2>إضافة تعليمات جديدة (حتى 4 في كل مرة)</h2><form method="post" class="form-grid"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
<?php for($i=1;$i<=4;$i++):?><label>تعليمات المهمة <?=$i?><textarea name="task_text[]" maxlength="3000" rows="2"></textarea></label><label>المسؤول عن المهمة <?=$i?><select name="task_role[]"><option value="nurse">الممرض المسؤول</option><option value="physician_assistant">مساعد الطبيب المسؤول</option></select></label><?php endfor;?>
<div class="form-actions"><button type="submit" class="btn primary">إرسال التعليمات</button></div></form></div>
<?php else:?><div class="alert info">حدد ممرضًا ومساعدًا فعالين للمريض أولًا.</div><?php endif;?>
<?php patient_team_render_tasks($tasks);require __DIR__.'/../includes/footer.php';?>
