<?php
require_once __DIR__.'/functions.php';
require_once __DIR__.'/rooms.php';
require_once __DIR__.'/patient_team_view.php';
$definitions=create_definitions();if(!isset($create_module,$definitions[$create_module]))show_error_page(404);$definition=$definitions[$create_module];require_role($definition['roles']);
$fields=$definition['fields'];$values=recovery_values($create_module.'/create.php');$page_title=$definition['title'];
$return=$create_module.'/'.($create_module==='auth'?'users.php':'index.php');$action=['laboratory'=>'request','admissions'=>'admit','billing'=>'invoice'][$create_module]??null;
require __DIR__.'/header.php';
?>
<div class="form-page"><?php render_page_heading($page_title,'أدخل البيانات المطلوبة ثم احفظ السجل.',$create_module,['label'=>'العودة إلى القائمة','path'=>$return,'secondary'=>true]);?>
<div class="panel"><h2>بيانات السجل</h2><form method="post" action="<?= e(BASE_URL.'/'.$return) ?>" class="form-grid">
<input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>"><?php if($action):?><input type="hidden" name="action" value="<?= e($action) ?>"><?php endif;?>
<?php foreach($fields as $field=>$spec):$value=$spec[1]==='password'?'':($values[$field]??'');?>
<label><?= e($spec[0]) ?>
<?php if($spec[1]==='reference'||$spec[1]==='enum'):
    if($spec[1]==='reference'){
        if($spec[2]==='rooms') $options=array_column(hospital_room_options($pdo),'label','id');
        else {
            $rows=$pdo->query('SELECT * FROM '.managed_table_sql($spec[2]).' WHERE archived_at IS NULL ORDER BY '.$spec[3].',id')->fetchAll();$options=[];
            foreach($rows as $row)$options[$row['id']]=($spec[2]==='patients'?$row['patient_number'].' — ':'').$row[$spec[3]];
        }
    }else $options=$spec[2];?>
<select name="<?= e($field) ?>" required><option value="">اختر</option><?php foreach($options as $key=>$label):?><option value="<?= e($key) ?>"<?= (string)$value===(string)$key?' selected':'' ?>><?= e($label) ?></option><?php endforeach;?></select>
<?php elseif($spec[1]==='textarea'):?><textarea name="<?= e($field) ?>" rows="4"<?= ($spec[3]??false)?' required':'' ?>><?= e($value) ?></textarea>
<?php else:$type=in_array($spec[1],['money','integer'],true)?'number':$spec[1];?>
<input type="<?= e($type) ?>" name="<?= e($field) ?>" value="<?= e($value) ?>"<?php if(in_array($spec[1],['money','integer'],true)):?> min="0" max="<?= $spec[1]==='money'?'99999999.99':'2147483647' ?>" step="<?= $spec[1]==='money'?'0.01':'1' ?>"<?php elseif(in_array($spec[1],['text','email','password'],true)):?> maxlength="<?= (int)$spec[2] ?>"<?= ($spec[3]??false)?' required':'' ?><?php elseif($spec[1]==='time'||($spec[1]==='date'&&$spec[2])):?> required<?php endif;?><?= $spec[1]==='password'?' minlength="12" autocomplete="new-password"':'' ?>>
<?php endif;?></label><?php endforeach;?>
<?php if($create_module==='patients'&&($_SESSION['role']??'')==='doctor'):?>
<?php $teamDoctor=hospital_active_doctor($pdo,(int)$_SESSION['user_id']);if(!$teamDoctor):?><p class="alert danger">حساب الطبيب غير مكتمل. اطلب من الإدارة استكماله قبل إضافة المريض.</p><?php else:patient_team_render_fields($pdo,(int)$teamDoctor['id']);endif;?>
<?php endif;?>
<?php if($create_module==='auth'):?><p class="field-hint wide">كلمة المرور: 12 حرفًا على الأقل، مع حرف كبير وصغير ورقم ورمز. لا تُحفظ كلمة المرور عند فشل النموذج؛ أعد إدخالها.</p><?php endif;?>
<div class="form-actions"><button class="btn primary">حفظ السجل</button><a class="btn" href="<?= e(BASE_URL.'/'.$return) ?>">إلغاء والعودة</a></div></form></div></div>
<?php require __DIR__.'/footer.php';?>
