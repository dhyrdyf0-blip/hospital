<?php require_once __DIR__.'/functions.php'; require_login(); $current_page = basename(dirname($_SERVER['SCRIPT_NAME'] ?? '')); ?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($page_title ?? APP_NAME) ?> - <?= e(APP_NAME) ?></title>
<meta name="theme-color" content="#153b46">
<link rel="icon" type="image/svg+xml" href="<?= BASE_URL ?>/assets/brand/shifa-mark.svg">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/vendor/tom-select/tom-select.default.min.css">
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css') ?>">
</head><body>
<header class="topbar"><div class="navigation-brand"><button class="menu-toggle" type="button" aria-controls="main-navigation" aria-expanded="false" aria-label="فتح القائمة"><span></span><span></span><span></span></button><a class="brand" href="<?= BASE_URL ?>/dashboard/index.php"><img class="brand-mark" src="<?= BASE_URL ?>/assets/brand/shifa-mark.svg" alt="" width="44" height="44"><span class="brand-copy"><strong><?= e(APP_NAME) ?></strong><small><?= e(APP_TAGLINE) ?></small></span></a></div><span class="workspace-label"><?= e($page_title ?? 'مساحة العمل') ?></span>
</header>
<div class="layout menu-closed"><aside class="sidebar" id="main-navigation" aria-label="القائمة الرئيسية" inert><div class="account-menu" aria-label="حساب المستخدم">
<div class="account-name"><svg class="account-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/></svg><span><?= e($_SESSION['name'] ?? '') ?></span></div>
<div class="account-actions"><a class="account-security" href="<?= BASE_URL ?>/auth/change-password.php"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="3"/><path d="M8 10V7a4 4 0 0 1 8 0v3M12 14v3"/></svg><span>تغيير كلمة المرور</span></a>
<a class="logout" href="<?= BASE_URL ?>/auth/logout.php"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M10 4H5v16h5M14 8l4 4-4 4M9 12h9"/></svg><span>تسجيل الخروج</span></a></div></div><nav class="sidebar-links">
<?php
$navigation=[
    'dashboard'=>['لوحة التحكم','dashboard/index.php','dashboard'],
    'clinical_staff'=>['مرضاي','clinical_staff/index.php','patients'],
    'team'=>['فريقي','team/index.php','doctors'],
    'clinical_staff_notices'=>['الإشعارات','clinical_staff/notifications.php','appointments'],
    'patients'=>['المرضى','patients/index.php','patients'],
    'doctors'=>['الطاقم الطبي','doctors/index.php','doctors'],
    'departments'=>['الأقسام','departments/index.php','departments'],
    'appointments'=>['المواعيد','appointments/index.php','appointments'],
    'medical_records'=>['السجلات الطبية','medical_records/index.php','medical_records'],
    'laboratory'=>['المختبر','laboratory/index.php','laboratory'],
    'pharmacy'=>['الصيدلية','pharmacy/index.php','pharmacy'],
    'admissions'=>['التنويم والغرف','admissions/index.php','admissions'],
    'billing'=>['الفواتير','billing/index.php','billing'],
    'reports'=>['التقارير','reports/index.php','reports'],
    'auth'=>['المستخدمون','auth/users.php','auth'],
];
foreach($navigation as $navModule=>[$navLabel,$navPath,$navIcon]):
if(!hospital_role_can($navModule==='clinical_staff_notices'?'clinical_staff':$navModule,(string)$_SESSION['role']))continue;
?>
<a href="<?= e(BASE_URL.'/'.$navPath) ?>"<?= $current_page===$navModule?' aria-current="page"':''?>><svg class="nav-icon" aria-hidden="true"><use href="<?= e(BASE_URL.'/assets/brand/navigation.svg#'.$navIcon) ?>"></use></svg><span><?=e($navLabel)?></span></a>
<?php endforeach; if(hospital_role_can('admin',(string)$_SESSION['role'])):?>
<a href="<?= BASE_URL ?>/auth/errors.php"><span>سجل الأخطاء</span></a><a href="<?= BASE_URL ?>/admin/archive.php">الأرشيف والاستعادة</a><a href="<?= BASE_URL ?>/admin/audit.php">سجل التدقيق</a><a href="<?= BASE_URL ?>/admin/backups.php">النسخ الاحتياطي</a>
<?php endif;?></nav></aside><main class="content"><?php show_flash(); ?>
