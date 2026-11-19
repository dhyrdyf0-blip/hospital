<?php
require_once __DIR__.'/../includes/functions.php'; require_role(['admin','reception','doctor']);
if ($_SERVER['REQUEST_METHOD']==='POST') {
 verify_csrf();
 $vals=[];
 $vals[] = trim((string)($_POST['patient_number'] ?? ''));
 $vals[] = trim((string)($_POST['full_name'] ?? ''));
 $vals[] = trim((string)($_POST['gender'] ?? ''));
 $vals[] = trim((string)($_POST['birth_date'] ?? '')) ?: null;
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
$patients_table=paginate_table($pdo, "SELECT * FROM patients", ['id'=>'#','patient_number'=>'رقم الملف','full_name'=>'اسم المريض','gender'=>'الجنس','birth_date'=>'تاريخ الميلاد','phone'=>'رقم الهاتف','address'=>'العنوان','blood_type'=>'فصيلة الدم','emergency_contact'=>'هاتف للطوارئ','created_at'=>'تاريخ الإضافة','__actions'=>'الإجراءات'], 'patients', 'ملفات المرضى', ['id'=>'desc']);
$rows=$patients_table['rows'];
?>
<?php render_page_heading('إدارة المرضى', 'ملفات المرضى وبيانات التواصل في سجل موحّد.', 'patients', ['label'=>'إضافة مريض', 'path'=>'patients/create.php']); ?>

<div class="panel"><h2 class="section-heading"><span>ملفات المرضى</span><span class="section-count"><?= $patients_table['filtered'] ?> سجل</span></h2><?php render_table_controls($patients_table); ?><div class="table-wrap" id="<?= e($patients_table['id']) ?>" role="region" tabindex="0" aria-label="ملفات المرضى"><table><?php render_table_header($patients_table); ?><tbody><?php table_empty_state($rows, 11, 'لا توجد سجلات حتى الآن. استخدم زر «إضافة مريض» أعلى الصفحة للبدء.'); ?><?php foreach($rows as $r): ?><tr><td><?= (int)$r['id'] ?></td><td><?= e($r["patient_number"]) ?></td><td><?= e($r["full_name"]) ?></td><td><?= e(display_label((string)$r['gender'])) ?></td><td><?= e($r["birth_date"]) ?></td><td><?= e($r["phone"]) ?></td><td><?= e($r["address"]) ?></td><td><?= e($r["blood_type"]) ?></td><td><?= e($r["emergency_contact"]) ?></td><td><?= e($r['created_at'] ?? $r['appointment_date'] ?? $r['record_date'] ?? '') ?></td><td><div class="row-actions"><a class="btn small patient-action" href="<?= BASE_URL ?>/patients/edit.php?id=<?= (int)$r['id'] ?>" aria-label="تعديل ملف <?= e($r['full_name']) ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="m15 5 4 4M4 20l4-1L20 7a2.8 2.8 0 0 0-4-4L4 15z"/></svg><span>تعديل</span></a><?php if (($_SESSION['role'] ?? '')==='admin'): ?><a class="btn small danger-outline patient-action" href="<?= BASE_URL ?>/patients/delete.php?id=<?= (int)$r['id'] ?>" aria-label="حذف ملف <?= e($r['full_name']) ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M3 6h18M9 6V3h6v3M6 6l1 15h10l1-15M10 10v7M14 10v7"/></svg><span>حذف</span></a><?php endif; ?></div></td></tr><?php endforeach; ?>
</tbody></table></div><?php render_table_pagination($patients_table); ?></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
