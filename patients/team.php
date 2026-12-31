<?php
require_once __DIR__.'/../includes/functions.php';require_once __DIR__.'/../includes/clinical.php';require_once __DIR__.'/../includes/patient_team_view.php';
require_role(['doctor']);$doctor=clinical_require_doctor($pdo);$id=patient_team_id($_GET['id']??null);
if(!$id||!clinical_patient_access($pdo,$id))render_error(403,'ملف المريض غير متاح','اختر مريضًا مرتبطًا بك.');
$s=$pdo->prepare('SELECT full_name FROM patients WHERE id=? AND archived_at IS NULL');$s->execute([$id]);$patient=$s->fetchColumn();
$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    try{$pdo->beginTransaction();if(!clinical_patient_access($pdo,$id))throw new DomainException('ملف المريض غير متاح.');
        patient_team_apply($pdo,$id,(int)$doctor['id'],$_POST);$pdo->commit();flash('تم حفظ المسؤولين عن المريض.');redirect('patients/profile.php?id='.$id);
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$error=$e instanceof DomainException?$e->getMessage():operation_error($e,'تعذر حفظ تكليف المريض.');}
}
$page_title='تعديل المسؤولين عن المريض';require __DIR__.'/../includes/header.php';?>
<div class="form-page"><?php render_page_heading($page_title,(string)$patient,'patients',['label'=>'ملف المريض','path'=>'patients/profile.php?id='.$id,'secondary'=>true]);?>
<div class="panel"><?php if($error):?><div class="alert danger" role="alert"><?=e($error)?></div><?php endif;?>
<form method="post" class="form-grid"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><?php patient_team_render_fields($pdo,(int)$doctor['id'],$id);?><div class="form-actions"><button type="submit" class="btn primary">حفظ المسؤولين</button></div></form></div></div>
<?php require __DIR__.'/../includes/footer.php';?>
