<?php
declare(strict_types=1);
function clinical_staff_render_nursing(array $entries): void {?>
<div class="panel"><h2>العلامات الحيوية وملاحظات التمريض</h2><div class="table-wrap"><table><thead><tr>
<th>وقت التسجيل</th><th>الممرض</th><th>الحرارة °C</th><th>النبض /د</th><th>التنفس /د</th><th>ضغط الدم</th><th>تشبع الأكسجين %</th><th>الملاحظات</th></tr></thead><tbody>
<?php table_empty_state($entries,8,'لا توجد قيود تمريضية لهذا الموعد.');foreach($entries as $r):?><tr>
<td><?=e($r['recorded_at'])?></td><td><?=e($r['author'])?></td><td><?=e($r['temperature']??'—')?></td><td><?=e($r['pulse']??'—')?></td><td><?=e($r['respiratory_rate']??'—')?></td>
<td><?=e($r['bp_systolic']===null?'—':$r['bp_systolic'].'/'.$r['bp_diastolic'])?></td><td><?=e($r['oxygen_saturation']??'—')?></td><td><?=e($r['notes'])?></td></tr><?php endforeach;?></tbody></table></div></div>
<?php }
function clinical_staff_render_preparations(array $entries): void {?>
<div class="panel"><h2>تجهيزات ملف الزيارة</h2><div class="table-wrap"><table><thead><tr><th>وقت التسجيل</th><th>المساعد</th><th>سبب الزيارة كما ذكره المريض</th><th>الأوراق</th><th>الملاحظات الإدارية</th></tr></thead><tbody>
<?php table_empty_state($entries,5,'لا توجد تجهيزات لهذا الموعد.');foreach($entries as $r):?><tr>
<td><?=e($r['recorded_at'])?></td><td><?=e($r['author'])?></td><td><?=e($r['patient_reason'])?></td><td><?=e($r['documents_ready']?'جاهزة':'غير جاهزة')?></td><td><?=e($r['notes'])?></td></tr><?php endforeach;?></tbody></table></div></div>
<?php }
