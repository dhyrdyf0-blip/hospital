<?php
require_once __DIR__.'/../includes/functions.php';require_role(['admin']);
$modules=managed_modules();$module=is_string($_GET['module']??null)?$_GET['module']:'patients';
if(!isset($modules[$module]))show_error_page(404);$table=$modules[$module];$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();$id=filter_var($_POST['id']??'',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
    try{if(!$id)throw new DomainException('رقم السجل غير صالح.');archive_record($pdo,$table,$id,true);flash('تمت استعادة السجل.');redirect('admin/archive.php?module='.$module);}
    catch(Throwable $e){$error=$e instanceof DomainException?$e->getMessage():operation_error($e,'تعذرت الاستعادة.');}
}
$page_title='الأرشيف والاستعادة';require __DIR__.'/../includes/header.php';
$display=['patients'=>"CONCAT(patient_number,' — ',full_name)",'doctors'=>'full_name','departments'=>'name','appointments'=>"CONCAT(appointment_date,' ',appointment_time,' — #',patient_id)",'medical_records'=>"CONCAT(record_date,' — #',patient_id)",'laboratory'=>"CONCAT(request_date,' — #',patient_id)",'pharmacy'=>'name','admissions'=>"CONCAT(admission_date,' — #',patient_id)",'billing'=>"CONCAT('#',id,' — ',total_amount)",'auth'=>"CONCAT(username,' — ',full_name)",'staff_profiles'=>"CONCAT('حساب #',user_id)",'specialties'=>'name','visits'=>"CONCAT('موعد #',appointment_id,' — ',started_at)"][$module];
$grid=paginate_table($pdo,"SELECT id,$display AS label,archived_at,archived_by FROM `$table` WHERE archived_at IS NOT NULL",['id'=>'رقم السجل','label'=>'التعريف','archived_at'=>'وقت الأرشفة','archived_by'=>'المنفذ','__actions'=>'الإجراءات'],'archive','السجلات المؤرشفة',['id'=>'desc']);
$labels=['patients'=>'المرضى','doctors'=>'الأطباء','departments'=>'الأقسام','appointments'=>'المواعيد','medical_records'=>'السجلات الطبية','laboratory'=>'المختبر','pharmacy'=>'الصيدلية','admissions'=>'التنويم','billing'=>'الفواتير','auth'=>'المستخدمون','staff_profiles'=>'ملفات الطاقم','specialties'=>'التخصصات','visits'=>'الزيارات'];
?>
<div class="panel"><h1><?= e($page_title) ?></h1><p>اختر القسم ثم أكد استعادة السجل. استعد السجلات المرتبطة أولًا، والغرفة يجب أن تكون متاحة لاستعادة تنويم قائم.</p>
<nav class="row-actions" aria-label="أقسام الأرشيف"><?php foreach($labels as $key=>$label):?><a class="btn small" href="?module=<?= e($key) ?>"<?= $module===$key?' aria-current="page"':'' ?>><?= e($label) ?></a><?php endforeach;?></nav>
<?php if($error):?><div class="alert danger" role="alert"><?= e($error) ?></div><?php endif;?>
<?php render_table_controls($grid);?><div class="table-wrap" tabindex="0" aria-label="الأرشيف"><table><?php render_table_header($grid);?><tbody><?php table_empty_state($grid['rows'],5,'لا توجد سجلات مؤرشفة في هذا القسم.');foreach($grid['rows'] as $row):?><tr><td><?= (int)$row['id'] ?></td><td><?= e($row['label']) ?></td><td><?= e($row['archived_at']) ?></td><td><?= e($row['archived_by']) ?></td><td><form method="post" class="inline-form" data-confirm="استعادة هذا السجل؟"><input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><input type="hidden" name="id" value="<?= (int)$row['id'] ?>"><button class="btn small">استعادة السجل <?= (int)$row['id'] ?></button></form></td></tr><?php endforeach;?></tbody></table></div><?php render_table_pagination($grid);?></div>
<?php require __DIR__.'/../includes/footer.php';?>
