<?php
require_once __DIR__.'/../includes/functions.php';
require_login();
$error = '';
$statement = $pdo->prepare('SELECT password,must_change_password FROM users WHERE id=?');
$statement->execute([$_SESSION['user_id']]);
$account = $statement->fetch();
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    $input = static fn($key)=>is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
    $current = $input('current_password');
    $password = $input('password');
    if (strlen($current)>4096 || str_contains($current, "\0") || !password_verify($current, $account['password'])) {
        $error = 'كلمة المرور الحالية غير صحيحة.';
    } elseif ($policy = password_policy_error($password)) {
        $error = $policy;
    } elseif ($password !== $input('password_confirmation')) {
        $error = 'تأكيد كلمة المرور غير مطابق.';
    } elseif (password_verify($password, $account['password'])) {
        $error = 'اختر كلمة مرور مختلفة عن الحالية.';
    } else {
        try {
            // Compare the hash too: do not overwrite a concurrent administrator reset.
            $statement = $pdo->prepare('UPDATE users SET password=?,must_change_password=0 WHERE id=? AND password=?');
            $statement->execute([password_hash($password,PASSWORD_DEFAULT),$_SESSION['user_id'],$account['password']]);
            if ($statement->rowCount() !== 1) throw new RuntimeException('Concurrent password change.');
            reset_authentication();
            flash('تم تغيير كلمة المرور بنجاح. سجّل الدخول بكلمة المرور الجديدة.');
            redirect('auth/login.php');
        } catch (Throwable $exception) {
            $error = operation_error($exception, 'تعذر تغيير كلمة المرور. أعد المحاولة.');
        }
    }
}
$page_title='تغيير كلمة المرور';
// A restricted standalone page prevents navigation before the initial password is changed.
?>
<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?= e($page_title) ?> — <?= e(APP_NAME) ?></title><link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/style.css"></head>
<body class="login-bg"><main class="login-shell"><form method="post" class="login-card">
<h1>تغيير كلمة المرور</h1>
<p><?= (int)$account['must_change_password'] ? 'يجب تغيير كلمة المرور الأولية قبل استخدام النظام.' : 'اختر كلمة مرور قوية لحماية حسابك.' ?></p>
<?php if ($error): ?><div class="alert danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
<label for="current_password">كلمة المرور الحالية</label><input id="current_password" name="current_password" type="password" autocomplete="current-password" required maxlength="72">
<label for="password">كلمة المرور الجديدة</label><input id="password" name="password" type="password" autocomplete="new-password" required minlength="12" maxlength="72">
<p>12 حرفًا على الأقل، تشمل حرفًا كبيرًا وصغيرًا ورقمًا ورمزًا.</p>
<label for="password_confirmation">تأكيد كلمة المرور</label><input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required minlength="12" maxlength="72">
<button class="btn primary">حفظ كلمة المرور</button><a href="<?= e(BASE_URL) ?>/auth/logout.php">تسجيل الخروج</a>
</form></main></body></html>
