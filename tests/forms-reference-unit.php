<?php
// Pure PHP unit check: no database connection and no production credentials.
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(403);exit;}
require __DIR__.'/../includes/forms.php';
require __DIR__.'/../includes/data_management.php';
require __DIR__.'/../includes/rooms.php';
function form_check(bool $condition,string $message):void{if(!$condition)throw new RuntimeException($message);}
final class FormsStatementStub extends PDOStatement {
    private array $parameters=[];
    public function __construct(private FormsPdoStub $owner,private string $sql){}
    public function execute(?array $params=null):bool{$this->parameters=$params??[];$this->owner->queries[]=[$this->sql,$this->parameters];return true;}
    public function fetchColumn(int $column=0):mixed{return in_array((string)($this->parameters[0]??''),['42'],true)?42:false;}
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args):array{return [['id'=>42,'label'=>'fixture']];}
}
final class FormsPdoStub extends PDO {
    public array $queries=[];
    public function __construct(){}
    public function prepare(string $query,array $options=[]):PDOStatement|false{return new FormsStatementStub($this,$query);}
}
$pdo=new FormsPdoStub();
$fields=['patient_id'=>['المريض','reference','patients','full_name']];
foreach(['اسم بلا اختيار','', '0','-1','42x','9999999999',['42']] as $invalid){
    try{validate_form_fields($pdo,$fields,['patient_id'=>$invalid]);throw new RuntimeException('Invalid ID accepted');}catch(DomainException $expected){}
}
form_check(validate_form_fields($pdo,$fields,['patient_id'=>'42'])===['patient_id'=>'42'],'Valid existing ID accepted');
lock_form_references($pdo,$fields,['patient_id'=>'42']);
form_check(str_contains(end($pdo->queries)[0],'archived_at IS NULL')&&str_contains(end($pdo->queries)[0],'FOR UPDATE'),'Server revalidates active reference under transaction lock');
$pdo->queries=[];
hospital_room_options($pdo);
form_check(str_contains($pdo->queries[0][0],"r.status='available'")&&$pdo->queries[0][1]===[],'Create list restricts to available rooms');
hospital_room_options($pdo,42);
form_check(str_contains($pdo->queries[1][0],'OR r.id=?')&&$pdo->queries[1][1]===[42],'Edit list includes current room by exact ID');
hospital_room_options($pdo,null,false);
form_check(!str_contains($pdo->queries[2][0],"r.status='available'"),'Admin mapping lists all active room records');
form_check(str_contains(hospital_room_labels_sql(),'القسم غير معيّن')&&str_contains(hospital_room_labels_sql(),'النوع غير معيّن'),'No fabricated department/type fallback');
echo "PASS: server reference validation (malformed/missing/unknown IDs, active row recheck), room option query restrictions and explicit missing-data labels.\n";
