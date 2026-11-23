<?php
require_once __DIR__.'/../includes/functions.php'; require_role(['admin','doctor','lab']);
if ($_SERVER['REQUEST_METHOD']==='POST') {
 verify_csrf();
 if (($_POST['action']??'')==='request') {
  $s=$pdo->prepare('INSERT INTO lab_requests(patient_id,doctor_id,test_id) VALUES(?,?,?)');
  try{$s->execute([(int)$_POST['patient_id'],(int)$_POST['doctor_id'],(int)$_POST['test_id']]);flash('تم تسجيل طلب الفحص.');}catch(PDOException $e){ $operation_exception = $e; flash(operation_error($operation_exception, 'تعذر تسجيل الطلب.'),'danger');}
 } else {
  $s=$pdo->prepare("UPDATE lab_requests SET result=?,status='completed' WHERE id=?");
  $s->execute([trim($_POST['result']), (int)$_POST['request_id']]); flash('تم حفظ نتيجة الفحص.');
 }
 redirect('laboratory/index.php');
}
$page_title='المختبر'; require __DIR__.'/../includes/header.php';

$laboratory_table=paginate_table($pdo, 'SELECT lr.*,p.full_name patient,d.full_name doctor,t.test_name FROM lab_requests lr JOIN patients p ON p.id=lr.patient_id JOIN doctors d ON d.id=lr.doctor_id JOIN lab_tests t ON t.id=lr.test_id', ['patient'=>'المريض','test_name'=>'الفحص','doctor'=>'الطبيب','status'=>'الحالة','result'=>'النتيجة والإجراءات'], 'laboratory', 'طلبات الفحص', ['request_date'=>'desc','id'=>'desc']);
$rows=$laboratory_table['rows'];
?>
<?php render_page_heading('المختبر والفحوصات', 'طلبات الفحوصات ونتائجها في مكان واحد.', 'laboratory', ['label'=>'طلب فحص', 'path'=>'laboratory/create.php']); ?>
<div class="panel"><h2 class="section-heading"><span>طلبات الفحص والنتائج</span><span class="section-count"><?= $laboratory_table['filtered'] ?> سجل</span></h2><?php render_table_controls($laboratory_table); ?><div class="table-wrap" id="<?= e($laboratory_table['id']) ?>" role="region" tabindex="0" aria-label="طلبات الفحص والنتائج"><table><?php render_table_header($laboratory_table); ?><tbody><?php table_empty_state($rows, 5, 'لا توجد سجلات حتى الآن. استخدم زر «طلب فحص» أعلى الصفحة للبدء.'); ?><?php foreach($rows as $r): ?><tr><td><?= e($r['patient']) ?></td><td><?= e($r['test_name']) ?></td><td><?= e($r['doctor']) ?></td><td><?= status_badge((string)$r['status']) ?></td><td><div class="row-actions"><?php render_record_edit_link('laboratory', (int)$r['id']); render_record_delete_link('laboratory', (int)$r['id']); ?><?php if($r['result']): ?><span class="result-text"><?= e($r['result']) ?></span><?php endif; ?><?php if($r['status']!=='cancelled'): ?><a class="btn small" href="<?= BASE_URL ?>/laboratory/result.php?id=<?= (int)$r['id'] ?>"><?= $r['status']==='pending' ? 'تسجيل النتيجة' : 'تعديل النتيجة' ?></a><?php endif; ?></div></td></tr><?php endforeach; ?></tbody></table></div><?php render_table_pagination($laboratory_table); ?></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
