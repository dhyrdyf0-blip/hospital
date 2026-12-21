<?php
require_once __DIR__.'/../includes/functions.php';
require_login();
$error = '';
$statement = $pdo->prepare('SELECT password,must_change_password FROM `users` WHERE archived_at IS NULL AND (id=?)');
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
            $pdo->beginTransaction();
            $statement = $pdo->prepare('UPDATE users SET password=?,must_change_password=0 WHERE id=? AND password=? AND archived_at IS NULL');
            $statement->execute([password_hash($password,PASSWORD_DEFAULT),$_SESSION['user_id'],$account['password']]);
            if ($statement->rowCount() !== 1) throw new RuntimeException('Concurrent password change.');
            audit_mutation($pdo, 'update', 'users', (int)$_SESSION['user_id']);
            $pdo->commit();
            reset_authentication();
            flash('تم تغيير كلمة المرور بنجاح. سجّل الدخول بكلمة المرور الجديدة.');
            redirect('auth/login.php');
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = operation_error($exception, 'تعذر تغيير كلمة المرور. أعد المحاولة.');
        }
    }
}
$page_title='تغيير كلمة المرور';
// A restricted standalone page prevents navigation before the initial password is changed.
?>
<!doctype html>
<html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= e($page_title) ?> — <?= e(APP_NAME) ?></title><meta name="theme-color" content="#153b46">
<link rel="icon" type="image/svg+xml" href="<?= e(BASE_URL) ?>/assets/brand/shifa-mark.svg">
<link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/style.css?v=<?= filemtime(__DIR__.'/../assets/css/style.css') ?>"></head>
<body class="login-bg"><main class="login-shell password-shell">
<section class="login-intro" aria-label="<?= e(APP_NAME) ?>">
<div class="brand"><img class="brand-mark" src="<?= e(BASE_URL) ?>/assets/brand/shifa-mark.svg" alt="" width="44" height="44"><span class="brand-copy"><strong><?= e(APP_NAME) ?></strong><small><?= e(APP_TAGLINE) ?></small></span></div>
<div><span class="password-symbol" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="5" y="10" width="14" height="11" rx="3"/><path d="M8 10V7a4 4 0 0 1 8 0v3M12 14v3"/></svg></span><h2>حماية حسابك، بداية آمنة.</h2><p>كلمة مرور خاصة بك تحافظ على أمان حسابك وخصوصية العمل.</p></div>
<div class="login-intro-note">وضوح في الإدارة. اهتمام بالتفاصيل.</div>
</section>
<form method="post" class="login-card password-card" aria-labelledby="password-title">
<span class="password-context"><?= (int)$account['must_change_password'] ? 'إعداد الحساب · الخطوة الأولى' : 'إعدادات الحساب · الأمان' ?></span>
<h1 id="password-title">تغيير كلمة المرور</h1>
<p><?= (int)$account['must_change_password'] ? 'لحماية حسابك، غيّر كلمة المرور الأولية للمتابعة إلى النظام.' : 'حدّث كلمة المرور الخاصة بك للحفاظ على أمان حسابك.' ?></p>
<?php if ($error): ?><div class="alert danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
<label for="current_password">كلمة المرور الحالية</label><input id="current_password" name="current_password" type="password" autocomplete="current-password" required maxlength="72">
<label for="password">كلمة المرور الجديدة</label><input id="password" name="password" type="password" autocomplete="new-password" required minlength="12" maxlength="72" aria-describedby="password-requirements">
<div class="password-requirements" id="password-requirements"><strong>اختر كلمة مرور قوية</strong><ul><li>12 حرفًا على الأقل.</li><li>حرف كبير وصغير ورقم ورمز.</li></ul></div>
<label for="password_confirmation">تأكيد كلمة المرور الجديدة</label><input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required minlength="12" maxlength="72">
<div class="password-actions"><button class="btn primary full">حفظ كلمة المرور</button>
<?php if (!(int)$account['must_change_password']): ?><a class="btn" href="<?= e(BASE_URL) ?>/dashboard/index.php">إلغاء والعودة</a><?php endif; ?>
<a class="password-signout" href="<?= e(BASE_URL) ?>/auth/logout.php">تسجيل الخروج</a></div>
<span class="field-hint password-session-note">بعد الحفظ، سجّل الدخول مجددًا بكلمة المرور الجديدة.</span>
</form></main><script src="<?= e(BASE_URL) ?>/assets/js/main.js?v=<?= filemtime(__DIR__.'/../assets/js/main.js') ?>"></script></body></html>
