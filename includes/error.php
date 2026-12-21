<!doctype html>
<html lang="ar" dir="rtl"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="theme-color" content="#153b46">
<title><?= htmlspecialchars($error_title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?> — <?= htmlspecialchars(APP_NAME, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></title>
<link rel="icon" href="<?= htmlspecialchars(BASE_URL, ENT_QUOTES, 'UTF-8') ?>/assets/brand/shifa-mark.svg">
<link rel="stylesheet" href="<?= htmlspecialchars(BASE_URL, ENT_QUOTES, 'UTF-8') ?>/assets/css/style.css?v=<?= filemtime(__DIR__.'/../assets/css/style.css') ?>"></head>
<body class="login-bg"><main class="error-card"><div class="brand"><img class="brand-mark" src="<?= htmlspecialchars(BASE_URL, ENT_QUOTES, 'UTF-8') ?>/assets/brand/shifa-mark.svg" alt="" width="44" height="44"><span class="brand-copy"><strong><?= htmlspecialchars(APP_NAME, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></strong><small><?= htmlspecialchars(APP_TAGLINE, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></small></span></div>
<span class="error-code"><?= (int)$error_code ?></span><h1><?= htmlspecialchars($error_title, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></h1><p><?= htmlspecialchars($error_message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?></p>
<a class="btn primary" href="<?= htmlspecialchars(BASE_URL, ENT_QUOTES, 'UTF-8') ?>/dashboard/index.php">العودة إلى لوحة التحكم</a></main></body></html>
