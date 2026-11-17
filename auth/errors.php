<?php
require_once __DIR__.'/../includes/functions.php';
require_role(['admin']);
header('Cache-Control: no-store');
$page_title = 'سجل الأخطاء';
$records = [];
$files = glob(error_log_directory().'/errors-*.jsonl') ?: [];
rsort($files);
foreach (array_slice($files, 0, 7) as $file) {
    // Bound memory even when a daily log is large.
    $handle = fopen($file, 'rb');
    $size = filesize($file);
    if ($size > 262144) { fseek($handle, -262144, SEEK_END); fgets($handle); }
    while (($line = fgets($handle)) !== false) {
        $record = json_decode($line, true);
        if (is_array($record)) $records[] = $record;
    }
    fclose($handle);
}
usort($records, static fn($a, $b)=>strcmp($b['time'] ?? '', $a['time'] ?? ''));
$records = array_slice($records, 0, 100);
require __DIR__.'/../includes/header.php';
?>
<div class="panel"><h1>سجل الأخطاء</h1><p>آخر 100 خطأ من أحدث سبعة ملفات يومية. ابحث برقم التتبع الظاهر في رسالة الخطأ. لا تُسجل كلمات المرور أو بيانات النماذج أو قيم استعلامات قاعدة البيانات.</p>
<?php if (!$records): ?><p>لا توجد أخطاء مسجلة.</p><?php endif; ?>
<?php foreach ($records as $record): ?>
<details><summary><?= e(($record['time'] ?? '').' — '.($record['id'] ?? '').' — '.($record['type'] ?? '')) ?></summary><pre dir="ltr" style="white-space:pre-wrap;overflow-wrap:anywhere"><?= e(json_encode($record, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)) ?></pre></details>
<?php endforeach; ?></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
