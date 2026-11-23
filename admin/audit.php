<?php
require_once __DIR__.'/../includes/functions.php';require_role(['admin']);$page_title='سجل تدقيق العمليات';require __DIR__.'/../includes/header.php';
$grid=paginate_table($pdo,'SELECT * FROM audit_events',['id'=>'الرقم','actor_id'=>'معرف المنفذ','actor_name'=>'المنفذ','action'=>'العملية','entity'=>'الجدول','record_id'=>'رقم السجل','occurred_at'=>'الوقت'],'audit','سجل التدقيق',['id'=>'desc']);
$actions=['create'=>'إضافة','update'=>'تعديل','archive'=>'أرشفة','restore'=>'استعادة','delete'=>'حذف تقني','backup'=>'نسخ احتياطي','restore_database'=>'استعادة قاعدة البيانات'];
?>
<div class="panel"><h1><?= e($page_title) ?></h1><p>سجل للقراءة فقط يوضح المنفذ والعملية والسجل والوقت، دون محتوى البيانات الطبية أو كلمات المرور. العمليات المنفذة مباشرة في قاعدة البيانات قد تظهر دون اسم منفذ.</p>
<?php render_table_controls($grid);?><div class="table-wrap" tabindex="0" aria-label="سجل التدقيق"><table><?php render_table_header($grid);?><tbody><?php table_empty_state($grid['rows'],7,'لا توجد عمليات مسجلة بعد.');foreach($grid['rows'] as $row):?><tr><td><?= (int)$row['id'] ?></td><td><?= e($row['actor_id']) ?></td><td><?= e($row['actor_name']??'غير محدد') ?></td><td><?= e($actions[$row['action']]??$row['action']) ?></td><td><?= e($row['entity']) ?></td><td><?= e($row['record_id']) ?></td><td><?= e($row['occurred_at']) ?></td></tr><?php endforeach;?></tbody></table></div><?php render_table_pagination($grid);?></div>
<?php require __DIR__.'/../includes/footer.php';?>
