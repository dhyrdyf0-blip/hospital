<?php
require_once __DIR__.'/../includes/functions.php';
require_once __DIR__.'/../includes/prescriptions.php';
require_role(['admin','pharmacist']);
if (!in_array($_SERVER['REQUEST_METHOD'],['GET','POST'],true)) {header('Allow: GET, POST');show_error_page(405);}
try {$id=hospital_rx_positive_id($_GET['id']??'');} catch(DomainException $e){show_error_page(404);}
$s=$pdo->prepare("SELECT r.*,COALESCE(r.approved_at,r.created_at) request_at,p.full_name patient,d.full_name doctor,u.full_name pharmacist,bu.full_name starter,cu.full_name cancelled_actor FROM prescriptions r JOIN patients p ON p.id=r.patient_id JOIN doctors d ON d.id=r.doctor_id LEFT JOIN users u ON u.id=r.dispensed_by LEFT JOIN users bu ON bu.id=r.started_by LEFT JOIN users cu ON cu.id=r.cancelled_by WHERE r.id=? AND r.status IN ('approved','in_progress','dispensed','cancelled')");$s->execute([$id]);$rx=$s->fetch();
if (!$rx) render_error(404,'الوصفة غير متاحة','الوصفة غير موجودة أو لم تعد معتمدة للصرف.');
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    try {
        $action=$_POST['action']??'dispense';
        if ($action==='start') {
            $started=hospital_start_dispensing($pdo,$id);
            flash($started?'تم بدء صرف الطلب دون خصم المخزون.':'الطلب بالفعل قيد الصرف.');
            redirect('pharmacy/dispense.php?id='.$id);
        }
        if ($action!=='dispense') throw new DomainException('إجراء الصرف غير صالح.');
        $dispensed=hospital_dispense_prescription($pdo,$id);
        flash($dispensed?'تم صرف جميع بنود الوصفة وتحديث الرصيد.':'سبق صرف هذه الوصفة؛ لم يتكرر الخصم.');
        redirect('pharmacy/queue.php');
    } catch(Throwable $e) {
        // Redirect after a failed POST as well. Refreshing a failure page must never
        // replay approval to dispense if the inventory has since changed.
        flash($e instanceof DomainException?$e->getMessage():operation_error($e,'تعذر صرف الوصفة؛ لم يُخصم أي دواء.'),'danger');
        redirect('pharmacy/dispense.php?id='.$id);
    }
}
$s=$pdo->prepare('SELECT i.*,m.quantity AS available,m.dispensing_unit AS stock_unit,m.archived_at,m.expiry_date,mv.quantity_before,mv.quantity_after FROM prescription_items i JOIN medicines m ON m.id=i.medicine_id LEFT JOIN medicine_stock_movements mv ON mv.prescription_item_id=i.id WHERE i.prescription_id=? ORDER BY i.medicine_id');$s->execute([$id]);$items=$s->fetchAll();
$page_title='وصفة رقم '.$id;
require __DIR__.'/../includes/header.php';
render_page_heading($page_title,'راجع المريض والدواء والكمية المعتمدة. الصرف عملية واحدة تشمل جميع البنود.','pharmacy',['label'=>in_array($rx['status'],['dispensed','cancelled'],true)?'العودة إلى سجل الصرف':'العودة إلى طابور الوصفات','path'=>in_array($rx['status'],['dispensed','cancelled'],true)?'pharmacy/history.php':'pharmacy/queue.php','secondary'=>true]);
?>
<div class="panel">
<dl class="record-summary"><div><dt>المريض</dt><dd><?= e($rx['patient']) ?></dd></div><div><dt>الطبيب</dt><dd><?= e($rx['doctor']) ?></dd></div><div><dt>الحالة</dt><dd><?= e(hospital_rx_labels()[$rx['status']]) ?></dd></div><div><dt>تاريخ ووقت الطلب</dt><dd><?= e($rx['request_at']) ?></dd></div><?php if($rx['started_at']): ?><div><dt>بدء الصرف</dt><dd><?= e($rx['starter']??'غير مسجل') ?> — <?= e($rx['started_at']) ?></dd></div><?php endif; ?><?php if($rx['status']==='dispensed'): ?><div><dt>الصيدلي ووقت الصرف</dt><dd><?= e($rx['pharmacist']??'غير مسجل') ?> — <?= e($rx['dispensed_at']) ?></dd></div><?php elseif($rx['status']==='cancelled'): ?><div><dt>الإلغاء</dt><dd><?= e($rx['cancelled_actor']??'غير مسجل') ?> — <?= e($rx['cancelled_at']) ?></dd></div><?php endif; ?></dl>
<div class="table-wrap" role="region" tabindex="0" aria-label="بنود الوصفة"><table><thead><tr><th>الدواء</th><th>كمية الصرف</th><th>وحدة الصرف</th><th>الجرعة وتعليمات الاستخدام</th><th><?= $rx['status']==='dispensed'?'الرصيد قبل وبعد الصرف':($rx['status']==='cancelled'?'الصرف':'الرصيد الحالي') ?></th></tr></thead><tbody>
<?php table_empty_state($items,5,'لا توجد بنود دوائية.'); foreach($items as $item): ?>
<tr><td><?= e($item['medicine_name']) ?></td><td><?= (int)$item['quantity'] ?></td><td><?= e($item['dispensing_unit']) ?></td><td><?= e(trim((string)($item['dose_instructions']??''))!==''?$item['dose_instructions']:'غير مسجلة') ?></td><td><?php if($rx['status']==='dispensed'): ?><?= (int)$item['quantity_before'] ?> ← <?= (int)$item['quantity_after'] ?><br><?= e($rx['dispensed_at']) ?><?php elseif($rx['status']==='cancelled'): ?>لم يُصرف<?php elseif($item['archived_at']!==null||$item['stock_unit']!==$item['dispensing_unit']||($item['expiry_date']!==null&&$item['expiry_date']<date('Y-m-d'))): ?>غير متاح<?php else:?><?= (int)$item['available'] ?><?= (int)$item['available']<(int)$item['quantity']?' — غير كافٍ':'' ?><?php endif; ?></td></tr>
<?php endforeach; ?></tbody></table></div>
<?php if(in_array($rx['status'],['approved','in_progress'],true)):?><p class="muted">يتم التحقق من الرصيد والصلاحية ووحدة الصرف مرة أخرى على الخادم. يتوقف صرف الوصفة كاملة عند تعذر أي بند دون أي خصم جزئي.</p><?php if($rx['status']==='approved'): ?><form method="post" class="form-grid" data-confirm="بدء الصرف دون خصم الرصيد؟"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="start"><div class="form-actions"><button type="submit" class="btn">بدء الصرف</button></div></form><?php endif; ?><form method="post" class="form-grid" data-confirm="تأكيد صرف جميع بنود الوصفة؟"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="dispense"><div class="form-actions"><button type="submit" class="btn primary">تأكيد الصرف</button></div></form><?php endif; ?>
</div>
<?php require __DIR__.'/../includes/footer.php'; ?>
