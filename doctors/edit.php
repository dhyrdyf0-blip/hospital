<?php
require_once __DIR__.'/../includes/functions.php';require_role(hospital_module_roles('doctors'));
$id=filter_var($_GET['id']??'',FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
$s=$pdo->prepare('SELECT * FROM doctors WHERE archived_at IS NULL AND id=?');$s->execute([$id?:0]);$doctor_record=$s->fetch();
if (!$doctor_record) render_error(404,'السجل غير موجود','تحقق من السجل ثم عد إلى القائمة.');
require __DIR__.'/../includes/doctor_profile_form.php';
