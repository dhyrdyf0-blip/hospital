<?php
require_once __DIR__.'/../includes/functions.php';require_once __DIR__.'/../includes/backups.php';require_role(['admin']);
$error='';$directoryReady=true;
try{backup_directory();}catch(Throwable $e){$directoryReady=false;$error=operation_error($e,'تعذر الوصول إلى المجلد الخاص للنسخ الاحتياطية.');}
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    try{
        if(!$directoryReady)throw new DomainException('مجلد النسخ غير متاح.');
        $action=is_string($_POST['action']??null)?$_POST['action']:'';
        if($action==='create'){$name=create_database_backup($pdo);flash('تم إنشاء النسخة الاحتياطية.');redirect('admin/backups.php');}
        $name=is_string($_POST['name']??null)?$_POST['name']:'';
        if($action==='download'){
            $path=backup_path($name);if(!is_file($path))throw new DomainException('النسخة غير موجودة.');
            header('Content-Type: application/json');header('Content-Disposition: attachment; filename="'.$name.'"');header('X-Content-Type-Options: nosniff');readfile($path);exit;
        }
        if($action!=='restore')throw new DomainException('العملية غير صالحة.');
        if(($_POST['confirmation']??'')!=='استعادة')throw new DomainException('اكتب كلمة استعادة لتأكيد استبدال البيانات.');
        $password=is_string($_POST['current_password']??null)?$_POST['current_password']:'';
        $s=$pdo->prepare('SELECT username FROM `users` WHERE archived_at IS NULL AND (id=?)');$s->execute([$_SESSION['user_id']]);$username=$s->fetchColumn();
        if(!$username||strlen($password)>4096||str_contains($password,"\0"))throw new DomainException('كلمة مرور المدير غير صحيحة.');
        $reauthentication=authenticate_user($pdo,$username,$password);
        if($reauthentication['retry_after']>0)throw new DomainException('محاولات تحقق كثيرة. انتظر انتهاء الحظر المؤقت.');
        if(!$reauthentication['account'])throw new DomainException('كلمة مرور المدير غير صحيحة.');
        if(isset($_FILES['backup'])&&($_FILES['backup']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){
            $file=$_FILES['backup'];if(($file['error']??-1)!==UPLOAD_ERR_OK||!is_string($file['tmp_name']??null)||!is_uploaded_file($file['tmp_name'])||($file['size']??0)>16*1024*1024)throw new DomainException('تعذر رفع النسخة أو تجاوزت الحجم المسموح.');$path=$file['tmp_name'];
        }else{$path=backup_path($name);if(!is_file($path))throw new DomainException('اختر نسخة موجودة أو ارفع نسخة موقّعة.');}
        if(filesize($path)>16*1024*1024)throw new DomainException('حجم النسخة أكبر من الحد المسموح.');
        $contents=file_get_contents($path);$safety=restore_database_backup($pdo,$contents);reset_authentication();flash('تمت الاستعادة مع حفظ نسخة أمان. سجّل الدخول بحساب من النسخة المستعادة.');redirect('auth/login.php');
    }catch(Throwable $e){$error=$e instanceof DomainException?$e->getMessage():operation_error($e,'تعذرت عملية النسخ أو الاستعادة. لم تُعتمد تغييرات استعادة غير مكتملة.');}
}
$files=$directoryReady?(glob(backup_directory().'/backup-*.json')?:[]):[];rsort($files);
$page_title='النسخ الاحتياطي والاستعادة';require __DIR__.'/../includes/header.php';
?>
<div class="panel"><h1><?= e($page_title) ?></h1><p>النسخ محفوظة خارج مجلد الويب وتشمل البيانات النشطة والمؤرشفة. تحتوي بيانات حساسة وليست مشفرة؛ احفظ أي ملف تنزله في مكان خاص. سجل التدقيق الحالي لا يُستبدل عند الاستعادة.</p>
<?php if($error):?><div class="alert danger" role="alert"><?= e($error) ?></div><?php endif;?>
<form method="post" class="form-grid"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="create"><div class="form-actions"><button class="btn primary"<?= !$directoryReady?' disabled':'' ?>>إنشاء نسخة احتياطية الآن</button></div></form>
<h2>النسخ المحفوظة</h2><?php if(!$files):?><p>لا توجد نسخ محفوظة.</p><?php endif;foreach(array_slice($files,0,50) as $file):$name=basename($file);?>
<form method="post" class="row-actions"><span dir="ltr" class="backup-filename"><?= e($name) ?></span><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="download"><input type="hidden" name="name" value="<?= e($name) ?>"><button class="btn small">تنزيل</button></form><?php endforeach;?></div>
<div class="panel"><h2>استعادة قاعدة البيانات</h2><p class="alert danger">الاستعادة تستبدل البيانات الحالية ببيانات النسخة وتُنهي جميع الجلسات. ستُنشأ نسخة أمان تلقائيًا قبل الاستبدال. تُقبل فقط نسخ هذا التثبيت الموقّعة، وليس ملفات SQL.</p>
<form method="post" enctype="multipart/form-data" class="form-grid" data-confirm="هل تريد استبدال البيانات الحالية بالنسخة المختارة؟">
<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="action" value="restore">
<label>نسخة محفوظة<select name="name"><option value="">اختر نسخة</option><?php foreach($files as $file):?><option value="<?= e(basename($file)) ?>"><?= e(basename($file)) ?></option><?php endforeach;?></select></label>
<label>أو ارفع نسخة موقّعة<input type="file" name="backup" accept=".json,application/json"><span class="field-hint">الحد الأقصى 16 ميغابايت، ضمن حد رفع الملفات في إعدادات PHP.</span></label>
<label>كلمة مرور المدير الحالية<input type="password" name="current_password" autocomplete="current-password" required></label><label>اكتب استعادة للتأكيد<input name="confirmation" required autocomplete="off"></label>
<div class="form-actions"><button class="btn danger"<?= !$directoryReady?' disabled':'' ?>>استعادة النسخة</button></div></form></div>
<?php require __DIR__.'/../includes/footer.php';?>
