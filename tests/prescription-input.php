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
