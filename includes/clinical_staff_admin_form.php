<?php
declare(strict_types=1);
function clinical_staff_render_assignments(array $departments,array $doctors,?int $department,array $selected,bool $required=true): void {
    $names=array_column($departments,'name','id');
    ?><label>القسم<select name="department_id"<?= $required?' required':''?>><option value="">غير معيّن</option><?php foreach($departments as $dep):?><option value="<?=e($dep['id'])?>"<?= (int)$dep['id']===$department?' selected':''?>><?=e($dep['name'])?></option><?php endforeach;?></select></label>
    <?php if($required):?><fieldset class="wide"><legend>الأطباء المرتبطون بالموظف (واحد أو أكثر)</legend>
    <p class="field-hint">اختر أطباء فعالين من القسم المحدد. لا تمنح التعيينات القديمة أو غير الفعالة صلاحية وصول.</p>
    <?php foreach($doctors as $doctor):?><label><input type="checkbox" name="doctor_ids[]" value="<?=e($doctor['id'])?>"<?=in_array((int)$doctor['id'],$selected,true)?' checked':''?>><?=e($doctor['full_name'].' — '.($names[$doctor['department_id']]??'غير معيّن'))?></label><?php endforeach;?>
    <?php if(!$doctors):?><p>لا يوجد طبيب مكتمل وفعال. أكمل ملفات الأطباء أولًا.</p><?php endif;?></fieldset><?php endif;
}
