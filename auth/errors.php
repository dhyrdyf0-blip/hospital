<?php
require_once __DIR__.'/../includes/functions.php';
require_role(['admin']);
header('Cache-Control: no-store');
$page_title = 'سجل الأخطاء';
$result = read_application_errors();
$records = $result['records'];
require __DIR__.'/../includes/header.php';
?>
<div class="panel"><h1>سجل الأخطاء</h1><p>آخر 100 خطأ من أحدث سبعة ملفات يومية. ابحث برقم التتبع الظاهر في رسالة الخطأ. لا تُسجل كلمات المرور أو بيانات النماذج أو قيم استعلامات قاعدة البيانات.</p>
<?php if ($result['unavailable']): ?><div class="alert danger" role="alert">تعذر قراءة سجل الأخطاء بالكامل. تحقق من صلاحيات مجلد السجل، واضبط APP_LOG_DIR على مسار قابل للقراءة والكتابة خارج مجلد الويب. لا يعني ذلك عدم وجود أخطاء مسجلة.</div><?php endif; ?>
<?php if (!$records && !$result['unavailable']): ?><p>لا توجد أخطاء مسجلة.</p><?php endif; ?>
<?php foreach ($records as $record): ?>
<details><summary><?= e(($record['time'] ?? '').' — '.($record['id'] ?? '').' — '.($record['type'] ?? '')) ?></summary><pre dir="ltr" style="white-space:pre-wrap;overflow-wrap:anywhere"><?= e(json_encode($record, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)) ?></pre></details>
<?php endforeach; ?></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
