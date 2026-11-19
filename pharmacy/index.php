<?php
require_once __DIR__.'/../includes/functions.php'; require_role(['admin','pharmacist']);
if ($_SERVER['REQUEST_METHOD']==='POST') {
 verify_csrf(); $s=$pdo->prepare('INSERT INTO medicines(name,category,quantity,unit_price,expiry_date) VALUES(?,?,?,?,?)');
 try{$s->execute([trim($_POST['name']),trim($_POST['category']),max(0,(int)$_POST['quantity']),(float)$_POST['unit_price'],$_POST['expiry_date']?:null]);flash('تمت إضافة الدواء للمخزون.');}catch(PDOException $e){ $operation_exception = $e; flash(operation_error($operation_exception, 'تعذر الحفظ.'),'danger');} redirect('pharmacy/index.php');
}
$page_title='الصيدلية'; require __DIR__.'/../includes/header.php'; $pharmacy_table=paginate_table($pdo, 'SELECT * FROM medicines', ['name'=>'الدواء','category'=>'التصنيف','quantity'=>'الكمية','unit_price'=>'سعر الوحدة','expiry_date'=>'الانتهاء','__actions'=>'الإجراءات'], 'pharmacy', 'المخزون', ['name'=>'asc','id'=>'asc']);
$rows=$pharmacy_table['rows'];
?>
<?php render_page_heading('الصيدلية وإدارة المخزون', 'الأدوية والكميات والأسعار وتواريخ الصلاحية.', 'pharmacy', ['label'=>'إضافة دواء', 'path'=>'pharmacy/create.php']); ?>
<div class="panel"><h2 class="section-heading"><span>المخزون الحالي</span><span class="section-count"><?= $pharmacy_table['filtered'] ?> سجل</span></h2><?php render_table_controls($pharmacy_table); ?><div class="table-wrap" id="<?= e($pharmacy_table['id']) ?>" role="region" tabindex="0" aria-label="المخزون الحالي"><table><?php render_table_header($pharmacy_table); ?><tbody><?php table_empty_state($rows, 6, 'لا توجد سجلات حتى الآن. استخدم زر «إضافة دواء» أعلى الصفحة للبدء.'); ?><?php foreach($rows as $r): ?><tr><td><?= e($r['name']) ?></td><td><?= e($r['category']) ?></td><td><span class="stock-quantity<?= (int)$r['quantity'] <= 10 ? ' stock-low' : '' ?>"><?= (int)$r['quantity'] ?><?= (int)$r['quantity'] <= 10 ? ' · منخفض' : '' ?></span></td><td><?= money($r['unit_price']) ?></td><td><?= e($r['expiry_date']) ?></td><td><?php render_record_edit_link('pharmacy', (int)$r['id']); ?></td></tr><?php endforeach; ?></tbody></table></div><?php render_table_pagination($pharmacy_table); ?></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
