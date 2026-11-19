<?php
require_once __DIR__.'/../includes/functions.php';
require_role(['admin']);
$id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
$statement = $pdo->prepare('SELECT id,patient_number,full_name FROM patients WHERE id=?');
$statement->execute([$id ?: 0]);
$patient = $statement->fetch();
if (!$patient) render_error(404, 'ملف المريض غير موجود', 'تحقق من الملف ثم عد إلى قائمة المرضى.');
$error = '';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    try {
        // Foreign keys prevent deleting any patient with clinical or financial records.
        $statement = $pdo->prepare('DELETE FROM patients WHERE id=?');
        $statement->execute([$patient['id']]);
        if ($statement->rowCount() !== 1) render_error(404, 'ملف المريض غير موجود', 'قد يكون الملف حُذف بالفعل.');
        flash('تم حذف ملف المريض بنجاح.');
        redirect('patients/index.php');
    } catch (PDOException $exception) {
        $error = operation_error($exception, 'تعذر حذف ملف المريض. إذا كان مرتبطًا بمواعيد أو فواتير أو سجلات أخرى فلا يمكن حذفه.');
    }
}
$page_title = 'حذف ملف المريض';
require __DIR__.'/../includes/header.php';
?>
<div class="form-page">
<?php render_page_heading('حذف ملف المريض', 'راجع بيانات الملف قبل تأكيد الحذف.', 'patients', ['label'=>'العودة إلى المرضى','path'=>'patients/index.php','secondary'=>true]); ?>
<div class="panel"><h2>تأكيد حذف ملف المريض</h2>
<?php if ($error): ?><div class="alert danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<dl class="record-summary"><div><dt>رقم الملف</dt><dd><?= e($patient['patient_number']) ?></dd></div><div><dt>اسم المريض</dt><dd><?= e($patient['full_name']) ?></dd></div></dl>
<p class="alert danger">سيُحذف هذا الملف نهائيًا ولا يمكن التراجع عن الحذف. الملفات المرتبطة بسجلات أخرى لا يمكن حذفها.</p>
<form method="post" class="form-grid"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><div class="form-actions"><button class="btn danger">تأكيد الحذف</button><a class="btn" href="<?= BASE_URL ?>/patients/index.php">إلغاء والعودة</a></div></form>
</div></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
