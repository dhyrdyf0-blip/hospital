<?php
require_once __DIR__.'/../includes/functions.php'; require_once __DIR__.'/../includes/rooms.php'; require_role(['admin','reception']);
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    if(($_POST['action']??'')==='admit')handle_record_creation('admissions');
    if(($_POST['action']??'')!=='discharge')render_error(400,'عملية غير صالحة','استخدم النموذج المخصص.');
    $id=filter_var($_POST['admission_id']??'',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    try{
        if(!$id)throw new DomainException('رقم التنويم غير صالح.');
        $pdo->beginTransaction();$s=$pdo->prepare("SELECT room_id FROM `admissions` WHERE archived_at IS NULL AND (id=? AND status='admitted') FOR UPDATE");$s->execute([$id]);$admission=$s->fetch();
        if(!$admission)throw new DomainException('التنويم غير متاح أو تم تسجيل خروجه بالفعل.');
        $s=$pdo->prepare('SELECT status FROM `rooms` WHERE archived_at IS NULL AND (id=?) FOR UPDATE');$s->execute([$admission['room_id']]);$roomStatus=$s->fetchColumn();
        $pdo->prepare("UPDATE admissions SET status='discharged',discharge_date=CURDATE() WHERE id=?")->execute([$id]);
        $s=$pdo->prepare("SELECT COUNT(*) FROM `admissions` WHERE archived_at IS NULL AND (room_id=? AND status='admitted')");$s->execute([$admission['room_id']]);
        if((int)$s->fetchColumn()===0&&$roomStatus==='occupied') {
            $pdo->prepare("UPDATE rooms SET status='available' WHERE id=?")->execute([$admission['room_id']]);
            audit_mutation($pdo, 'update', 'rooms', (int)$admission['room_id']);
        }
        audit_mutation($pdo, 'update', 'admissions', (int)$id);
        $pdo->commit();flash('تم تسجيل خروج المريض وإتاحة الغرفة.');
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();flash($e instanceof DomainException?$e->getMessage():operation_error($e,'تعذر تسجيل الخروج.'),'danger');}
    redirect('admissions/index.php');
}
$page_title='التنويم والغرف';require __DIR__.'/../includes/header.php';$admissions_table=paginate_table($pdo, "SELECT a.*,p.full_name patient,".hospital_room_labels_sql()." AS room_number FROM `admissions` a JOIN `patients` p ON p.id=a.patient_id JOIN `rooms` r ON r.id=a.room_id LEFT JOIN departments d ON d.id=r.department_id WHERE a.archived_at IS NULL AND p.archived_at IS NULL AND r.archived_at IS NULL", ['patient'=>'المريض','room_number'=>'الغرفة','admission_date'=>'تاريخ الدخول','discharge_date'=>'تاريخ الخروج','status'=>'الحالة','__actions'=>'الإجراءات'], 'admissions', 'سجلات التنويم', ['id'=>'desc']);
$rows=$admissions_table['rows'];
?>
<?php render_page_heading('التنويم والغرف', 'تسجيل التنويم ومتابعة إقامة المرضى والخروج.', 'admissions', ['label'=>'تنويم مريض', 'path'=>'admissions/create.php']); ?>
<?php if (($_SESSION['role']??'')==='admin'): ?><p><a class="btn" href="<?= BASE_URL ?>/admissions/room-department.php">ربط الغرف بالأقسام</a></p><?php endif; ?>
<div class="panel"><h2 class="section-heading"><span>سجل التنويم</span><span class="section-count"><?= $admissions_table['filtered'] ?> سجل</span></h2><?php render_table_controls($admissions_table); ?><div class="table-wrap" id="<?= e($admissions_table['id']) ?>" role="region" tabindex="0" aria-label="سجل التنويم"><table><?php render_table_header($admissions_table); ?><tbody><?php table_empty_state($rows, 6, 'لا توجد سجلات حتى الآن. استخدم زر «تنويم مريض» أعلى الصفحة للبدء.'); ?><?php foreach($rows as $r): ?><tr><td><?= e($r['patient']) ?></td><td><?= e($r['room_number']) ?></td><td><?= e($r['admission_date']) ?></td><td><?= e($r['discharge_date']) ?></td><td><?= status_badge((string)$r['status']) ?></td><td><div class="row-actions"><?php render_record_edit_link('admissions', (int)$r['id']); render_record_delete_link('admissions', (int)$r['id']); ?><?php if($r['status']==='admitted'): ?><a class="btn small" href="<?= BASE_URL ?>/admissions/discharge.php?id=<?= (int)$r['id'] ?>">تسجيل خروج المريض</a><?php endif; ?></div></td></tr><?php endforeach; ?></tbody></table></div><?php render_table_pagination($admissions_table); ?></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
