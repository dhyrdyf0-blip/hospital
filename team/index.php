<?php
require_once __DIR__.'/../includes/functions.php';require_once __DIR__.'/../includes/patient_team.php';
require_role(['doctor']);try{$doctor=patient_team_doctor($pdo);}catch(DomainException $e){render_error(403,'فريق الطبيب غير متاح',$e->getMessage());}
$team=patient_team_members($pdo,(int)$doctor['id']);$page_title='فريقي';require __DIR__.'/../includes/header.php';?>
<?php render_page_heading($page_title,'أعضاء فريق الرعاية المرتبطون فعليًا بحسابك وقسمك.','doctors');?>
<div class="panel"><h2>أعضاء الفريق</h2><div class="table-wrap"><table><thead><tr><th>الاسم</th><th>الدور</th><th>القسم</th><th>رقم التواصل</th><th>الحالة</th><th>مسؤولياته وصلاحياته</th><th>عدد المرضى المكلّف بهم</th></tr></thead><tbody>
<?php table_empty_state($team,7,'لا يوجد أعضاء مرتبطون بفريقك. اطلب من الإدارة تعيينهم.');foreach($team as $m):?><tr><td><?=e($m['full_name'])?></td><td><?=e(display_label($m['role']))?></td><td><?=e($m['department']??'غير معيّن')?></td><td><?=e($m['contact_phone']??'غير معيّن')?></td><td><?=status_badge($m['is_active']?'active':'inactive')?></td><td><?=e(patient_team_responsibilities($m['role']))?> التشخيص والوصفة للقراءة فقط؛ لا صلاحيات مالية. <?=!$m['is_active']?'الوصول موقوف.':''?></td><td><?=(int)$m['patient_count']?></td></tr><?php endforeach;?></tbody></table></div></div>
<?php require __DIR__.'/../includes/footer.php';?>
