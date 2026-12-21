<?php
require_once __DIR__.'/../includes/functions.php';
require_role(['admin']);
$id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
$statement = $pdo->prepare('SELECT id,full_name,username,role,is_active FROM `users` WHERE archived_at IS NULL AND (id=?)');
$statement->execute([$id ?: 0]);
$user = $statement->fetch();
if (!$user) render_error(404, 'المستخدم غير موجود', 'تحقق من الحساب ثم عد إلى قائمة المستخدمين.');
$roles = ['admin'=>'مدير النظام','doctor'=>'طبيب','reception'=>'استقبال','pharmacist'=>'صيدلي','accountant'=>'محاسب','lab'=>'مختبر'];
$error = '';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    $input = fn(string $key): string => isset($_POST[$key]) && is_string($_POST[$key]) ? $_POST[$key] : '';
    $user['full_name'] = trim($input('full_name'));
    $user['username'] = trim($input('username'));
    $user['role'] = $input('role');
    $active = $input('is_active');
    $password = $input('password');
    if (!preg_match('/^.{1,150}$/us', $user['full_name']) || !preg_match('/^.{1,80}$/us', $user['username']) || !isset($roles[$user['role']]) || !in_array($active,['0','1'],true)) {
        $error = 'تحقق من الاسم واسم المستخدم والصلاحية وحالة الحساب.';
    } elseif ($password !== '' && ($policy = password_policy_error($password))) {
        $error = $policy;
    } elseif ($password !== '' && $password !== $input('password_confirmation')) {
        $error = 'تأكيد كلمة المرور غير مطابق.';
    } elseif ((int)$user['id']===(int)$_SESSION['user_id'] && ($active!=='1' || $user['role']!=='admin')) {
        $error = 'لا يمكنك تعطيل حسابك الحالي أو إزالة صلاحية الإدارة منه.';
    } else {
        try {
            $values = [$user['full_name'],$user['username'],$user['role'],(int)$active];
            $sql = 'UPDATE users SET full_name=?,username=?,role=?,is_active=?';
            if ($password !== '') { $sql .= ',password=?,must_change_password=0'; $values[] = password_hash($password,PASSWORD_DEFAULT); }
            $values[] = (int)$user['id'];
            $pdo->beginTransaction();
            $pdo->prepare($sql.' WHERE id=? AND archived_at IS NULL')->execute($values);
            audit_mutation($pdo, 'update', 'users', (int)$user['id']);
            $pdo->commit();
            if ($password !== '' && (int)$user['id']===(int)$_SESSION['user_id']) {
                reset_authentication();
                flash('تم تغيير كلمة المرور. سجّل الدخول مجددًا.');
                redirect('auth/login.php');
            }
            flash('تم تحديث بيانات المستخدم'.($password !== '' ? ' وكلمة المرور' : '').' بنجاح.');
            redirect('auth/users.php');
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $operation_exception = $exception;
            $error = operation_error($operation_exception, 'تعذر حفظ البيانات. قد يكون اسم المستخدم مستخدمًا لحساب آخر.');
        }
    }
    $user['is_active'] = $active==='1' ? 1 : 0;
}
$page_title='تعديل المستخدم';
require __DIR__.'/../includes/header.php';
?>
<div class="form-page">
<?php render_page_heading('تعديل المستخدم', 'تحديث بيانات الحساب وصلاحيته أو تعيين كلمة مرور جديدة.', 'auth', ['label'=>'العودة إلى المستخدمين','path'=>'auth/users.php','secondary'=>true]); ?>
<div class="panel"><h2>بيانات الحساب</h2>
<?php if ($error): ?><div class="alert danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<form method="post" class="form-grid"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
<label>الاسم الكامل<input name="full_name" maxlength="150" value="<?= e($user['full_name']) ?>" required></label>
<label>اسم المستخدم<input name="username" maxlength="80" autocomplete="off" value="<?= e($user['username']) ?>" required></label>
<label>الصلاحية<select name="role"><?php foreach($roles as $role=>$label): ?><option value="<?= e($role) ?>"<?= $user['role']===$role ? ' selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?></select></label>
<label>حالة الحساب<select name="is_active"><option value="1"<?= (int)$user['is_active']===1 ? ' selected' : '' ?>>فعال</option><option value="0"<?= (int)$user['is_active']===0 ? ' selected' : '' ?>>موقوف</option></select></label>
<label>كلمة مرور جديدة<input type="password" name="password" minlength="12" maxlength="72" autocomplete="new-password"><span class="field-hint">اتركها فارغة للإبقاء على كلمة المرور الحالية.</span></label>
<label>تأكيد كلمة المرور الجديدة<input type="password" name="password_confirmation" minlength="12" maxlength="72" autocomplete="new-password"></label>
<?php if ((int)$user['id']===(int)$_SESSION['user_id']): ?><p class="muted wide">هذا حسابك الحالي. يمكنك تعديل بياناته وكلمة مروره، مع إبقائه فعالًا بصلاحية الإدارة.</p><?php endif; ?>
<div class="form-actions"><button class="btn primary">حفظ التعديلات</button><a class="btn" href="<?= BASE_URL ?>/auth/users.php">إلغاء والعودة</a></div></form></div></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
