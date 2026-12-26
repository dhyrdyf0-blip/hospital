<?php
require_once __DIR__.'/../includes/functions.php';
require_once __DIR__.'/../includes/clinical.php';
require_role(['admin','doctor','lab']);
clinical_require_doctor($pdo);
$id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
$stmt = $pdo->prepare('SELECT lr.*,p.full_name patient,t.test_name FROM `lab_requests` lr JOIN `patients` p ON p.id=lr.patient_id JOIN `lab_tests` t ON t.id=lr.test_id WHERE lr.archived_at IS NULL AND p.archived_at IS NULL AND t.archived_at IS NULL AND (lr.id=?)');
$stmt->execute([$id ?: 0]);
$request = $stmt->fetch();
if (!$request) render_error(404, 'طلب الفحص غير موجود', 'تحقق من الطلب ثم عد إلى قائمة الفحوصات.');
try { clinical_authorize_doctor($pdo,(int)$request['doctor_id']); } catch(DomainException $error) { render_error(403,'الوصول غير متاح',$error->getMessage()); }
if ($request['status']==='cancelled') render_error(409, 'طلب الفحص ملغى', 'لا يمكن تسجيل نتيجة لطلب ملغى.');
$recovered=recovery_values('laboratory/result.php?id='.$id);
$page_title = $request['status']==='pending' ? 'تسجيل نتيجة الفحص' : 'تعديل نتيجة الفحص';
require __DIR__.'/../includes/header.php';
?>
<div class="form-page">
<?php render_page_heading($page_title, 'إدخال النتيجة وحفظها في سجل الفحص المحدد.', 'laboratory', ['label'=>'العودة إلى الفحوصات', 'path'=>'laboratory/index.php', 'secondary'=>true]); ?>
<div class="panel"><h2>بيانات الفحص</h2><dl class="record-summary"><div><dt>المريض</dt><dd><?= e($request['patient']) ?></dd></div><div><dt>الفحص</dt><dd><?= e($request['test_name']) ?></dd></div><div><dt>الحالة</dt><dd><?= status_badge((string)$request['status']) ?></dd></div></dl>
<form action="<?= BASE_URL ?>/laboratory/index.php" method="post" class="form-grid"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="result"><input type="hidden" name="request_id" value="<?= (int)$request['id'] ?>">
<label class="wide">نتيجة الفحص<textarea name="result" required><?= e($recovered['result']??$request['result']) ?></textarea></label>
<div class="form-actions"><button class="btn primary">حفظ النتيجة</button><a class="btn" href="<?= BASE_URL ?>/laboratory/index.php">إلغاء والعودة</a></div></form></div></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
