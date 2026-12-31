<?php
declare(strict_types=1);
require_once __DIR__.'/patient_team.php';

function patient_team_render_fields(PDO $pdo,int $doctorId,?int $patientId=null): void {
    $team=patient_team_members($pdo,$doctorId);$assigned=$patientId?patient_team_current($pdo,$patientId,$doctorId):null;
    ?><fieldset class="wide"><legend>الفريق المسؤول عن المريض (إلزامي للطبيب)</legend>
    <p class="field-hint">اختر ممرضًا ومساعد طبيب من فريقك الفعال. عند تغيير التكليف تنتقل المهام غير المنجزة للمسؤول الجديد وتبقى المهام المنجزة باسم منفذها.</p>
    <?php foreach(['nurse'=>'الممرض المسؤول','physician_assistant'=>'مساعد الطبيب المسؤول'] as $role=>$label):
        $field=patient_team_field($role);$options=array_filter($team,static fn($m)=>$m['role']===$role&&(int)$m['is_active']===1);?>
    <label><?=e($label)?><select name="<?=e($field)?>" required><option value="">اختر من فريقك</option>
    <?php foreach($options as $m):?><option value="<?=(int)$m['id']?>"<?=isset($assigned[$field])&&(int)$assigned[$field]===(int)$m['id']?' selected':''?>><?=e($m['full_name'])?></option><?php endforeach;?></select></label>
    <?php if(!$options):?><p class="alert danger">لا يوجد <?=e($label)?> فعال في فريقك. اطلب من المسؤول ربط عضو طاقم مكتمل أولًا.</p><?php endif;?>
    <?php endforeach;?><a class="btn small" href="<?=e(BASE_URL.'/team/index.php')?>">فريقي</a></fieldset><?php
}
function patient_team_render_tasks(array $tasks,bool $staffActions=false): void {
    $labels=patient_team_task_statuses();
    ?><div class="panel"><h2><?=$staffActions?'مهامي المطلوبة':'متابعة تعليمات الطبيب'?></h2>
    <div class="table-wrap"><table><thead><tr><th>رقم المهمة</th><th>الطبيب</th><th>التعليمات</th><th>المسؤول</th><th>الحالة</th><th>المنفذ</th><th>وقت التنفيذ</th><?php if($staffActions):?><th>الإجراء</th><?php endif;?></tr></thead><tbody>
    <?php table_empty_state($tasks,$staffActions?8:7,'لا توجد مهام في هذا النطاق.');foreach($tasks as $t):?><tr>
    <td><?=(int)$t['task_number']?> <small>سجل <?=(int)$t['medical_record_id']?></small></td><td><?=e($t['doctor'])?></td><td><?=nl2br(e($t['task_text']))?></td>
    <td><?=e($t['assignee'].' — '.display_label($t['assigned_role']))?></td><td><?=e($labels[$t['status']]??$t['status'])?><?php if($t['started_at']):?><div>بدء: <?=e($t['started_at'])?></div><?php endif;?></td>
    <td><?=e($t['executor']??'—')?></td><td><?=e($t['executed_at']??'—')?></td>
    <?php if($staffActions):?><td><?php if($t['status']!=='completed'):?><form method="post" action="<?=e(BASE_URL.'/clinical_staff/task.php')?>"><input type="hidden" name="csrf" value="<?=e(csrf_token())?>"><input type="hidden" name="task_id" value="<?=(int)$t['id']?>"><input type="hidden" name="status" value="<?=$t['status']==='new'?'in_progress':'completed'?>"><button type="submit" class="btn small primary"><?=$t['status']==='new'?'بدء التنفيذ':'تم التنفيذ'?></button></form><?php else:?><span>منجزة</span><?php endif;?></td><?php endif;?>
    </tr><?php endforeach;?></tbody></table></div></div><?php
}
