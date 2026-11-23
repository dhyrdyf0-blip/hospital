<?php
require_once __DIR__.'/../includes/functions.php'; require_role(['admin','reception']);
if ($_SERVER['REQUEST_METHOD']==='POST') {
 verify_csrf();
 if(($_POST['action']??'')==='admit') {
  $room=(int)$_POST['room_id'];
  try{$pdo->beginTransaction();$s=$pdo->prepare("SELECT status FROM rooms WHERE id=? FOR UPDATE");$s->execute([$room]);$r=$s->fetch();if(!$r||$r['status']!=='available')throw new Exception();$s=$pdo->prepare("INSERT INTO admissions(patient_id,room_id,admission_date) VALUES(?,?,CURDATE())");$s->execute([(int)$_POST['patient_id'],$room]);$pdo->prepare("UPDATE rooms SET status='occupied' WHERE id=?")->execute([$room]);$pdo->commit();flash('تم تسجيل دخول المريض للغرفة.');}catch(Throwable $e){ $operation_exception = $e; if($pdo->inTransaction())$pdo->rollBack();flash(operation_error($operation_exception, 'الغرفة غير متاحة أو البيانات غير صحيحة.'),'danger');}
 } else {
  $id=(int)$_POST['admission_id'];try{$pdo->beginTransaction();$s=$pdo->prepare("SELECT room_id FROM admissions WHERE id=? AND status='admitted' FOR UPDATE");$s->execute([$id]);$a=$s->fetch();if(!$a)throw new Exception();$pdo->prepare("UPDATE admissions SET status='discharged',discharge_date=CURDATE() WHERE id=?")->execute([$id]);$pdo->prepare("UPDATE rooms SET status='available' WHERE id=?")->execute([$a['room_id']]);$pdo->commit();flash('تم تسجيل خروج المريض وإتاحة الغرفة.');}catch(Throwable $e){ $operation_exception = $e; if($pdo->inTransaction())$pdo->rollBack();flash(operation_error($operation_exception, 'تعذر إتمام الخروج.'),'danger');}
 }
 redirect('admissions/index.php');
}
$page_title='التنويم والغرف';require __DIR__.'/../includes/header.php';$admissions_table=paginate_table($pdo, "SELECT a.*,p.full_name patient,r.room_number FROM admissions a JOIN patients p ON p.id=a.patient_id JOIN rooms r ON r.id=a.room_id", ['patient'=>'المريض','room_number'=>'الغرفة','admission_date'=>'تاريخ الدخول','discharge_date'=>'تاريخ الخروج','status'=>'الحالة','__actions'=>'الإجراءات'], 'admissions', 'سجلات التنويم', ['id'=>'desc']);
$rows=$admissions_table['rows'];
?>
<?php render_page_heading('التنويم والغرف', 'تسجيل التنويم ومتابعة إقامة المرضى والخروج.', 'admissions', ['label'=>'تنويم مريض', 'path'=>'admissions/create.php']); ?>
<div class="panel"><h2 class="section-heading"><span>سجل التنويم</span><span class="section-count"><?= $admissions_table['filtered'] ?> سجل</span></h2><?php render_table_controls($admissions_table); ?><div class="table-wrap" id="<?= e($admissions_table['id']) ?>" role="region" tabindex="0" aria-label="سجل التنويم"><table><?php render_table_header($admissions_table); ?><tbody><?php table_empty_state($rows, 6, 'لا توجد سجلات حتى الآن. استخدم زر «تنويم مريض» أعلى الصفحة للبدء.'); ?><?php foreach($rows as $r): ?><tr><td><?= e($r['patient']) ?></td><td><?= e($r['room_number']) ?></td><td><?= e($r['admission_date']) ?></td><td><?= e($r['discharge_date']) ?></td><td><?= status_badge((string)$r['status']) ?></td><td><div class="row-actions"><?php render_record_edit_link('admissions', (int)$r['id']); render_record_delete_link('admissions', (int)$r['id']); ?><?php if($r['status']==='admitted'): ?><a class="btn small" href="<?= BASE_URL ?>/admissions/discharge.php?id=<?= (int)$r['id'] ?>">تسجيل خروج المريض</a><?php endif; ?></div></td></tr><?php endforeach; ?></tbody></table></div><?php render_table_pagination($admissions_table); ?></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
