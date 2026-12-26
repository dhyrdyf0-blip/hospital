<?php
require_once __DIR__.'/../includes/functions.php';
require_once __DIR__.'/../includes/rooms.php';
require_role(['admin']);
$roomId='';$departmentId='';$error='';
if($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    $roomId=is_string($_POST['room_id']??null)?$_POST['room_id']:'';
    $departmentId=is_string($_POST['department_id']??null)?$_POST['department_id']:'';
    try {
        $fields=['room_id'=>['الغرفة','reference','rooms','room_number']];
        if($departmentId!=='unassigned') $fields['department_id']=['القسم','reference','departments','name'];
        $values=validate_form_fields($pdo,$fields,$_POST);
        $department=$departmentId==='unassigned'?null:(int)$values['department_id'];
        $pdo->beginTransaction();
        lock_form_references($pdo,$fields,$values);
        $s=$pdo->prepare('SELECT room_number,department_id FROM rooms WHERE id=? AND archived_at IS NULL FOR UPDATE');
        $s->execute([$values['room_id']]);$room=$s->fetch();
        if(!$room) throw new DomainException('الغرفة غير متاحة.');
        // Reject even unassigned duplicates in this explicit admin operation; NULL is allowed for existing legacy data.
        $s=$pdo->prepare('SELECT id FROM rooms WHERE room_number=? AND department_id <=> ? AND id<>? LIMIT 1 FOR UPDATE');
        $s->execute([$room['room_number'],$department,$values['room_id']]);
        if($s->fetchColumn()) throw new DomainException('يوجد سجل آخر بالرقم نفسه في القسم المختار أو ضمن الغرف غير المعيّنة.');
        $pdo->prepare('UPDATE rooms SET department_id=? WHERE id=?')->execute([$department,$values['room_id']]);
        audit_mutation($pdo,'update','rooms',(int)$values['room_id']);
        $pdo->commit();flash('تم تحديث قسم الغرفة.');redirect('admissions/index.php');
    } catch(Throwable $exception) {
        if($pdo->inTransaction())$pdo->rollBack();
        $error=$exception instanceof DomainException?$exception->getMessage():operation_error($exception,'تعذر تحديث القسم.');
    }
}
$rooms=hospital_room_options($pdo,null,false);
$departments=$pdo->query('SELECT id,name FROM departments WHERE archived_at IS NULL ORDER BY name,id')->fetchAll();
$page_title='ربط الغرف بالأقسام';require __DIR__.'/../includes/header.php';
?>
<div class="form-page">
<?php render_page_heading($page_title,'تعيين القسم يدويًا للغرف؛ لا تُعيَّن الغرف القديمة تلقائيًا.', 'admissions',['label'=>'العودة إلى التنويم','path'=>'admissions/index.php','secondary'=>true]); ?>
<div class="panel"><h2>القسم المرتبط بالغرفة</h2>
<?php if($error):?><div class="alert danger" role="alert"><?= e($error) ?></div><?php endif;?>
<form method="post" class="form-grid">
<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
<label>الغرفة<select required name="room_id"><option value="">اختر</option><?php foreach($rooms as $room):?><option value="<?= (int)$room['id'] ?>"<?= (string)$room['id']===$roomId?' selected':'' ?>><?= e($room['label']) ?></option><?php endforeach;?></select></label>
<label>القسم<select required name="department_id"><option value="">اختر</option><option value="unassigned"<?= $departmentId==='unassigned'?' selected':'' ?>>غير معيّن</option><?php foreach($departments as $department):?><option value="<?= (int)$department['id'] ?>"<?= (string)$department['id']===$departmentId?' selected':'' ?>><?= e($department['name']) ?></option><?php endforeach;?></select></label>
<div class="form-actions"><button class="btn primary"<?= !$rooms?' disabled':'' ?>>حفظ القسم</button><a class="btn" href="<?= BASE_URL ?>/admissions/index.php">إلغاء والعودة</a></div>
</form></div></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
