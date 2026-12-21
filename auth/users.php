<?php
require_once __DIR__.'/../includes/functions.php'; require_role(['admin']);
if ($_SERVER['REQUEST_METHOD']==='POST') handle_record_creation('auth');
$page_title='إدارة المستخدمين'; require __DIR__.'/../includes/header.php';
$users_table=paginate_table($pdo, 'SELECT id,full_name,username,role,is_active,created_at FROM `users` WHERE archived_at IS NULL', ['full_name'=>'الاسم','username'=>'اسم المستخدم','role'=>'الصلاحية','is_active'=>'الحالة','__actions'=>'الإجراءات'], 'users', 'المستخدمين', ['id'=>'desc']);
$users=$users_table['rows'];
?>
<?php render_page_heading('إدارة المستخدمين', 'حسابات فريق العمل وصلاحيات الوصول إلى النظام.', 'auth', ['label'=>'إضافة مستخدم', 'path'=>'auth/create.php']); ?>

<div class="panel"><h2 class="section-heading"><span>المستخدمون الحاليون</span><span class="section-count"><?= $users_table['filtered'] ?> سجل</span></h2><?php render_table_controls($users_table); ?><div class="table-wrap" id="<?= e($users_table['id']) ?>" role="region" tabindex="0" aria-label="المستخدمون الحاليون"><table><?php render_table_header($users_table); ?><tbody><?php table_empty_state($users, 5, 'لا توجد سجلات حتى الآن. استخدم زر «إضافة مستخدم» أعلى الصفحة للبدء.'); ?><?php foreach($users as $u): ?><tr><td><?= e($u['full_name']) ?></td><td><?= e($u['username']) ?></td><td><?= e(display_label((string)$u['role'])) ?></td><td><?= status_badge($u['is_active'] ? 'active' : 'inactive') ?></td><td><div class="row-actions"><a class="btn small" href="<?= BASE_URL ?>/auth/edit.php?id=<?= (int)$u['id'] ?>">تعديل المستخدم</a><?php render_record_delete_link('auth', (int)$u['id']); ?><?php if((int)$u['id']!==(int)$_SESSION['user_id']): ?><a class="btn small<?= $u['is_active'] ? ' danger-outline' : '' ?>" href="<?= BASE_URL ?>/auth/status.php?id=<?= (int)$u['id'] ?>"><?= $u['is_active'] ? 'تعطيل المستخدم' : 'تفعيل المستخدم' ?></a><?php else: ?><span class="muted">حسابك الحالي</span><?php endif; ?></div></td></tr><?php endforeach; ?></tbody></table></div><?php render_table_pagination($users_table); ?></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
