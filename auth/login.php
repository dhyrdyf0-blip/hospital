<?php
require_once __DIR__.'/../includes/functions.php';
if (logged_in()) { require_login(); redirect('dashboard/index.php'); }
header('Cache-Control: no-store');
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    $username = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    if (strlen($username)>320 || strlen($password)>4096 || str_contains($password, "\0")) {
        http_response_code(400);
        $error = 'بيانات تسجيل الدخول غير صالحة.';
    } else {
        $result = authenticate_user($pdo, $username, $password);
        if ($result['retry_after'] > 0) {
            http_response_code(429);
            header('Retry-After: '.$result['retry_after']);
            $error = 'محاولات دخول كثيرة. انتظر حتى 15 دقيقة ثم حاول مجددًا.';
        } elseif ($user = $result['account']) {
            reset_authentication();
            $_SESSION['user_id'] = $user['id'];
            $_SESSION['name'] = $user['full_name'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['security_epoch'] = security_epoch($pdo);
            $_SESSION['credential_version'] = hash('sha256', $user['password']);
            $_SESSION['last_activity'] = $_SESSION['rotated_at'] = time();
            redirect((int)$user['must_change_password'] ? 'auth/change-password.php' : 'dashboard/index.php');
        } else $error='اسم المستخدم أو كلمة المرور غير صحيحة.';
    }
}
?>
<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>تسجيل الدخول — <?= e(APP_NAME) ?></title><meta name="theme-color" content="#153b46"><link rel="icon" type="image/svg+xml" href="../assets/brand/shifa-mark.svg"><link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css') ?>"></head>
<body class="login-bg"><main class="login-shell"><section class="login-intro" aria-label="<?= e(APP_NAME) ?>">
<div class="brand"><img class="brand-mark" src="../assets/brand/shifa-mark.svg" alt="" width="44" height="44"><span class="brand-copy"><strong><?= e(APP_NAME) ?></strong><small><?= e(APP_TAGLINE) ?></small></span></div>
<div><h2>كل تفاصيل الرعاية، في مكان واحد.</h2><p>مساحة موحدة لإدارة المرضى والمواعيد وعمليات الرعاية.</p></div>
<div class="login-intro-note">وضوح في الإدارة. اهتمام بالتفاصيل.</div></section>
<form class="login-card" method="post"><h1>مرحبًا بعودتك</h1><p>أدخل بيانات حسابك للوصول إلى مساحة العمل.</p>
<?php show_flash(); ?>
<?php if($error): ?><div class="alert danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
<label for="username">اسم المستخدم</label><input id="username" name="username" autocomplete="username" required autofocus>
<label for="password">كلمة المرور</label><input id="password" type="password" name="password" autocomplete="current-password" required>
<button class="btn primary full">دخول إلى النظام</button></form></main></body></html>
