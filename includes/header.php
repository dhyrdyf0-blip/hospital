<?php require_once __DIR__.'/functions.php'; require_login(); ?>
<!doctype html>
<html lang="ar" dir="rtl">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($page_title ?? APP_NAME) ?> - <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="<?= BASE_URL ?>/assets/css/style.css?v=<?= filemtime(__DIR__ . '/../assets/css/style.css') ?>">
</head><body>
<header class="topbar"><div class="navigation-brand"><button class="menu-toggle" type="button" aria-controls="main-navigation" aria-expanded="false" aria-label="فتح القائمة"><span></span><span></span><span></span></button><a class="brand" href="<?= BASE_URL ?>/dashboard/index.php">✚ <?= e(APP_NAME) ?></a></div>
<div>مرحباً، <?= e($_SESSION['name'] ?? '') ?> <span class="role"><?= e($_SESSION['role'] ?? '') ?></span>
<a class="logout" href="<?= BASE_URL ?>/auth/logout.php">تسجيل الخروج</a></div></header>
<div class="layout menu-closed"><aside class="sidebar" id="main-navigation" aria-label="القائمة الرئيسية" inert><nav class="sidebar-links">
<a href="<?= BASE_URL ?>/dashboard/index.php">لوحة التحكم</a>
<a href="<?= BASE_URL ?>/patients/index.php">المرضى</a>
<a href="<?= BASE_URL ?>/doctors/index.php">الأطباء</a>
<a href="<?= BASE_URL ?>/departments/index.php">الأقسام</a>
<a href="<?= BASE_URL ?>/appointments/index.php">المواعيد</a>
<a href="<?= BASE_URL ?>/medical_records/index.php">السجلات الطبية</a>
<a href="<?= BASE_URL ?>/laboratory/index.php">المختبر</a>
<a href="<?= BASE_URL ?>/pharmacy/index.php">الصيدلية</a>
<a href="<?= BASE_URL ?>/admissions/index.php">التنويم والغرف</a>
<a href="<?= BASE_URL ?>/billing/index.php">الفواتير</a>
<a href="<?= BASE_URL ?>/reports/index.php">التقارير</a>
<?php if (($_SESSION['role'] ?? '')==='admin'): ?><a href="<?= BASE_URL ?>/auth/users.php">المستخدمون</a><?php endif; ?>
</nav></aside><main class="content"><?php show_flash(); ?>
