<?php
require_once __DIR__.'/../includes/functions.php'; require_role(['admin']);
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    $name=trim($_POST['full_name']??''); $username=trim($_POST['username']??''); $pass=$_POST['password']??''; $role=$_POST['role']??'reception';
    $roles=['admin','doctor','reception','pharmacist','accountant','lab'];
    if ($name && $username && strlen($pass)>=10 && in_array($role,$roles,true)) {
        try {
            $s=$pdo->prepare('INSERT INTO users(full_name,username,password,role) VALUES(?,?,?,?)');
            $s->execute([$name,$username,password_hash($pass,PASSWORD_DEFAULT),$role]); flash('تم إنشاء المستخدم بنجاح.');
        } catch(PDOException $e) { flash('تعذر إنشاء المستخدم. قد يكون اسم المستخدم مستخدماً.','danger'); }
    } else flash('تحققي من البيانات، وكلمة المرور يجب أن تكون 10 أحرف على الأقل.','danger');
    redirect('auth/users.php');
}
$page_title='إدارة المستخدمين'; require __DIR__.'/../includes/header.php';
$users=$pdo->query('SELECT id,full_name,username,role,is_active,created_at FROM users ORDER BY id DESC')->fetchAll();
?>
<?php render_page_heading('إدارة المستخدمين', 'حسابات فريق العمل وصلاحيات الوصول إلى النظام.', 'auth'); ?>
<div class="panel"><h2>إضافة مستخدم</h2><form method="post" class="form-grid">
<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
<label>الاسم الكامل<input name="full_name" required></label><label>اسم المستخدم<input name="username" required></label>
<label>كلمة المرور (10 أحرف على الأقل)<input type="password" name="password" minlength="10" required></label>
<label>الصلاحية<select name="role"><?php foreach(['admin'=>'مدير','doctor'=>'طبيب','reception'=>'استقبال','pharmacist'=>'صيدلي','accountant'=>'محاسب','lab'=>'مختبر'] as $k=>$v): ?><option value="<?= e($k) ?>"><?= e($v) ?></option><?php endforeach; ?></select></label>
<div class="form-actions"><button class="btn primary">حفظ المستخدم</button></div></form></div>
<div class="panel"><h2 class="section-heading"><span>المستخدمون الحاليون</span><span class="section-count"><?= count($users) ?> سجل</span></h2><div class="table-wrap" role="region" tabindex="0" aria-label="المستخدمون الحاليون"><table><tr><th>الاسم</th><th>اسم المستخدم</th><th>الصلاحية</th><th>الحالة</th></tr><?php table_empty_state($users, 4, 'لا توجد سجلات حتى الآن. يمكنك إضافة سجل من النموذج أعلاه.'); ?><?php foreach($users as $u): ?><tr><td><?= e($u['full_name']) ?></td><td><?= e($u['username']) ?></td><td><?= e(display_label((string)$u['role'])) ?></td><td><?= status_badge($u['is_active'] ? 'active' : 'inactive') ?></td></tr><?php endforeach; ?></table></div></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
