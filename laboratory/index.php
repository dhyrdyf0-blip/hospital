<?php
require_once __DIR__.'/../includes/functions.php';
require_once __DIR__.'/../includes/clinical.php';
require_role(['admin','doctor','lab']);
$doctor=clinical_require_doctor($pdo);
$scope=$doctor?' AND lr.doctor_id='.(int)$doctor['id']:'';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    if(($_POST['action']??'')==='request')clinical_create_post('laboratory');
    if(($_POST['action']??'')!=='result')render_error(400,'عملية غير صالحة','استخدم النموذج المخصص.');
    $id=filter_var($_POST['request_id']??'',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);if(!$id)render_error(400,'طلب غير صالح','اختر طلب فحص صحيحًا.');
    $fields=['result'=>['نتيجة الفحص','textarea',65535,true]];
    try{
        $values=validate_form_fields($pdo,$fields,$_POST);$pdo->beginTransaction();
        $request=clinical_record($pdo,'laboratory',(int)$id,true);
        lock_form_references($pdo,record_edit_definitions()['laboratory']['fields'],$request);
        if (!empty($request['visit_id'])) {
            $visit=clinical_visit($pdo,(int)$request['visit_id'],true);
            if ((int)$visit['patient_id']!==(int)$request['patient_id'] || (int)$visit['doctor_id']!==(int)$request['doctor_id']) throw new DomainException('طلب الفحص لا يطابق الزيارة.');
        }
        if($request['status']==='cancelled')throw new DomainException('طلب الفحص غير متاح لتسجيل نتيجة.');
        $pdo->prepare("UPDATE lab_requests SET result=?,status='completed' WHERE id=?")->execute([$values['result'],$id]);
        audit_mutation($pdo, 'update', 'lab_requests', (int)$id);
        $pdo->commit();flash('تم حفظ نتيجة الفحص.');redirect('laboratory/index.php');
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();preserve_form_failure('laboratory/result.php?id='.$id,$fields,$e instanceof DomainException?$e->getMessage():operation_error($e,'تعذر حفظ النتيجة.'));}
}
$page_title='المختبر'; require __DIR__.'/../includes/header.php';

$laboratory_table=paginate_table($pdo, 'SELECT lr.*,p.full_name patient,d.full_name doctor,t.test_name FROM `lab_requests` lr JOIN `patients` p ON p.id=lr.patient_id JOIN `doctors` d ON d.id=lr.doctor_id JOIN `lab_tests` t ON t.id=lr.test_id WHERE lr.archived_at IS NULL AND p.archived_at IS NULL AND d.archived_at IS NULL AND t.archived_at IS NULL'.$scope, ['patient'=>'المريض','test_name'=>'الفحص','doctor'=>'الطبيب','status'=>'الحالة','result'=>'النتيجة والإجراءات'], 'laboratory', 'طلبات الفحص', ['request_date'=>'desc','id'=>'desc']);
$rows=$laboratory_table['rows'];
?>
<?php render_page_heading('المختبر والفحوصات', 'طلبات الفحوصات ونتائجها في مكان واحد.', 'laboratory', ['label'=>'طلب فحص', 'path'=>'laboratory/create.php']); ?>
<div class="panel"><h2 class="section-heading"><span>طلبات الفحص والنتائج</span><span class="section-count"><?= $laboratory_table['filtered'] ?> سجل</span></h2><?php render_table_controls($laboratory_table); ?><div class="table-wrap" id="<?= e($laboratory_table['id']) ?>" role="region" tabindex="0" aria-label="طلبات الفحص والنتائج"><table><?php render_table_header($laboratory_table); ?><tbody><?php table_empty_state($rows, 5, 'لا توجد سجلات حتى الآن. استخدم زر «طلب فحص» أعلى الصفحة للبدء.'); ?><?php foreach($rows as $r): ?><tr><td><?= e($r['patient']) ?></td><td><?= e($r['test_name']) ?></td><td><?= e($r['doctor']) ?></td><td><?= status_badge((string)$r['status']) ?></td><td><div class="row-actions"><?php render_record_edit_link('laboratory', (int)$r['id']); render_record_delete_link('laboratory', (int)$r['id']); ?><?php if($r['result']): ?><span class="result-text"><?= e($r['result']) ?></span><?php endif; ?><?php if($r['status']!=='cancelled'): ?><a class="btn small" href="<?= BASE_URL ?>/laboratory/result.php?id=<?= (int)$r['id'] ?>"><?= $r['status']==='pending' ? 'تسجيل النتيجة' : 'تعديل النتيجة' ?></a><?php endif; ?></div></td></tr><?php endforeach; ?></tbody></table></div><?php render_table_pagination($laboratory_table); ?></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
