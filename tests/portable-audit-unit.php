<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require __DIR__.'/../includes/data_management.php';
final class AuditTestStatement extends PDOStatement {
    public array $values = [];
    public function __construct(private mixed $result=false) {}
    public function fetchColumn(int $column=0): mixed { return $this->result; }
    public function execute(?array $params=null): bool { $this->values=$params ?? []; return true; }
}
final class AuditTestConnection extends PDO {
    public ?AuditTestStatement $write=null;
    public function __construct(public bool $inside=true, public mixed $backend='php', public int $count=39) {}
    public function inTransaction(): bool { return $this->inside; }
    public function query(string $query, ?int $fetchMode=null, mixed ...$fetchModeArgs): PDOStatement|false {
        return new AuditTestStatement(str_contains($query,'TRIGGERS') ? $this->count : $this->backend);
    }
    public function prepare(string $query, array $options=[]): PDOStatement|false {
        if (!str_starts_with($query, 'INSERT INTO audit_events')) throw new LogicException('unexpected write');
        return $this->write = new AuditTestStatement();
    }
}
function need(bool $ok): void { if (!$ok) throw new RuntimeException('Assertion failed'); }
function rejects(callable $f, string $class): void {
    try { $f(); } catch (Throwable $e) { need($e instanceof $class); return; }
    throw new RuntimeException('Expected rejection');
}
$_SESSION=['user_id'=>17,'name'=>'Synthetic reviewer'];
$p=new AuditTestConnection();
audit_mutation($p,'archive','departments',6);
need($p->write?->values===[17,'Synthetic reviewer','archive','departments',6]);
rejects(fn()=>audit_mutation(new AuditTestConnection(false),'update','patients',2),LogicException::class);
rejects(fn()=>audit_mutation($p,'update','unlisted',2),InvalidArgumentException::class);
$old=new AuditTestConnection(true,false);
audit_mutation($old,'update','departments',6);
need($old->write===null);
rejects(fn()=>audit_mutation(new AuditTestConnection(true,false,0),'update','patients',2),RuntimeException::class);
rejects(fn()=>audit_mutation(new AuditTestConnection(true,'unexpected'),'update','patients',2),RuntimeException::class);
echo "PASS: correct actor, transaction guard, approved tables, no duplicate legacy events, missing audit fails closed.\n";
