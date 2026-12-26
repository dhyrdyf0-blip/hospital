<?php
require_once __DIR__.'/functions.php';
require_once __DIR__.'/record_edit_definitions.php';
require_once __DIR__.'/rooms.php';
$definitions = record_edit_definitions();
if (!isset($edit_module, $definitions[$edit_module])) show_error_page(404);
$definition = $definitions[$edit_module];
require_role($definition['roles']);
$id = filter_var($_GET['id'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
$table = $definition['table'];
$statement = $pdo->prepare("SELECT * FROM `$table` WHERE archived_at IS NULL AND id=?");
$statement->execute([$id ?: 0]);
$record = $statement->fetch();
if (!$record) render_error(404, 'السجل غير موجود', 'تحقق من السجل ثم عد إلى القائمة.');
$original = $record;
$fields = $definition['fields'];
$error = '';
$references = [];
foreach ($fields as $field=>$spec) {
    if ($spec[1]==='reference') {
        if ($spec[2]==='rooms') {
            $references[$field]=hospital_room_options($pdo,(int)$original['room_id']);
            if ($original['status']==='discharged') $references[$field]=array_filter($references[$field],fn($room)=>(int)$room['id']===(int)$original['room_id']);
        } else {
            $references[$field] = $pdo->query('SELECT id,'.$spec[3].' AS label FROM '.managed_table_sql($spec[2]).' WHERE archived_at IS NULL ORDER BY '.$spec[3].',id')->fetchAll();
        }
    }
}
function record_money_cents(string $value): int {
    $parts = explode('.', $value);
    return (int)$parts[0]*100 + (int)str_pad($parts[1] ?? '', 2, '0');
}
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    $values=[];
    foreach($fields as $field=>$spec) if(is_string($_POST[$field]??null)) $record[$field]=trim($_POST[$field]);
    try {$values=validate_form_fields($pdo,$fields,$_POST);} catch(DomainException $exception){$error=$exception->getMessage();}
    if (!$error) {
        try {
            $pdo->beginTransaction();
            lock_form_references($pdo,$fields,$values);
            $statement = $pdo->prepare("SELECT * FROM `$table` WHERE archived_at IS NULL AND id=? FOR UPDATE");
            $statement->execute([$id]);
            $current = $statement->fetch();
            if (!$current) throw new DomainException('السجل لم يعد موجودًا. أعد تحميل الصفحة.');
            if ($edit_module==='billing') {
                $total = record_money_cents($values['total_amount']);
                $paid = record_money_cents($current['paid_amount']);
                if ($total<$paid) throw new DomainException('لا يمكن جعل إجمالي الفاتورة أقل من المبلغ المدفوع.');
                $values['status'] = $total===$paid ? 'paid' : ($paid>0 ? 'partial' : 'unpaid');
            }
            if ($edit_module==='admissions') {
                if ($current['status']==='admitted' && $values['discharge_date']!==null) throw new DomainException('سجّل خروج المريض من إجراء تسجيل الخروج المخصص.');
                if ($current['status']==='discharged' && !$values['discharge_date']) throw new DomainException('تاريخ الخروج مطلوب لسجل التنويم المنتهي.');
                if ($values['discharge_date']!==null && $values['discharge_date']<$values['admission_date']) throw new DomainException('تاريخ الخروج لا يمكن أن يسبق تاريخ الدخول.');
                if ($current['status']==='discharged' && (int)$values['room_id']!==(int)$current['room_id']) throw new DomainException('لا يمكن تغيير غرفة إقامة انتهت.');
                if ($current['status']==='admitted' && (int)$values['room_id']!==(int)$current['room_id']) {
                    $roomIds = [(int)$current['room_id'],(int)$values['room_id']]; sort($roomIds);
                    $statement = $pdo->prepare('SELECT id,status FROM `rooms` WHERE archived_at IS NULL AND (id IN (?,?)) ORDER BY id FOR UPDATE');
                    $statement->execute($roomIds);
                    $rooms = array_column($statement->fetchAll(), 'status', 'id');
                    if (($rooms[(int)$values['room_id']] ?? '')!=='available') throw new DomainException('الغرفة الجديدة غير متاحة للتنويم.');
                    $pdo->prepare("UPDATE rooms SET status='available' WHERE id=?")->execute([$current['room_id']]);
                    audit_mutation($pdo, 'update', 'rooms', (int)$current['room_id']);
                    $pdo->prepare("UPDATE rooms SET status='occupied' WHERE id=?")->execute([$values['room_id']]);
                    audit_mutation($pdo, 'update', 'rooms', (int)$values['room_id']);
                }
            }
            $assignments = implode(',', array_map(static fn($field)=>$field.'=?',array_keys($values)));
            $pdo->prepare("UPDATE $table SET $assignments WHERE id=?")->execute([...array_values($values),$id]);
            audit_mutation($pdo, 'update', $table, (int)$id);
            $pdo->commit();
            flash('تم حفظ التعديلات بنجاح.');
            redirect($edit_module.'/index.php');
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error = $exception instanceof DomainException ? $exception->getMessage() : operation_error($exception,'تعذر حفظ التعديلات.');
        }
    }
}
$page_title = $definition['title'];
require __DIR__.'/header.php';
?>
<div class="form-page">
<?php render_page_heading($page_title, 'راجع البيانات ثم احفظ التعديلات.', $edit_module==='medical_records' ? 'medical_records' : $edit_module, ['label'=>'العودة إلى القائمة','path'=>$edit_module.'/index.php','secondary'=>true]); ?>
<div class="panel"><h2>بيانات السجل</h2>
<?php if ($edit_module==='billing'): ?><p class="muted">المبلغ المدفوع: <?= money($original['paid_amount']) ?>. تُسجّل المدفوعات من إجراء تسجيل دفعة.</p><?php endif; ?>
<?php if ($edit_module==='admissions'): ?><p class="muted">الحالة: <?= status_badge($original['status']) ?>. لتسجيل خروج المريض استخدم إجراء تسجيل الخروج. لا يمكن تغيير غرفة إقامة انتهت.</p><?php endif; ?>
<?php if ($error): ?><div class="alert danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<form method="post" class="form-grid"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
<?php foreach ($fields as $field=>$spec): $value = $record[$field] ?? ''; ?>
<label><?= e($spec[0]) ?>
<?php if ($spec[1]==='reference' || $spec[1]==='enum'): ?>
<select name="<?= e($field) ?>" required>
<?php if ($spec[1]==='reference'): ?><option value="">اختر</option><?php endif; ?>
<?php $options = $spec[1]==='reference' ? array_column($references[$field], 'label', 'id') : $spec[2]; foreach ($options as $key=>$label): ?>
<option value="<?= e($key) ?>"<?= (string)$value===(string)$key ? ' selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?></select>
<?php elseif ($spec[1]==='textarea'): ?>
<textarea name="<?= e($field) ?>" rows="4"<?= ($spec[3] ?? false) ? ' required' : '' ?>><?= e($value) ?></textarea>
<?php else: $type = in_array($spec[1],['money','integer'],true) ? 'number' : $spec[1]; ?>
<input type="<?= e($type) ?>" name="<?= e($field) ?>" value="<?= e($value) ?>"<?php if (in_array($spec[1],['money','integer'],true)): ?> min="0" max="<?= $spec[1]==='money' ? '99999999.99' : '2147483647' ?>" step="<?= $spec[1]==='money' ? '0.01' : '1' ?>" required<?php elseif (in_array($spec[1],['text','email'],true)): ?> maxlength="<?= (int)$spec[2] ?>"<?= ($spec[3] ?? false) ? ' required' : '' ?><?php elseif ($spec[1]==='time' || ($spec[1]==='date' && $spec[2])): ?> required<?php endif; ?>>
<?php endif; ?></label>
<?php endforeach; ?>
<div class="form-actions"><button class="btn primary">حفظ التعديلات</button><a class="btn" href="<?= BASE_URL ?>/<?= e($edit_module) ?>/index.php">إلغاء والعودة</a></div>
</form></div></div>
<?php require __DIR__.'/footer.php'; ?>
