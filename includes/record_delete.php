<?php
require_once __DIR__.'/functions.php';
require_role(['admin']);
// Routes choose from this fixed map; requests cannot supply table or column names.
$definitions = [
    'departments'=>['departments','حذف القسم',['name'=>'اسم القسم']],
    'doctors'=>['doctors','حذف الطبيب',['full_name'=>'اسم الطبيب','specialization'=>'التخصص']],
    'appointments'=>['appointments','حذف الموعد',['appointment_date'=>'تاريخ الموعد','appointment_time'=>'وقت الموعد']],
    'medical_records'=>['medical_records','حذف السجل الطبي',['record_date'=>'تاريخ السجل']],
    'laboratory'=>['lab_requests','حذف طلب الفحص',['request_date'=>'تاريخ الطلب']],
    'pharmacy'=>['medicines','حذف الدواء',['name'=>'اسم الدواء','quantity'=>'الكمية']],
    'admissions'=>['admissions','حذف سجل التنويم',['admission_date'=>'تاريخ الدخول']],
    'billing'=>['invoices','حذف الفاتورة',['total_amount'=>'الإجمالي','paid_amount'=>'المبلغ المدفوع']],
    'auth'=>['users','حذف المستخدم',['full_name'=>'الاسم','username'=>'اسم المستخدم']],
];
if (!isset($delete_module, $definitions[$delete_module])) show_error_page(404);
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET','POST'], true)) {
    header('Allow: GET, POST');
    show_error_page(405);
}
[$table,$page_title,$summary] = $definitions[$delete_module];
$return_path = $delete_module.'/'.($delete_module==='auth' ? 'users.php' : 'index.php');
$id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
$statement = $pdo->prepare("SELECT * FROM $table WHERE id=?");
$statement->execute([$id ?: 0]);
$record = $statement->fetch();
if (!$record) render_error(404, 'السجل غير موجود', 'تحقق من السجل ثم عد إلى القائمة.');
if ($delete_module==='auth' && (int)$id===(int)$_SESSION['user_id']) render_error(409, 'لا يمكن حذف حسابك الحالي', 'يمكنك تحديث حسابك من صفحة التعديل.');
$error = '';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    try {
        $pdo->beginTransaction();
        if ($delete_module==='auth') {
            // Serialize administrator deletions and recheck the acting account under the lock.
            $administrators = $pdo->query("SELECT id FROM users WHERE role='admin' AND is_active=1 ORDER BY id FOR UPDATE")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array((int)$_SESSION['user_id'], array_map('intval', $administrators), true)) throw new DomainException('صلاحية حسابك تغيرت. سجّل الدخول مجددًا.');
            if (count($administrators)<=1 && in_array((int)$id, array_map('intval', $administrators), true)) throw new DomainException('لا يمكن حذف آخر مدير فعال للنظام.');
        }
        $statement = $pdo->prepare("SELECT * FROM $table WHERE id=? FOR UPDATE");
        $statement->execute([$id]);
        $current = $statement->fetch();
        if (!$current) throw new DomainException('السجل لم يعد موجودًا. عد إلى القائمة.');
        if ($delete_module==='billing') {
            $statement = $pdo->prepare('SELECT id FROM payments WHERE invoice_id=? LIMIT 1');
            $statement->execute([$id]);
            if ((float)$current['paid_amount']>0 || $statement->fetchColumn()) throw new DomainException('لا يمكن حذف فاتورة لها مدفوعات. تبقى الفاتورة والدفعات محفوظة.');
        }
        if ($delete_module==='auth') {
            $statement = $pdo->prepare('SELECT id FROM doctors WHERE user_id=? LIMIT 1');
            $statement->execute([$id]);
            if ($statement->fetchColumn()) throw new DomainException('الحساب مرتبط بملف طبيب ولا يمكن حذفه. يمكنك تعطيل الحساب بدلًا من الحذف.');
        }
        if ($delete_module==='admissions') {
            $statement = $pdo->prepare('SELECT status FROM rooms WHERE id=? FOR UPDATE');
            $statement->execute([$current['room_id']]);
            $roomStatus = $statement->fetchColumn();
        }
        // Existing foreign keys reject deletion of referenced departments and doctors.
        $statement = $pdo->prepare("DELETE FROM $table WHERE id=?");
        $statement->execute([$id]);
        if ($delete_module==='admissions' && $current['status']==='admitted' && $roomStatus==='occupied') {
            $statement = $pdo->prepare("SELECT COUNT(*) FROM admissions WHERE room_id=? AND status='admitted'");
            $statement->execute([$current['room_id']]);
            if ((int)$statement->fetchColumn()===0) $pdo->prepare("UPDATE rooms SET status='available' WHERE id=?")->execute([$current['room_id']]);
        }
        $pdo->commit();
        flash('تم حذف السجل بنجاح.');
        redirect($return_path);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $error = $exception instanceof DomainException ? $exception->getMessage() : operation_error($exception, 'تعذر حذف السجل. السجلات المرتبطة ببيانات أخرى لا يمكن حذفها.');
    }
}
require __DIR__.'/header.php';
?>
<div class="form-page">
<?php render_page_heading($page_title, 'راجع السجل قبل تأكيد الحذف.', $delete_module, ['label'=>'العودة إلى القائمة','path'=>$return_path,'secondary'=>true]); ?>
<div class="panel"><h2>تأكيد الحذف</h2>
<?php if ($error): ?><div class="alert danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<dl class="record-summary"><div><dt>رقم السجل</dt><dd><?= (int)$id ?></dd></div>
<?php foreach ($summary as $field=>$label): ?><div><dt><?= e($label) ?></dt><dd><?= e($record[$field]) ?></dd></div><?php endforeach; ?></dl>
<p class="alert danger">سيُحذف هذا السجل نهائيًا ولا يمكن التراجع عن الحذف. لن تُحذف السجلات الأخرى المرتبطة به.</p>
<?php if ($delete_module==='admissions'): ?><p class="muted">عند حذف تنويم قائم، تصبح الغرفة متاحة إذا لم توجد فيها إقامة أخرى قائمة.</p><?php endif; ?>
<?php if ($delete_module==='billing'): ?><p class="muted">لا يمكن حذف فاتورة لها مدفوعات.</p><?php endif; ?>
<form method="post" class="form-grid"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><div class="form-actions"><button class="btn danger">تأكيد الحذف</button><a class="btn" href="<?= e(BASE_URL.'/'.$return_path) ?>">إلغاء والعودة</a></div></form>
</div></div>
<?php require __DIR__.'/footer.php'; ?>
