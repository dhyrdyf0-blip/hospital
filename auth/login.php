<?php
require_once __DIR__.'/../includes/functions.php';
if (logged_in()) redirect('dashboard/index.php');
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    $username=trim($_POST['username'] ?? '');
    $password=$_POST['password'] ?? '';
    $stmt=$pdo->prepare('SELECT id,full_name,username,password,role,is_active FROM users WHERE username=? LIMIT 1');
    $stmt->execute([$username]); $user=$stmt->fetch();
    if ($user && (int)$user['is_active']===1 && password_verify($password,$user['password'])) {
        session_regenerate_id(true);
        $_SESSION['user_id']=$user['id']; $_SESSION['name']=$user['full_name']; $_SESSION['role']=$user['role'];
        redirect('dashboard/index.php');
    }
    $error='اسم المستخدم أو كلمة المرور غير صحيحة.';
}
?>
<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>تسجيل الدخول — مستشفى الشفاء</title><meta name="theme-color" content="#153b46"><link rel="icon" type="image/svg+xml" href="../assets/brand/shifa-mark.svg"><link rel="stylesheet" href="../assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css') ?>"></head>
<body class="login-bg"><main class="login-shell"><section class="login-intro" aria-label="مستشفى الشفاء">
<div class="brand"><img class="brand-mark" src="../assets/brand/shifa-mark.svg" alt="" width="44" height="44"><span class="brand-copy"><strong>مستشفى الشفاء</strong><small>نظام إدارة المستشفى</small></span></div>
<div><h2>كل تفاصيل الرعاية، في مكان واحد.</h2><p>مساحة موحدة لإدارة المرضى والمواعيد وعمليات المستشفى.</p></div>
<div class="login-intro-note">وضوح في الإدارة. اهتمام بالتفاصيل.</div></section>
<form class="login-card" method="post"><h1>مرحبًا بعودتك</h1><p>أدخل بيانات حسابك للوصول إلى مساحة العمل.</p>
<?php show_flash(); ?>
<?php if($error): ?><div class="alert danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
<label for="username">اسم المستخدم</label><input id="username" name="username" autocomplete="username" required autofocus>
<label for="password">كلمة المرور</label><input id="password" type="password" name="password" autocomplete="current-password" required>
<button class="btn primary full">دخول إلى النظام</button><small>للتجربة بعد التثبيت: admin / Admin@12345</small></form></main></body></html>
