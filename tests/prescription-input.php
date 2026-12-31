<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') {http_response_code(403);exit;}
require __DIR__.'/../includes/prescriptions.php';
function check_rx_input($condition):void {if (!$condition)throw new RuntimeException('Prescription input assertion failed.');}
function reject_rx_input(array $post):void {
    try {hospital_rx_input($post);}catch(DomainException $e){return;}
    throw new RuntimeException('Malformed prescription input accepted.');
}
check_rx_input(hospital_rx_input(['rx_medicine'=>['2','','1'],'rx_quantity'=>['3','','5']])===[1=>5,2=>3]);
check_rx_input(hospital_rx_input(['rx_medicine'=>[''],'rx_quantity'=>['']])===[]);
foreach ([
    ['rx_medicine'=>['دواء'],'rx_quantity'=>['2']],
    ['rx_medicine'=>['1'],'rx_quantity'=>['0']],
    ['rx_medicine'=>['1'],'rx_quantity'=>['-2']],
    ['rx_medicine'=>['1'],'rx_quantity'=>['1.5']],
    ['rx_medicine'=>['1'],'rx_quantity'=>['2147483648']],
    ['rx_medicine'=>['1','1'],'rx_quantity'=>['3','2']],
    ['rx_medicine'=>['1'],'rx_quantity'=>[]],
    ['rx_medicine'=>['1'],'rx_quantity'=>['']],
    ['rx_medicine'=>[''],'rx_quantity'=>['2']],
    ['rx_medicine'=>[['1']],'rx_quantity'=>['2']],
    ['rx_medicine'=>[1=>'1'],'rx_quantity'=>['2']],
    ['rx_medicine'=>array_fill(0,21,'1'),'rx_quantity'=>array_fill(0,21,'1')],
] as $post) reject_rx_input($post);
echo "PASS: prescription item input (14 cases: positive IDs/integers, duplicates, incomplete and tampered arrays, blank rows).\n";

check_rx_input(hospital_rx_doses(['rx_medicine'=>['2','','1'],'rx_quantity'=>['3','','5'],'rx_dose'=>['تعليمات ب','','تعليمات أ']],true)===[2=>'تعليمات ب',1=>'تعليمات أ']);
check_rx_input(hospital_rx_doses(['rx_medicine'=>['2'],'rx_quantity'=>['3']],false)===[2=>null]);
foreach ([
 ['rx_medicine'=>['1'],'rx_quantity'=>['3']],
 ['rx_medicine'=>['1'],'rx_quantity'=>['3'],'rx_dose'=>['']],
 ['rx_medicine'=>['1'],'rx_quantity'=>['3'],'rx_dose'=>[['invalid']]],
 ['rx_medicine'=>['1'],'rx_quantity'=>['3'],'rx_dose'=>[str_repeat('x',256)]],
 ['rx_medicine'=>[''],'rx_quantity'=>[''],'rx_dose'=>['orphan']],
 ['rx_medicine'=>['1'],'rx_quantity'=>['3'],'rx_dose'=>[]],
] as $bad) {
    try {hospital_rx_doses($bad,true);throw new RuntimeException('Invalid dosage accepted');}
    catch(DomainException $expected){}
}
echo "PASS: dosage instructions, missing/invalid instructions on approval, no fabricated legacy dosage.\n";

$longDose=str_repeat('ع',300);
$recovery=hospital_rx_recovery(['rx_medicine'=>['2','','1'],'rx_quantity'=>['3','','5'],'rx_dose'=>[$longDose,'','تعليمات أ'],'rx_action'=>'approve']);
check_rx_input($recovery['rx_dose']===[str_repeat('ع',255),'','تعليمات أ']&&$recovery['rx_action']==='approve');
check_rx_input(hospital_rx_recovery(['rx_medicine'=>['1'],'rx_quantity'=>[]])===null);
echo "PASS: bounded aligned UTF-8 dosage form recovery.\n";
