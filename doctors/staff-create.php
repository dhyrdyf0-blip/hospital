<?php
require_once __DIR__.'/../includes/functions.php';
require_once __DIR__.'/../includes/clinical_staff.php';
require_once __DIR__.'/../includes/clinical_staff_admin_form.php';
require_role(['admin']);
$role=is_string($_GET['role']??null)?$_GET['role']:'';
if(!in_array($role,clinical_staff_roles(),true))render_error(400,'الدور غير متاح','اختر ممرضًا أو مساعد طبيب من الطاقم الطبي.');
$departments=hospital_staff_profile_options($pdo,'departments');$doctors=hospital_eligible_doctors($pdo);
$error='';$fullName='';$username='';$department=null;$selected=[];
if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    try{
        $fullName=hospital_staff_text($_POST,'full_name',150);$username=hospital_staff_text($_POST,'username',80);
        $department=clinical_staff_id($_POST['department_id']??'')?:null;
        if(is_array($_POST['doctor_ids']??null))$selected=array_map('clinical_staff_id',array_slice($_POST['doctor_ids'],0,200));
        $values=validate_form_fields($pdo,create_definitions()['auth']['fields'],[
            'full_name'=>$fullName,'username'=>$username,'password'=>$_POST['password']??'','role'=>$role]);
        $pdo->beginTransaction();
        $pdo->prepare('INSERT INTO users(full_name,username,password,role) VALUES(?,?,?,?)')->execute([$values['full_name'],$values['username'],password_hash($values['password'],PASSWORD_DEFAULT),$role]);
        $userId=(int)$pdo->lastInsertId();audit_mutation($pdo,'create','users',$userId);
        hospital_sync_staff_account($pdo,$userId);
        $s=$pdo->prepare('SELECT id FROM staff_profiles WHERE user_id=?');$s->execute([$userId]);$profileId=(int)$s->fetchColumn();
        clinical_staff_save_assignments($pdo,$profileId,$_POST);
        $pdo->commit();flash('تم إنشاء حساب وملف '.display_label($role).' وربط الأطباء.');redirect('doctors/index.php#staff-'.$role);
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();$error=$e instanceof DomainException?$e->getMessage():operation_error($e,'تعذر إنشاء الحساب؛ تحقق من اسم المستخدم والبيانات.');}
}
$page_title='إضافة '.display_label($role);require __DIR__.'/../includes/header.php';?>
<div class="form-page"><?php render_page_heading($page_title,'إنشاء حساب دخول وملف طاقم مرتبط بالقسم والأطباء.','doctors',['label'=>'العودة إلى الطاقم الطبي','path'=>'doctors/index.php','secondary'=>true]);?>
<div class="panel"><?php if($error):?><div class="alert danger" role="alert"><?=e($error)?></div><?php endif;?>
<form method="post" class="form-grid"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>">
<label>الاسم الكامل<input name="full_name" maxlength="150" required value="<?=e($fullName)?>"></label>
<label>اسم المستخدم<input name="username" maxlength="80" required autocomplete="off" value="<?=e($username)?>"></label>
<label>رقم التواصل<input type="tel" name="contact_phone" maxlength="30"></label>
<label>كلمة المرور<input type="password" name="password" required minlength="12" maxlength="72" autocomplete="new-password"></label>
<p>استخدم 12 حرفًا على الأقل مع حرف كبير وصغير ورقم ورمز.</p>
<?php clinical_staff_render_assignments($departments,$doctors,$department,$selected);?>
<div class="form-actions"><button class="btn primary">إضافة وربط الحساب</button><a class="btn" href="<?=e(BASE_URL.'/doctors/index.php')?>">إلغاء</a></div></form></div></div>
<?php require __DIR__.'/../includes/footer.php';?>
