<?php
require_once __DIR__.'/../includes/functions.php'; require_role(['admin','reception','doctor']);
if ($_SERVER['REQUEST_METHOD']==='POST') {
 verify_csrf();
 $vals=[];
 $vals[] = trim((string)($_POST['patient_number'] ?? ''));
 $vals[] = trim((string)($_POST['full_name'] ?? ''));
 $vals[] = trim((string)($_POST['gender'] ?? ''));
 $vals[] = trim((string)($_POST['birth_date'] ?? ''));
 $vals[] = trim((string)($_POST['phone'] ?? ''));
 $vals[] = trim((string)($_POST['address'] ?? ''));
 $vals[] = trim((string)($_POST['blood_type'] ?? ''));
 $vals[] = trim((string)($_POST['emergency_contact'] ?? ''));
 try {
  $stmt=$pdo->prepare("INSERT INTO patients (patient_number,full_name,gender,birth_date,phone,address,blood_type,emergency_contact) VALUES (?,?,?,?,?,?,?,?)");
  $stmt->execute($vals); flash('تمت إضافة السجل بنجاح.');
 } catch(PDOException $e) { $operation_exception = $e;  flash(operation_error($operation_exception, 'تعذر حفظ السجل. راجعي البيانات المدخلة.'),'danger'); }
 redirect('patients/index.php');
}
$page_title='إدارة المرضى'; require __DIR__.'/../includes/header.php';
$patients_table=paginate_table($pdo, "SELECT * FROM patients", ['id'=>'#','patient_number'=>'رقم الملف','full_name'=>'اسم المريض','gender'=>'الجنس','birth_date'=>'تاريخ الميلاد','phone'=>'رقم الهاتف','address'=>'العنوان','blood_type'=>'فصيلة الدم','emergency_contact'=>'هاتف للطوارئ','created_at'=>'تاريخ الإضافة'], 'patients', 'ملفات المرضى', ['id'=>'desc']);
$rows=$patients_table['rows'];
?>
<?php render_page_heading('إدارة المرضى', 'ملفات المرضى وبيانات التواصل في سجل موحّد.', 'patients', ['label'=>'إضافة مريض', 'path'=>'patients/create.php']); ?>

<div class="panel"><h2 class="section-heading"><span>ملفات المرضى</span><span class="section-count"><?= $patients_table['filtered'] ?> سجل</span></h2><?php render_table_controls($patients_table); ?><div class="table-wrap" id="<?= e($patients_table['id']) ?>" role="region" tabindex="0" aria-label="ملفات المرضى"><table><?php render_table_header($patients_table); ?><tbody><?php table_empty_state($rows, 10, 'لا توجد سجلات حتى الآن. استخدم زر «إضافة مريض» أعلى الصفحة للبدء.'); ?><?php foreach($rows as $r): ?><tr><td><?= (int)$r['id'] ?></td><td><?= e($r["patient_number"]) ?></td><td><?= e($r["full_name"]) ?></td><td><?= e(display_label((string)$r['gender'])) ?></td><td><?= e($r["birth_date"]) ?></td><td><?= e($r["phone"]) ?></td><td><?= e($r["address"]) ?></td><td><?= e($r["blood_type"]) ?></td><td><?= e($r["emergency_contact"]) ?></td><td><?= e($r['created_at'] ?? $r['appointment_date'] ?? $r['record_date'] ?? '') ?></td></tr><?php endforeach; ?>
</tbody></table></div><?php render_table_pagination($patients_table); ?></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
