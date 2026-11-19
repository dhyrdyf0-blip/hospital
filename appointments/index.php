<?php
require_once __DIR__.'/../includes/functions.php'; require_role(['admin','reception','doctor']);
if ($_SERVER['REQUEST_METHOD']==='POST') {
 verify_csrf(); $patient=(int)($_POST['patient_id']??0); $doctor=(int)($_POST['doctor_id']??0);
 $date=$_POST['appointment_date']??''; $time=$_POST['appointment_time']??''; $notes=trim($_POST['notes']??'');
 try {
  $s=$pdo->prepare("INSERT INTO appointments(patient_id,doctor_id,appointment_date,appointment_time,notes) VALUES(?,?,?,?,?)");
  $s->execute([$patient,$doctor,$date,$time,$notes]); flash('تم حجز الموعد.');
 } catch(PDOException $e) { $operation_exception = $e;  flash(operation_error($operation_exception, 'تعذر حجز الموعد. تأكدي من البيانات أو أن الفترة غير محجوزة للطبيب.'),'danger'); }
 redirect('appointments/index.php');
}
$page_title='المواعيد'; require __DIR__.'/../includes/header.php';


$appointments_table=paginate_table($pdo, 'SELECT a.*,p.full_name patient,d.full_name doctor FROM appointments a JOIN patients p ON p.id=a.patient_id JOIN doctors d ON d.id=a.doctor_id', ['patient'=>'المريض','doctor'=>'الطبيب','appointment_date'=>'التاريخ','appointment_time'=>'الوقت','status'=>'الحالة','notes'=>'ملاحظات','__actions'=>'الإجراءات'], 'appointments', 'المواعيد', ['appointment_date'=>'desc','appointment_time'=>'desc','id'=>'desc']);
$rows=$appointments_table['rows'];
?>
<?php render_page_heading('إدارة المواعيد', 'حجز المواعيد ومتابعة جدول الزيارات وحالتها.', 'appointments', ['label'=>'حجز موعد', 'path'=>'appointments/create.php']); ?>
<div class="panel"><h2 class="section-heading"><span>قائمة المواعيد</span><span class="section-count"><?= $appointments_table['filtered'] ?> سجل</span></h2><?php render_table_controls($appointments_table); ?><div class="table-wrap" id="<?= e($appointments_table['id']) ?>" role="region" tabindex="0" aria-label="قائمة المواعيد"><table><?php render_table_header($appointments_table); ?><tbody><?php table_empty_state($rows, 7, 'لا توجد سجلات حتى الآن. استخدم زر «حجز موعد» أعلى الصفحة للبدء.'); ?><?php foreach($rows as $r): ?><tr><td><?= e($r['patient']) ?></td><td><?= e($r['doctor']) ?></td><td><?= e($r['appointment_date']) ?></td><td><?= e($r['appointment_time']) ?></td><td><?= status_badge((string)$r['status']) ?></td><td><?= e($r['notes']) ?></td><td><?php render_record_edit_link('appointments', (int)$r['id']); ?></td></tr><?php endforeach; ?></tbody></table></div><?php render_table_pagination($appointments_table); ?></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
