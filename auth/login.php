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
<!doctype html><html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>تسجيل الدخول</title><link rel="stylesheet" href="../assets/css/style.css"></head>
<body class="login-bg"><form class="login-card" method="post"><div class="logo">✚</div><h1>مستشفى الشفاء</h1><p>نظام الإدارة الذكي</p>
<?php if($error): ?><div class="alert danger"><?= e($error) ?></div><?php endif; ?>
<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
<label>اسم المستخدم</label><input name="username" autocomplete="username" required autofocus>
<label>كلمة المرور</label><input type="password" name="password" autocomplete="current-password" required>
<button class="btn primary full">دخول إلى النظام</button><small>للتجربة بعد التثبيت: admin / Admin@12345</small></form></body></html>
