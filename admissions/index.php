<?php
require_once __DIR__.'/../includes/functions.php'; require_role(['admin','reception']);
if ($_SERVER['REQUEST_METHOD']==='POST') {
 verify_csrf();
 if(($_POST['action']??'')==='admit') {
  $room=(int)$_POST['room_id'];
  try{$pdo->beginTransaction();$s=$pdo->prepare("SELECT status FROM rooms WHERE id=? FOR UPDATE");$s->execute([$room]);$r=$s->fetch();if(!$r||$r['status']!=='available')throw new Exception();$s=$pdo->prepare("INSERT INTO admissions(patient_id,room_id,admission_date) VALUES(?,?,CURDATE())");$s->execute([(int)$_POST['patient_id'],$room]);$pdo->prepare("UPDATE rooms SET status='occupied' WHERE id=?")->execute([$room]);$pdo->commit();flash('تم تسجيل دخول المريض للغرفة.');}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();flash('الغرفة غير متاحة أو البيانات غير صحيحة.','danger');}
 } else {
  $id=(int)$_POST['admission_id'];try{$pdo->beginTransaction();$s=$pdo->prepare("SELECT room_id FROM admissions WHERE id=? AND status='admitted' FOR UPDATE");$s->execute([$id]);$a=$s->fetch();if(!$a)throw new Exception();$pdo->prepare("UPDATE admissions SET status='discharged',discharge_date=CURDATE() WHERE id=?")->execute([$id]);$pdo->prepare("UPDATE rooms SET status='available' WHERE id=?")->execute([$a['room_id']]);$pdo->commit();flash('تم تسجيل خروج المريض وإتاحة الغرفة.');}catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();flash('تعذر إتمام الخروج.','danger');}
 }
 redirect('admissions/index.php');
}
$page_title='التنويم والغرف';require __DIR__.'/../includes/header.php';$patients=$pdo->query('SELECT id,full_name FROM patients ORDER BY full_name')->fetchAll();$rooms=$pdo->query("SELECT * FROM rooms WHERE status='available' ORDER BY room_number")->fetchAll();$rows=$pdo->query("SELECT a.*,p.full_name patient,r.room_number FROM admissions a JOIN patients p ON p.id=a.patient_id JOIN rooms r ON r.id=a.room_id ORDER BY a.id DESC")->fetchAll();
?>
<?php render_page_heading('التنويم والغرف', 'تسجيل التنويم ومتابعة إقامة المرضى والخروج.', 'admissions'); ?><div class="panel"><h2>تنويم مريض</h2><form method="post" class="form-grid"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="admit">
<label>المريض<select name="patient_id" required><?php foreach($patients as $p): ?><option value="<?= $p['id'] ?>"><?= e($p['full_name']) ?></option><?php endforeach; ?></select></label>
<label>الغرفة المتاحة<select name="room_id" required><?php foreach($rooms as $r): ?><option value="<?= $r['id'] ?>"><?= e($r['room_number'].' - '.$r['room_type'].' - '.money($r['daily_price'])) ?></option><?php endforeach; ?></select></label><div class="form-actions"><button class="btn primary">تسجيل التنويم</button></div></form></div>
<div class="panel"><h2 class="section-heading"><span>سجل التنويم</span><span class="section-count"><?= count($rows) ?> سجل</span></h2><div class="table-wrap" role="region" tabindex="0" aria-label="سجل التنويم"><table><tr><th>المريض</th><th>الغرفة</th><th>تاريخ الدخول</th><th>تاريخ الخروج</th><th>الحالة</th><th>الإجراء</th></tr><?php table_empty_state($rows, 6, 'لا توجد سجلات حتى الآن. يمكنك إضافة سجل من النموذج أعلاه.'); ?><?php foreach($rows as $r): ?><tr><td><?= e($r['patient']) ?></td><td><?= e($r['room_number']) ?></td><td><?= e($r['admission_date']) ?></td><td><?= e($r['discharge_date']) ?></td><td><?= status_badge((string)$r['status']) ?></td><td><?php if($r['status']==='admitted'): ?><form method="post"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="discharge"><input type="hidden" name="admission_id" value="<?= $r['id'] ?>"><button class="btn small">تسجيل الخروج</button></form><?php endif; ?></td></tr><?php endforeach; ?></table></div></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
