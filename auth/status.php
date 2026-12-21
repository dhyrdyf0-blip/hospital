<?php
require_once __DIR__.'/../includes/functions.php';
require_role(['admin']);
$id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
$statement = $pdo->prepare('SELECT id,full_name,username,role,is_active FROM `users` WHERE archived_at IS NULL AND (id=?)');
$statement->execute([$id ?: 0]);
$user = $statement->fetch();
if (!$user) render_error(404, 'المستخدم غير موجود', 'تحقق من الحساب ثم عد إلى قائمة المستخدمين.');
if ((int)$user['id']===(int)$_SESSION['user_id']) render_error(409, 'لا يمكن تعطيل الحساب الحالي', 'استخدم إجراء التعديل لتحديث بيانات حسابك الحالي.');
$error = '';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    $active = isset($_POST['is_active']) && is_string($_POST['is_active']) ? $_POST['is_active'] : '';
    if (!in_array($active, ['0','1'], true)) $error = 'حالة الحساب غير صحيحة.';
    else {
        try {
            $pdo->beginTransaction();
            $pdo->prepare('UPDATE users SET is_active=? WHERE id=? AND archived_at IS NULL')->execute([(int)$active,(int)$user['id']]);
            audit_mutation($pdo, 'update', 'users', (int)$user['id']);
            $pdo->commit();
            flash($active==='1' ? 'تم تفعيل حساب المستخدم.' : 'تم تعطيل حساب المستخدم ومنع دخوله.');
            redirect('auth/users.php');
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = operation_error($exception, 'تعذر تغيير حالة الحساب.');
        }
    }
}
$next_active = (int)$user['is_active']===1 ? 0 : 1;
$page_title = $next_active ? 'تفعيل المستخدم' : 'تعطيل المستخدم';
require __DIR__.'/../includes/header.php';
?>
<div class="form-page">
<?php render_page_heading($page_title, 'راجع بيانات الحساب قبل تأكيد تغيير حالته.', 'auth', ['label'=>'العودة إلى المستخدمين','path'=>'auth/users.php','secondary'=>true]); ?>
<div class="panel"><h2>بيانات المستخدم</h2>
<?php if ($error): ?><div class="alert danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<dl class="record-summary"><div><dt>الاسم</dt><dd><?= e($user['full_name']) ?></dd></div><div><dt>اسم المستخدم</dt><dd><?= e($user['username']) ?></dd></div><div><dt>الصلاحية</dt><dd><?= e(display_label($user['role'])) ?></dd></div><div><dt>الحالة الحالية</dt><dd><?= status_badge($user['is_active'] ? 'active' : 'inactive') ?></dd></div></dl>
<p class="muted"><?= $next_active ? 'سيتمكن المستخدم من تسجيل الدخول مجددًا.' : 'لن يتمكن المستخدم من تسجيل الدخول أو متابعة استخدام جلسته الحالية بعد التعطيل. تبقى سجلاته محفوظة.' ?></p>
<form method="post" class="form-grid"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="is_active" value="<?= $next_active ?>"><div class="form-actions"><button class="btn <?= $next_active ? 'primary' : 'danger' ?>"><?= $next_active ? 'تأكيد التفعيل' : 'تأكيد التعطيل' ?></button><a class="btn" href="<?= BASE_URL ?>/auth/users.php">إلغاء والعودة</a></div></form></div></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
