<?php
require_once __DIR__.'/../includes/functions.php'; require_once __DIR__.'/../includes/rooms.php';
require_role(['admin','reception']);
$id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
$stmt = $pdo->prepare('SELECT a.*,p.full_name patient,'.hospital_room_labels_sql().' AS room_number FROM `admissions` a JOIN `patients` p ON p.id=a.patient_id JOIN `rooms` r ON r.id=a.room_id LEFT JOIN departments d ON d.id=r.department_id WHERE a.archived_at IS NULL AND p.archived_at IS NULL AND r.archived_at IS NULL AND (a.id=?)');
$stmt->execute([$id ?: 0]);
$admission = $stmt->fetch();
if (!$admission) render_error(404, 'سجل التنويم غير موجود', 'تحقق من السجل ثم عد إلى قائمة التنويم.');
if ($admission['status']!=='admitted') render_error(409, 'تم تسجيل الخروج مسبقًا', 'هذا المريض غير مسجل حاليًا في الغرفة.');
$page_title='تسجيل خروج المريض';
require __DIR__.'/../includes/header.php';
?>
<div class="form-page">
<?php render_page_heading('تسجيل خروج المريض', 'راجع بيانات الإقامة قبل تأكيد الخروج وإتاحة الغرفة.', 'admissions', ['label'=>'العودة إلى التنويم', 'path'=>'admissions/index.php', 'secondary'=>true]); ?>
<div class="panel"><h2>بيانات الإقامة</h2><dl class="record-summary"><div><dt>المريض</dt><dd><?= e($admission['patient']) ?></dd></div><div><dt>الغرفة</dt><dd><?= e($admission['room_number']) ?></dd></div><div><dt>تاريخ الدخول</dt><dd><?= e($admission['admission_date']) ?></dd></div><div><dt>الحالة</dt><dd><?= status_badge((string)$admission['status']) ?></dd></div></dl>
<p class="muted">عند التأكيد يُسجّل خروج المريض وتصبح الغرفة متاحة للتنويم.</p>
<form action="<?= BASE_URL ?>/admissions/index.php" method="post" class="form-grid"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="discharge"><input type="hidden" name="admission_id" value="<?= (int)$admission['id'] ?>">
<div class="form-actions"><button class="btn danger">تأكيد خروج المريض</button><a class="btn" href="<?= BASE_URL ?>/admissions/index.php">إلغاء والعودة</a></div></form></div></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
