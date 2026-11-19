<?php
require_once __DIR__.'/../includes/functions.php'; require_role(['admin','doctor']);
if ($_SERVER['REQUEST_METHOD']==='POST') {
 verify_csrf(); $s=$pdo->prepare('INSERT INTO medical_records(patient_id,doctor_id,diagnosis,treatment,prescription) VALUES(?,?,?,?,?)');
 try { $s->execute([(int)$_POST['patient_id'],(int)$_POST['doctor_id'],trim($_POST['diagnosis']),trim($_POST['treatment']),trim($_POST['prescription'])]); flash('تم حفظ السجل الطبي.'); }
 catch(PDOException $e){ $operation_exception = $e;  flash(operation_error($operation_exception, 'تعذر حفظ السجل الطبي.'),'danger'); } redirect('medical_records/index.php');
}
$page_title='السجلات الطبية'; require __DIR__.'/../includes/header.php';

$records_table=paginate_table($pdo, 'SELECT m.*,p.full_name patient,d.full_name doctor FROM medical_records m JOIN patients p ON p.id=m.patient_id JOIN doctors d ON d.id=m.doctor_id', ['patient'=>'المريض','doctor'=>'الطبيب','diagnosis'=>'التشخيص','treatment'=>'العلاج','prescription'=>'الوصفة','record_date'=>'التاريخ','__actions'=>'الإجراءات'], 'records', 'السجلات الطبية', ['record_date'=>'desc','id'=>'desc']);
$rows=$records_table['rows'];
?>
<?php render_page_heading('السجلات الطبية', 'التشخيصات والعلاجات والوصفات المرتبطة بكل مريض.', 'medical_records', ['label'=>'إضافة سجل طبي', 'path'=>'medical_records/create.php']); ?>
<div class="panel"><h2 class="section-heading"><span>السجلات السابقة</span><span class="section-count"><?= $records_table['filtered'] ?> سجل</span></h2><?php render_table_controls($records_table); ?><div class="table-wrap" id="<?= e($records_table['id']) ?>" role="region" tabindex="0" aria-label="السجلات السابقة"><table><?php render_table_header($records_table); ?><tbody><?php table_empty_state($rows, 7, 'لا توجد سجلات حتى الآن. استخدم زر «إضافة سجل طبي» أعلى الصفحة للبدء.'); ?><?php foreach($rows as $r): ?><tr><td><?= e($r['patient']) ?></td><td><?= e($r['doctor']) ?></td><td><?= e($r['diagnosis']) ?></td><td><?= e($r['treatment']) ?></td><td><?= e($r['prescription']) ?></td><td><?= e($r['record_date']) ?></td><td><?php render_record_edit_link('medical_records', (int)$r['id']); ?></td></tr><?php endforeach; ?></tbody></table></div><?php render_table_pagination($records_table); ?></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
