<?php
require_once __DIR__.'/../includes/functions.php';
require_once __DIR__.'/../includes/prescriptions.php';
require_once __DIR__.'/../includes/patient_team_view.php';
require_role(['admin','doctor']);
if (!in_array($_SERVER['REQUEST_METHOD'],['GET','POST'],true)) {header('Allow: GET, POST');show_error_page(405);}
try {$recordId=hospital_rx_positive_id($_GET['record_id']??'');} catch(DomainException $e){show_error_page(404);}
try {$record=hospital_rx_record($pdo,$recordId);} catch(DomainException $e){render_error(403,'الوصفة غير متاحة',$e->getMessage());}
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    try {
        if (($_POST['cancel_prescription']??null)==='1') {
            hospital_cancel_prescription($pdo,$recordId);
            flash('تم إلغاء الوصفة المعتمدة قبل الصرف.');
        } else {
            if (($_POST['rx_form']??null)!=='1') throw new DomainException('نموذج الوصفة غير صالح.');
            $pdo->beginTransaction();save_record_prescription($pdo,$recordId,$_POST);$pdo->commit();
            flash(($_POST['rx_action']??'')==='approve'?'تم اعتماد الوصفة وإرسالها للصيدلية.':'تم حفظ الوصفة.');
        }
        redirect('medical_records/prescription.php?record_id='.$recordId);
    } catch(Throwable $e) {if($pdo->inTransaction())$pdo->rollBack();$error=$e instanceof DomainException?$e->getMessage():operation_error($e,'تعذر حفظ الوصفة.');}
}
$rx=hospital_rx_get($pdo,$recordId);
$page_title='وصفة السجل الطبي';require __DIR__.'/../includes/header.php';
render_page_heading($page_title,'المريض والطبيب مرتبطان بالسجل الطبي. النص القديم محفوظ للقراءة.','medical_records',['label'=>'العودة إلى السجلات','path'=>'medical_records/index.php','secondary'=>true]);
?>
<div class="panel"><dl class="record-summary"><div><dt>المريض</dt><dd><?= e($record['patient']) ?></dd></div><div><dt>الطبيب</dt><dd><?= e($record['doctor']) ?></dd></div></dl>
<?php if(trim((string)$record['prescription'])!==''): ?><h3>الملاحظات والوصفة النصية</h3><p><?= nl2br(e($record['prescription'])) ?></p><?php endif; ?>
<?php if($error):?><div class="alert danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<?php if(!$rx||$rx['status']==='draft'):?><form method="post" class="form-grid"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><?php if(($_SESSION['role']??'')==='doctor')patient_team_render_fields($pdo,(int)$record['doctor_id'],(int)$record['patient_id']);prescription_fields($pdo,$recordId,$error?$_POST:null);?><div class="form-actions"><button type="submit" class="btn primary">حفظ الوصفة</button></div></form><?php else: render_record_prescription($pdo,$recordId); endif; ?>
<?php if($rx&&in_array($rx['status'],['approved','in_progress'],true)):?><form method="post" class="form-grid" data-confirm="إلغاء الوصفة المعتمدة؟ لن يمكن صرفها بعد الإلغاء."><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="cancel_prescription" value="1"><div class="form-actions"><button type="submit" class="btn danger">إلغاء الوصفة قبل الصرف</button></div></form><?php endif; ?>
<?php if(($_SESSION['role']??'')==='doctor'):?><div class="form-actions"><a class="btn" href="<?=e(BASE_URL.'/medical_records/tasks.php?record_id='.$recordId)?>">كتابة تعليمات الطبيب ومتابعة المهام</a></div><?php endif;?>
</div>
<?php require __DIR__.'/../includes/footer.php'; ?>
