<?php
require_once __DIR__.'/../includes/functions.php';require_once __DIR__.'/../includes/clinical_staff.php';
require_role(clinical_staff_roles());
if($_SERVER['REQUEST_METHOD']!=='POST'){header('Allow: POST');show_error_page(405);}
verify_csrf();
$id=patient_team_id($_POST['task_id']??null);$status=$_POST['status']??null;
if(!$id||!is_string($status))render_error(400,'المهمة غير صالحة','تحقق من الإجراء.');
try{$patient=patient_team_transition($pdo,$id,$status);flash('تم تحديث حالة المهمة.');redirect('clinical_staff/patient.php?id='.$patient);}
catch(DomainException $error){render_error(403,'الإجراء غير متاح',$error->getMessage());}
catch(Throwable $error){flash(operation_error($error,'تعذر حفظ حالة المهمة.'),'danger');redirect('clinical_staff/index.php');}
