<?php
require_once __DIR__.'/../includes/functions.php'; require_role(['admin','accountant']);
$page_title='التقارير';require __DIR__.'/../includes/header.php';
$monthly=$pdo->query("SELECT DATE_FORMAT(invoice_date,'%Y-%m') month,COUNT(*) invoices,SUM(total_amount) total,SUM(paid_amount) paid FROM invoices GROUP BY DATE_FORMAT(invoice_date,'%Y-%m') ORDER BY month DESC LIMIT 12")->fetchAll();
$low=$pdo->query('SELECT name,quantity,expiry_date FROM medicines WHERE quantity<=10 OR (expiry_date IS NOT NULL AND expiry_date<=DATE_ADD(CURDATE(),INTERVAL 90 DAY)) ORDER BY quantity ASC')->fetchAll();
?>
<h1>التقارير والإحصائيات</h1><div class="panel"><h2>ملخص الفواتير الشهري</h2><div class="table-wrap"><table><tr><th>الشهر</th><th>عدد الفواتير</th><th>الإجمالي</th><th>المحصّل</th></tr><?php foreach($monthly as $r): ?><tr><td><?= e($r['month']) ?></td><td><?= (int)$r['invoices'] ?></td><td><?= money($r['total']) ?></td><td><?= money($r['paid']) ?></td></tr><?php endforeach; ?></table></div></div>
<div class="panel"><h2>تنبيهات المخزون وقرب انتهاء الصلاحية</h2><div class="table-wrap"><table><tr><th>الدواء</th><th>الكمية</th><th>تاريخ الانتهاء</th></tr><?php foreach($low as $r): ?><tr><td><?= e($r['name']) ?></td><td><?= (int)$r['quantity'] ?></td><td><?= e($r['expiry_date']) ?></td></tr><?php endforeach; ?></table></div></div>
<?php require __DIR__.'/../includes/footer.php'; ?>
