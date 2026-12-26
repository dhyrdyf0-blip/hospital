<?php
require_once __DIR__.'/../includes/functions.php';
require_once __DIR__.'/../includes/prescriptions.php';
require_role(['admin','pharmacist']);
if (!in_array($_SERVER['REQUEST_METHOD'],['GET','POST'],true)) {header('Allow: GET, POST');show_error_page(405);}
try {$id=hospital_rx_positive_id($_GET['id']??'');} catch(DomainException $e) {show_error_page(404);}
$s=$pdo->prepare('SELECT name,quantity,dispensing_unit FROM medicines WHERE archived_at IS NULL AND id=?');$s->execute([$id]);$medicine=$s->fetch();
if(!$medicine)render_error(404,'الدواء غير متاح','تحقق من اختيار الدواء.');
$error='';$unit=$medicine['dispensing_unit']??'';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    try {
        if(!is_string($_POST['dispensing_unit']??null))throw new DomainException('وحدة الصرف غير صالحة.');
        $unit=$_POST['dispensing_unit'];hospital_set_medicine_unit($pdo,$id,$unit);
        flash('تم تثبيت وحدة الصرف المعتمدة. لم يتغير الرصيد.');redirect('pharmacy/index.php');
    } catch(Throwable $e) {$error=$e instanceof DomainException?$e->getMessage():operation_error($e,'تعذر تحديد وحدة الصرف.');}
}
$page_title='وحدة الصرف المعتمدة';require __DIR__.'/../includes/header.php';
render_page_heading($page_title,'تستخدم الوصفات هذه الوحدة للكمية التي ستخصم من المخزون.','pharmacy',['label'=>'العودة إلى المخزون','path'=>'pharmacy/index.php','secondary'=>true]);
?>
<div class="panel"><h2><?= e($medicine['name']) ?></h2>
<p>الرصيد: <?= (int)$medicine['quantity'] ?> <?= e($medicine['dispensing_unit']?:'(وحدة غير محددة)') ?></p>
<p class="field-hint">للسجلات القديمة تأكد من الوحدة الحقيقية المستخدمة في جرد الدواء. لا يتم تحويل الكمية إلى وحدة أخرى تلقائيًا. لا يمكن تغيير وحدة لها رصيد أو تاريخ وصفات.</p>
<?php if($error):?><div class="alert danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<form method="post" class="form-grid"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><label>وحدة الصرف<input name="dispensing_unit" type="text" maxlength="80" required placeholder="مثل: قرص، أمبولة، عبوة" value="<?= e($unit) ?>"></label><div class="form-actions"><button type="submit" class="btn primary">حفظ الوحدة</button></div></form></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
