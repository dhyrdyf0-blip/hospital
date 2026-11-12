<?php
require_once __DIR__.'/../includes/functions.php'; require_role(['admin','pharmacist']);
if ($_SERVER['REQUEST_METHOD']==='POST') {
 verify_csrf(); $s=$pdo->prepare('INSERT INTO medicines(name,category,quantity,unit_price,expiry_date) VALUES(?,?,?,?,?)');
 try{$s->execute([trim($_POST['name']),trim($_POST['category']),max(0,(int)$_POST['quantity']),(float)$_POST['unit_price'],$_POST['expiry_date']?:null]);flash('تمت إضافة الدواء للمخزون.');}catch(PDOException $e){flash('تعذر الحفظ.','danger');} redirect('pharmacy/index.php');
}
$page_title='الصيدلية'; require __DIR__.'/../includes/header.php'; $rows=$pdo->query('SELECT * FROM medicines ORDER BY name')->fetchAll();
?>
<?php render_page_heading('الصيدلية وإدارة المخزون', 'الأدوية والكميات والأسعار وتواريخ الصلاحية.', 'pharmacy'); ?><div class="panel"><h2>إضافة دواء</h2><form method="post" class="form-grid"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
<label>اسم الدواء<input name="name" required></label><label>التصنيف<input name="category"></label><label>الكمية<input type="number" min="0" name="quantity" required></label><label>سعر الوحدة<input type="number" step=".01" min="0" name="unit_price" required></label><label>تاريخ الانتهاء<input type="date" name="expiry_date"></label><div class="form-actions"><button class="btn primary">إضافة للمخزون</button></div></form></div>
<div class="panel"><h2 class="section-heading"><span>المخزون الحالي</span><span class="section-count"><?= count($rows) ?> سجل</span></h2><div class="table-wrap" role="region" tabindex="0" aria-label="المخزون الحالي"><table><tr><th>الدواء</th><th>التصنيف</th><th>الكمية</th><th>سعر الوحدة</th><th>الانتهاء</th></tr><?php table_empty_state($rows, 5, 'لا توجد سجلات حتى الآن. يمكنك إضافة سجل من النموذج أعلاه.'); ?><?php foreach($rows as $r): ?><tr><td><?= e($r['name']) ?></td><td><?= e($r['category']) ?></td><td><span class="stock-quantity<?= (int)$r['quantity'] <= 10 ? ' stock-low' : '' ?>"><?= (int)$r['quantity'] ?><?= (int)$r['quantity'] <= 10 ? ' · منخفض' : '' ?></span></td><td><?= money($r['unit_price']) ?></td><td><?= e($r['expiry_date']) ?></td></tr><?php endforeach; ?></table></div></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
