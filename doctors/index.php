<?php
require_once __DIR__.'/../includes/functions.php'; require_role(['admin','reception']);
if ($_SERVER['REQUEST_METHOD']==='POST') {
 verify_csrf();
 $vals=[];
 $vals[] = trim((string)($_POST['department_id'] ?? ''));
 $vals[] = trim((string)($_POST['full_name'] ?? ''));
 $vals[] = trim((string)($_POST['specialization'] ?? ''));
 $vals[] = trim((string)($_POST['phone'] ?? ''));
 $vals[] = trim((string)($_POST['email'] ?? ''));
 $vals[] = trim((string)($_POST['consultation_fee'] ?? ''));
 try {
  $stmt=$pdo->prepare("INSERT INTO doctors (department_id,full_name,specialization,phone,email,consultation_fee) VALUES (?,?,?,?,?,?)");
  $stmt->execute($vals); flash('تمت إضافة السجل بنجاح.');
 } catch(PDOException $e) { $operation_exception = $e;  flash(operation_error($operation_exception, 'تعذر حفظ السجل. راجعي البيانات المدخلة.'),'danger'); }
 redirect('doctors/index.php');
}
$page_title='إدارة الأطباء'; require __DIR__.'/../includes/header.php';
$doctors_table=paginate_table($pdo, "SELECT * FROM doctors", ['id'=>'#','department_id'=>'رقم القسم','full_name'=>'اسم الطبيب','specialization'=>'التخصص','phone'=>'الهاتف','email'=>'البريد الإلكتروني','consultation_fee'=>'رسوم المعاينة','__actions'=>'الإجراءات'], 'doctors', 'الفريق الطبي', ['id'=>'desc']);
$rows=$doctors_table['rows'];
?>
<?php render_page_heading('إدارة الأطباء', 'بيانات الفريق الطبي وتخصصاته ورسوم المعاينة.', 'doctors', ['label'=>'إضافة طبيب', 'path'=>'doctors/create.php']); ?>

<div class="panel"><h2 class="section-heading"><span>الفريق الطبي</span><span class="section-count"><?= $doctors_table['filtered'] ?> سجل</span></h2><?php render_table_controls($doctors_table); ?><div class="table-wrap" id="<?= e($doctors_table['id']) ?>" role="region" tabindex="0" aria-label="الفريق الطبي"><table><?php render_table_header($doctors_table); ?><tbody><?php table_empty_state($rows, 8, 'لا توجد سجلات حتى الآن. استخدم زر «إضافة طبيب» أعلى الصفحة للبدء.'); ?><?php foreach($rows as $r): ?><tr><td><?= (int)$r['id'] ?></td><td><?= e($r["department_id"]) ?></td><td><?= e($r["full_name"]) ?></td><td><?= e($r["specialization"]) ?></td><td><?= e($r["phone"]) ?></td><td><?= e($r["email"]) ?></td><td><?= money($r['consultation_fee']) ?></td><td><?php render_record_edit_link('doctors', (int)$r['id']); ?></td></tr><?php endforeach; ?>
</tbody></table></div><?php render_table_pagination($doctors_table); ?></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
