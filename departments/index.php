<?php
require_once __DIR__.'/../includes/functions.php'; require_role(['admin']);
if ($_SERVER['REQUEST_METHOD']==='POST') {
 verify_csrf();
 $vals=[];
 $vals[] = trim((string)($_POST['name'] ?? ''));
 $vals[] = trim((string)($_POST['description'] ?? ''));
 try {
  $stmt=$pdo->prepare("INSERT INTO departments (name,description) VALUES (?,?)");
  $stmt->execute($vals); flash('تمت إضافة السجل بنجاح.');
 } catch(PDOException $e) { $operation_exception = $e;  flash(operation_error($operation_exception, 'تعذر حفظ السجل. راجعي البيانات المدخلة.'),'danger'); }
 redirect('departments/index.php');
}
$page_title='إدارة الأقسام'; require __DIR__.'/../includes/header.php';
$departments_table=paginate_table($pdo, "SELECT * FROM departments", ['id'=>'#','name'=>'اسم القسم','description'=>'الوصف','created_at'=>'تاريخ الإضافة','__actions'=>'الإجراءات'], 'departments', 'الأقسام', ['id'=>'desc']);
$rows=$departments_table['rows'];
?>
<?php render_page_heading('إدارة الأقسام', 'تنظيم أقسام المستشفى وبياناتها التعريفية.', 'departments', ['label'=>'إضافة قسم', 'path'=>'departments/create.php']); ?>

<div class="panel"><h2 class="section-heading"><span>الأقسام المسجلة</span><span class="section-count"><?= $departments_table['filtered'] ?> سجل</span></h2><?php render_table_controls($departments_table); ?><div class="table-wrap" id="<?= e($departments_table['id']) ?>" role="region" tabindex="0" aria-label="الأقسام المسجلة"><table><?php render_table_header($departments_table); ?><tbody><?php table_empty_state($rows, 5, 'لا توجد سجلات حتى الآن. استخدم زر «إضافة قسم» أعلى الصفحة للبدء.'); ?><?php foreach($rows as $r): ?><tr><td><?= (int)$r['id'] ?></td><td><?= e($r["name"]) ?></td><td><?= e($r["description"]) ?></td><td><?= e($r['created_at'] ?? $r['appointment_date'] ?? $r['record_date'] ?? '') ?></td><td><?php render_record_edit_link('departments', (int)$r['id']); ?></td></tr><?php endforeach; ?>
</tbody></table></div><?php render_table_pagination($departments_table); ?></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
