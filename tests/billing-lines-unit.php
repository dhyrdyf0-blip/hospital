<?php
declare(strict_types=1);
if (PHP_SAPI!=='cli') {http_response_code(403);exit;}
require_once __DIR__.'/../includes/forms.php';
require_once __DIR__.'/../includes/billing.php';
function billing_unit_check(bool $condition,string $message):void { if (!$condition) throw new RuntimeException($message); }
function billing_unit_reject(array $input):void {
    try { hospital_invoice_validate_lines($input); } catch (DomainException $e) { return; }
    throw new RuntimeException('invalid invoice lines accepted');
}
$fixture=['service_name'=>['معاينة','خدمة'], 'service_quantity'=>['2','1'], 'service_unit_price'=>['12.35','30.2'],'total_amount'=>'1'];
$v=hospital_invoice_validate_lines($fixture);
billing_unit_check($v['total']==='54.90','total calculated in cents, not submitted amount');
billing_unit_check($v['lines'][0]['line_total']==='24.70'&&$v['lines'][1]['unit_price']==='30.20','item totals');
billing_unit_reject([]);
foreach (['0','-1','1.5','2147483648'] as $bad) billing_unit_reject(array_replace($fixture,['service_quantity'=>[$bad,'1']]));
foreach (['-2','1.001','1e4','100000000.00'] as $bad) billing_unit_reject(array_replace($fixture,['service_unit_price'=>[$bad,'1']]));
billing_unit_reject(array_replace($fixture,['service_name'=>['','x']]));
billing_unit_reject(array_replace($fixture,['service_quantity'=>[1=>'1',2=>'2']]));
billing_unit_reject(array_replace($fixture,['service_quantity'=>['1']]));
billing_unit_reject(array_replace($fixture,['service_quantity'=>['2147483647','1'],'service_unit_price'=>['99999999.99','0']]));
billing_unit_reject(['service_name'=>array_fill(0,51,'x'),'service_quantity'=>array_fill(0,51,'1'),'service_unit_price'=>array_fill(0,51,'1')]);
billing_unit_check(hospital_invoice_status(100,0)==='unpaid','unpaid');
billing_unit_check(hospital_invoice_status(100,50)==='partial','partial');
billing_unit_check(hospital_invoice_status(100,100)==='paid','paid');
billing_unit_check(hospital_invoice_status(0,0)==='paid','zero invoice paid');
try {hospital_invoice_status(99,100); throw new RuntimeException('total less than paid accepted');} catch(DomainException $e){}
echo "PASS: billing cents, line schema and positivity, overflow, cardinality, exact status checks.\n";
