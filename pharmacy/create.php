<?php
require_once __DIR__.'/../includes/functions.php';
require_role(['admin','pharmacist']);

$page_title='إضافة دواء';
require __DIR__.'/../includes/header.php';
?>
<div class="form-page">
<?php render_page_heading('إضافة دواء', 'تسجيل الدواء وكميته وسعره وتاريخ صلاحيته.', 'pharmacy', ['label'=>'العودة إلى القائمة', 'path'=>'pharmacy/index.php', 'secondary'=>true]); ?>
<div class="panel"><h2>بيانات الدواء</h2><form action="<?= BASE_URL ?>/pharmacy/index.php" method="post" class="form-grid"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
<label>اسم الدواء<input name="name" required></label><label>التصنيف<input name="category"></label><label>الكمية<input type="number" min="0" name="quantity" required></label><label>سعر الوحدة<input type="number" step=".01" min="0" name="unit_price" required></label><label>تاريخ الانتهاء<input type="date" name="expiry_date"></label><div class="form-actions"><button class="btn primary">إضافة للمخزون</button><a class="btn" href="<?= BASE_URL ?>/pharmacy/index.php">إلغاء والعودة</a></div></form></div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
