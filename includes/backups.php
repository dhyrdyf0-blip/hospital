<?php
function backup_directory(): string {
    $directory=dirname(error_log_directory()).'/.hospital-private/backups';
    if(!is_dir($directory)&&!mkdir($directory,0700,true)&&!is_dir($directory))throw new RuntimeException('Private backup directory unavailable.');
    $real=realpath($directory);$root=realpath(dirname(__DIR__));$public=!empty($_SERVER['DOCUMENT_ROOT'])?realpath($_SERVER['DOCUMENT_ROOT']):$root;
    if(!$real||log_path_is_within($real,$root)||($public&&log_path_is_within($real,$public)))throw new RuntimeException('Unsafe backup directory.');
    return $real;
}
function backup_signing_key(): string {
    $file=backup_directory().'/signing.key';$old=umask(0077);
    try{
        $handle=fopen($file,'c+b');if($handle===false)throw new RuntimeException('Cannot open backup signing key.');
        try{
            if(!flock($handle,LOCK_EX))throw new RuntimeException('Cannot lock backup key.');
            $key=stream_get_contents($handle);
            if($key===''){$key=random_bytes(32);if(fwrite($handle,$key)!==32)throw new RuntimeException('Cannot save backup key.');fflush($handle);}
            if(strlen($key)!==32)throw new RuntimeException('Invalid backup signing key.');
            flock($handle,LOCK_UN);return $key;
        }finally{fclose($handle);}
    }finally{umask($old);}
}
function backup_path(string $name): string {
    if(!preg_match('/^backup-\d{8}-\d{6}-[a-f0-9]{16}\.json$/D',$name))throw new DomainException('اسم النسخة غير صالح.');
    return backup_directory().'/'.$name;
}
function create_database_backup(PDO $pdo): string {
    if($pdo->inTransaction())throw new RuntimeException('Cannot snapshot within an active transaction.');
    $key=backup_signing_key();$tables=[];$rows=0;$bytes=0;
    $buffered=$pdo->getAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY);
    $pdo->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');$pdo->beginTransaction();
    try{
        $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY,false);
        foreach(managed_tables() as $table){
            $tables[$table]=[];$statement=$pdo->query("SELECT * FROM `$table` ORDER BY id");
            try{
                while($row=$statement->fetch()){
                    $rows++;$bytes+=strlen(json_encode($row,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
                    if($rows>100000||$bytes>8*1024*1024)throw new DomainException('حجم البيانات يتجاوز حد النسخ من الواجهة. استخدم أداة نسخ قاعدة البيانات في الخادم.');
                    $tables[$table][]=$row;
                }
            }finally{$statement->closeCursor();}
        }
        $pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY,$buffered);
        $version=(int)$pdo->query('SELECT MAX(version) FROM app_migrations')->fetchColumn();$pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    finally{$pdo->setAttribute(PDO::MYSQL_ATTR_USE_BUFFERED_QUERY,$buffered);}
    $payload=base64_encode(json_encode(['schema_version'=>$version,'created_at'=>gmdate('c'),'tables'=>$tables],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE));
    if(strlen($payload)>12*1024*1024)throw new DomainException('حجم النسخة يتجاوز 12 ميغابايت. استخدم أداة نسخ الخادم.');
    $contents=json_encode(['format'=>'shifa-backup-v1','payload'=>$payload,'hmac'=>hash_hmac('sha256',$payload,$key)],JSON_THROW_ON_ERROR);
    $name='backup-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(8)).'.json';$old=umask(0077);
    try{$temporary=backup_path($name).'.tmp';if(file_put_contents($temporary,$contents,LOCK_EX)!==strlen($contents)||!rename($temporary,backup_path($name)))throw new RuntimeException('Cannot save backup.');}finally{umask($old);}
    audit_event($pdo,'backup','database');return $name;
}
function validate_database_backup(PDO $pdo,string $contents): array {
    if(strlen($contents)>16*1024*1024)throw new DomainException('حجم ملف النسخة أكبر من الحد المسموح.');
    try{$wrapper=json_decode($contents,true,32,JSON_THROW_ON_ERROR);}catch(JsonException $e){throw new DomainException('ملف النسخة غير صالح.');}
    if(!is_array($wrapper)||($wrapper['format']??'')!=='shifa-backup-v1'||!is_string($wrapper['payload']??null)||!is_string($wrapper['hmac']??null)||!hash_equals(hash_hmac('sha256',$wrapper['payload'],backup_signing_key()),$wrapper['hmac']))throw new DomainException('توقيع النسخة غير صالح أو أُنشئت على تثبيت آخر.');
    $decoded=base64_decode($wrapper['payload'],true);if($decoded===false)throw new DomainException('ملف النسخة غير صالح.');
    try{$data=json_decode($decoded,true,64,JSON_THROW_ON_ERROR);}catch(JsonException $e){throw new DomainException('محتوى النسخة غير صالح.');}
    if(!is_array($data)||($data['schema_version']??null)!==(int)$pdo->query('SELECT MAX(version) FROM app_migrations')->fetchColumn()||!is_array($data['tables']??null)||array_keys($data['tables'])!==managed_tables())throw new DomainException('إصدار النسخة أو جداولها لا تتوافق مع هذا التثبيت.');
    $hasAdmin=false;$total=0;
    foreach(managed_tables() as $table){
        $rows=$data['tables'][$table];if(!is_array($rows)||!array_is_list($rows))throw new DomainException('صفوف النسخة غير صالحة.');
        $total+=count($rows);if($total>100000)throw new DomainException('عدد السجلات يتجاوز الحد المسموح.');
        $columns=$pdo->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_COLUMN);$seen=[];
        foreach($rows as $row){
            if(!is_array($row)||array_keys($row)!==$columns||!is_int($row['id'])||$row['id']<1||isset($seen[$row['id']]))throw new DomainException('بنية صفوف النسخة غير صالحة.');
            $seen[$row['id']]=true;foreach($row as $value)if($value!==null&&!is_scalar($value))throw new DomainException('قيمة غير صالحة في النسخة.');
            if($table==='users'&&$row['role']==='admin'&&(int)$row['is_active']===1&&$row['archived_at']===null)$hasAdmin=true;
        }
    }
    if(!$hasAdmin)throw new DomainException('النسخة لا تتضمن حساب مدير فعالًا.');return $data;
}
function restore_database_backup(PDO $pdo,string $contents): string {
    $data=validate_database_backup($pdo,$contents);
    $safety=create_database_backup($pdo); // Keep a private safety copy before replacing any data.
    $lock='hospital_restore_'.substr(hash('sha256',DB_NAME),0,40);$s=$pdo->prepare('SELECT GET_LOCK(?,30)');$s->execute([$lock]);
    if((int)$s->fetchColumn()!==1)throw new DomainException('استعادة أخرى قيد التنفيذ. حاول لاحقًا.');
    try{
        $pdo->beginTransaction();
        foreach(managed_tables() as $table)$pdo->query("SELECT id FROM `$table` ORDER BY id FOR UPDATE")->fetchAll();
        $pdo->exec('SET @app_audit_suspended=1');
        foreach(array_reverse(managed_tables()) as $table)$pdo->exec("DELETE FROM `$table`");
        foreach(managed_tables() as $table){
            $rows=$data['tables'][$table];if(!$rows)continue;
            $columns=array_keys($rows[0]);$names=implode(',',array_map(static fn($name)=>'`'.$name.'`',$columns));$marks=implode(',',array_fill(0,count($columns),'?'));
            $insert=$pdo->prepare("INSERT INTO `$table` ($names) VALUES ($marks)");foreach($rows as $row)$insert->execute(array_values($row));
        }
        $pdo->prepare("UPDATE app_settings SET setting_value=? WHERE setting_key='security_epoch'")->execute([bin2hex(random_bytes(16))]);
        $pdo->exec('DELETE FROM login_limits');audit_event($pdo,'restore_database','database');$pdo->commit();
    }catch(Throwable $e){if($pdo->inTransaction())$pdo->rollBack();throw $e;}
    finally{$pdo->exec('SET @app_audit_suspended=0');$pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);}
    return $safety;
}
