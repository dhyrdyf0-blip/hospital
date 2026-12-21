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
<a href="<?= BASE_URL ?>/dashboard/index.php"<?= $current_page === 'dashboard' ? ' aria-current="page"' : '' ?>><svg class="nav-icon" aria-hidden="true"><use href="<?= BASE_URL ?>/assets/brand/navigation.svg#dashboard"></use></svg><span>لوحة التحكم</span></a>
<a href="<?= BASE_URL ?>/patients/index.php"<?= $current_page === 'patients' ? ' aria-current="page"' : '' ?>><svg class="nav-icon" aria-hidden="true"><use href="<?= BASE_URL ?>/assets/brand/navigation.svg#patients"></use></svg><span>المرضى</span></a>
<a href="<?= BASE_URL ?>/doctors/index.php"<?= $current_page === 'doctors' ? ' aria-current="page"' : '' ?>><svg class="nav-icon" aria-hidden="true"><use href="<?= BASE_URL ?>/assets/brand/navigation.svg#doctors"></use></svg><span>الأطباء</span></a>
<a href="<?= BASE_URL ?>/departments/index.php"<?= $current_page === 'departments' ? ' aria-current="page"' : '' ?>><svg class="nav-icon" aria-hidden="true"><use href="<?= BASE_URL ?>/assets/brand/navigation.svg#departments"></use></svg><span>الأقسام</span></a>
<a href="<?= BASE_URL ?>/appointments/index.php"<?= $current_page === 'appointments' ? ' aria-current="page"' : '' ?>><svg class="nav-icon" aria-hidden="true"><use href="<?= BASE_URL ?>/assets/brand/navigation.svg#appointments"></use></svg><span>المواعيد</span></a>
<a href="<?= BASE_URL ?>/medical_records/index.php"<?= $current_page === 'medical_records' ? ' aria-current="page"' : '' ?>><svg class="nav-icon" aria-hidden="true"><use href="<?= BASE_URL ?>/assets/brand/navigation.svg#medical_records"></use></svg><span>السجلات الطبية</span></a>
<a href="<?= BASE_URL ?>/laboratory/index.php"<?= $current_page === 'laboratory' ? ' aria-current="page"' : '' ?>><svg class="nav-icon" aria-hidden="true"><use href="<?= BASE_URL ?>/assets/brand/navigation.svg#laboratory"></use></svg><span>المختبر</span></a>
<a href="<?= BASE_URL ?>/pharmacy/index.php"<?= $current_page === 'pharmacy' ? ' aria-current="page"' : '' ?>><svg class="nav-icon" aria-hidden="true"><use href="<?= BASE_URL ?>/assets/brand/navigation.svg#pharmacy"></use></svg><span>الصيدلية</span></a>
<a href="<?= BASE_URL ?>/admissions/index.php"<?= $current_page === 'admissions' ? ' aria-current="page"' : '' ?>><svg class="nav-icon" aria-hidden="true"><use href="<?= BASE_URL ?>/assets/brand/navigation.svg#admissions"></use></svg><span>التنويم والغرف</span></a>
<a href="<?= BASE_URL ?>/billing/index.php"<?= $current_page === 'billing' ? ' aria-current="page"' : '' ?>><svg class="nav-icon" aria-hidden="true"><use href="<?= BASE_URL ?>/assets/brand/navigation.svg#billing"></use></svg><span>الفواتير</span></a>
<a href="<?= BASE_URL ?>/reports/index.php"<?= $current_page === 'reports' ? ' aria-current="page"' : '' ?>><svg class="nav-icon" aria-hidden="true"><use href="<?= BASE_URL ?>/assets/brand/navigation.svg#reports"></use></svg><span>التقارير</span></a>
<?php if (($_SESSION['role'] ?? '')==='admin'): ?><a href="<?= BASE_URL ?>/auth/users.php"<?= $current_page === 'auth' ? ' aria-current="page"' : '' ?>><svg class="nav-icon" aria-hidden="true"><use href="<?= BASE_URL ?>/assets/brand/navigation.svg#auth"></use></svg><span>المستخدمون</span></a><?php endif; ?>
<?php if (($_SESSION['role'] ?? '')==='admin'): ?><a href="<?= BASE_URL ?>/auth/errors.php"><span>سجل الأخطاء</span></a><?php endif; ?><?php if (($_SESSION['role'] ?? '')==='admin'): ?><a href="<?= BASE_URL ?>/admin/archive.php">الأرشيف والاستعادة</a><a href="<?= BASE_URL ?>/admin/audit.php">سجل التدقيق</a><a href="<?= BASE_URL ?>/admin/backups.php">النسخ الاحتياطي</a><?php endif; ?></nav></aside><main class="content"><?php show_flash(); ?>
