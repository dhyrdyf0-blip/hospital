<?php
require_once __DIR__.'/functions.php';
require_role(['admin']);
$modules=managed_modules();
if (!isset($delete_module,$modules[$delete_module])) show_error_page(404);
if (!in_array($_SERVER['REQUEST_METHOD'],['GET','POST'],true)) {header('Allow: GET, POST');show_error_page(405);}
$table=$modules[$delete_module];
$id=filter_var($_GET['id'] ?? '',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$s=$pdo->prepare("SELECT * FROM `$table` WHERE archived_at IS NULL AND id=?");$s->execute([$id?:0]);$record=$s->fetch();
if (!$record) render_error(404,'السجل غير موجود','تحقق من السجل أو راجع الأرشيف.');
if ($table==='users' && (int)$id===(int)$_SESSION['user_id']) render_error(409,'لا يمكن أرشفة حسابك الحالي','استخدم صفحة الحساب لتحديث بياناته.');
$return_path=$delete_module.'/'.($delete_module==='auth'?'users.php':'index.php');
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    try {archive_record($pdo,$table,(int)$id);flash('تمت أرشفة السجل. يمكن للمدير استعادته من الأرشيف.');redirect($return_path);}
    catch(Throwable $e){$error=$e instanceof DomainException?$e->getMessage():operation_error($e,'تعذرت الأرشفة.');}
}
$page_title='أرشفة السجل';require __DIR__.'/header.php';
?>
<div class="form-page">
<?php render_page_heading($page_title,'راجع السجل قبل تأكيد الأرشفة.',$delete_module,['label'=>'العودة إلى القائمة','path'=>$return_path,'secondary'=>true]); ?>
<div class="panel"><h2>تأكيد الأرشفة</h2>
<?php if($error):?><div class="alert danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<dl class="record-summary"><div><dt>رقم السجل</dt><dd><?= (int)$id ?></dd></div><div><dt>التعريف</dt><dd><?= e($record['full_name']??$record['name']??$record['patient_number']??('#'.$id)) ?></dd></div></dl>
<p>سيُخفى السجل من القوائم والاختيارات، مع الاحتفاظ ببياناته وإمكانية استعادته من الأرشيف. السجلات المرتبطة ببيانات نشطة والفواتير المدفوعة محمية من الأرشفة.</p>
<form method="post" class="form-grid"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><div class="form-actions"><button class="btn danger">تأكيد الأرشفة</button><a class="btn" href="<?= e(BASE_URL.'/'.$return_path) ?>">إلغاء والعودة</a></div></form></div></div>
<?php require __DIR__.'/footer.php'; ?>
