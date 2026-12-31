<?php
require_once __DIR__.'/../includes/functions.php'; require_role(hospital_module_roles('doctors'));
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    // Backward-compatible POST entry, but enforce a real account choice and the profile rules.
    try { hospital_save_doctor_profile($pdo,$_POST);flash('تم حفظ ملف الطبيب بنجاح.'); }
    catch(Throwable $e) {flash($e instanceof DomainException?$e->getMessage():operation_error($e,'تعذر حفظ الملف.'),'danger');}
    redirect('doctors/index.php');
}
$page_title='الطاقم الطبي';
$filter=table_param('specialty_id');
$specialties=hospital_staff_profile_options($pdo,'specialties');
$specialtyFilter='';
if ($filter==='unmapped') $specialtyFilter=" AND (d.specialty_id IS NULL OR sp.id IS NULL)";
elseif (preg_match('/^[1-9]\d{0,9}$/D',$filter) && in_array((int)$filter,array_map('intval',array_column($specialties,'id')),true)) $specialtyFilter=' AND d.specialty_id='.(int)$filter;
$doctors_table=paginate_table($pdo, "SELECT d.id,d.user_id,d.full_name,d.phone,d.email,d.consultation_fee,
 COALESCE(dep.name,'غير معيّن') department_name,
 COALESCE(sp.name,CASE WHEN d.specialization IS NOT NULL AND d.specialization<>'' THEN CONCAT(d.specialization,' — يحتاج مراجعة') ELSE 'غير معيّن' END) specialization,
 CASE WHEN d.user_id IS NULL THEN 'يحتاج ربطًا يدويًا' WHEN u.id IS NULL OR u.role<>'doctor' OR u.is_active<>1 THEN 'الحساب غير مؤهل' WHEN dep.id IS NULL OR sp.id IS NULL THEN 'يحتاج استكمال الملف' ELSE 'جاهز للحجز' END profile_status
 FROM doctors d LEFT JOIN departments dep ON dep.id=d.department_id AND dep.archived_at IS NULL
 LEFT JOIN specialties sp ON sp.id=d.specialty_id AND sp.archived_at IS NULL
 LEFT JOIN users u ON u.id=d.user_id AND u.archived_at IS NULL
 WHERE d.archived_at IS NULL".$specialtyFilter, ['id'=>'#','department_name'=>'القسم','full_name'=>'اسم الطبيب','specialization'=>'التخصص','profile_status'=>'حالة الملف','phone'=>'الهاتف','email'=>'البريد الإلكتروني','consultation_fee'=>'رسوم المعاينة','__actions'=>'الإجراءات'], 'doctors', 'سجلات الأطباء', ['id'=>'desc']);
$rows=$doctors_table['rows'];
$admin=($_SESSION['role']==='admin');
$staffSections=['nurse'=>'الممرضون','physician_assistant'=>'مساعدو الأطباء','lab'=>'طاقم المختبر','pharmacist'=>'طاقم الصيدلية'];
require __DIR__.'/../includes/header.php';
?>
<?php render_page_heading('الطاقم الطبي', 'إدارة ملفات الأطباء وطواقم الرعاية الصحية مع ربطها بحسابات الدخول.', 'doctors', ['label'=>'إضافة طبيب', 'path'=>'doctors/create.php']); ?>
<?php if($admin):?>
<div class="stats">
<div class="stat"><span>سجلات الأطباء</span><strong><?=(int)$pdo->query('SELECT COUNT(*) FROM doctors WHERE archived_at IS NULL')->fetchColumn()?></strong></div>
<?php foreach($staffSections as $role=>$label): $s=$pdo->prepare("SELECT COUNT(*) FROM staff_profiles s JOIN users u ON u.id=s.user_id WHERE u.role=? AND u.archived_at IS NULL AND s.archived_at IS NULL");$s->execute([$role]);?>
<a class="stat" href="#staff-<?=e($role)?>"><span><?=e($label)?></span><strong><?=(int)$s->fetchColumn()?></strong></a>
<?php endforeach;?>
<a class="stat" href="<?=e(BASE_URL.'/departments/index.php')?>"><span>إدارة الأقسام</span><strong><?=(int)$pdo->query('SELECT COUNT(*) FROM departments WHERE archived_at IS NULL')->fetchColumn()?></strong></a>
</div>
<?php endif;?>
<div class="panel">
<h2 class="section-heading"><span>الأطباء</span><span class="section-count"><?=$doctors_table['filtered']?> سجل</span></h2>
<form method="get" class="table-tools" aria-label="تصفية التخصص"><label>التخصص <select name="specialty_id"><option value="">جميع التخصصات</option><option value="unmapped"<?=$filter==='unmapped'?' selected':''?>>تخصصات تحتاج مراجعة</option><?php foreach($specialties as $sp):?><option value="<?=e($sp['id'])?>"<?= (string)$sp['id']===$filter?' selected':''?>><?=e($sp['name'])?></option><?php endforeach;?></select></label><button class="btn small">تصفية</button></form>
<?php render_table_controls($doctors_table); ?>
<div class="table-wrap" id="<?=e($doctors_table['id'])?>" role="region" tabindex="0" aria-label="سجلات الأطباء"><table><?php render_table_header($doctors_table);?><tbody>
<?php table_empty_state($rows,9,'لا توجد سجلات مطابقة. عند إنشاء حساب طبيب سيظهر هنا لاستكمال الملف.'); ?>
<?php foreach($rows as $r):?><tr>
<td><?=(int)$r['id']?></td><td><?=e($r['department_name'])?></td><td><?=e($r['full_name'])?></td><td><?=e($r['specialization'])?></td><td><?=e($r['profile_status'])?></td><td><?=e($r['phone'])?></td><td><?=e($r['email'])?></td><td><?=money($r['consultation_fee'])?></td><td><?php render_record_actions('doctors',(int)$r['id']);?></td></tr><?php endforeach;?>
</tbody></table></div><?php render_table_pagination($doctors_table);?>
</div>
<?php if($admin): foreach($staffSections as $role=>$label):?>
<div class="panel" id="staff-<?=e($role)?>"><h2 class="section-heading"><span><?=e($label)?></span><?php if(in_array($role,['nurse','physician_assistant'],true)):?><a class="btn small primary" href="<?=e(BASE_URL.'/doctors/staff-create.php?role='.$role)?>">إضافة <?=e(display_label($role))?></a><?php endif;?></h2>
<?php
// Static role keys come exclusively from the application-owned map.
$roleSql=$pdo->quote($role);
$table=paginate_table($pdo,"SELECT s.id,u.full_name,u.username,u.is_active,COALESCE(dep.name,'غير معيّن') department_name
 FROM staff_profiles s JOIN users u ON u.id=s.user_id
 LEFT JOIN departments dep ON dep.id=s.department_id AND dep.archived_at IS NULL
 WHERE s.archived_at IS NULL AND u.archived_at IS NULL AND u.role=$roleSql",
 ['full_name'=>'الاسم','username'=>'اسم الحساب','department_name'=>'القسم','is_active'=>'حالة الحساب','__actions'=>'الإجراءات'],
 str_replace('_','',$role),$label,['id'=>'desc']);
render_table_controls($table);?>
<div class="table-wrap" id="<?=e($table['id'])?>" role="region" aria-label="<?=e($label)?>" tabindex="0"><table><?php render_table_header($table);?><tbody>
<?php table_empty_state($table['rows'],5,'لا توجد ملفات ضمن هذه الفئة. أضف حسابًا من إدارة المستخدمين.');foreach($table['rows'] as $r):?>
<tr><td><?=e($r['full_name'])?></td><td><?=e($r['username'])?></td><td><?=e($r['department_name'])?></td><td><?=status_badge($r['is_active']?'active':'inactive')?></td><td><a class="btn small" href="<?=e(BASE_URL.'/doctors/staff.php?id='.(int)$r['id'])?>">إدارة الملف</a></td></tr>
<?php endforeach;?></tbody></table></div><?php render_table_pagination($table);?>
</div>
<?php endforeach; endif; require __DIR__.'/../includes/footer.php';?>
