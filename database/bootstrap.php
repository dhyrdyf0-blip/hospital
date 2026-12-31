<?php
declare(strict_types=1);
function initialize_schema(PDO $pdo): void {
    if ($pdo->query("SHOW TABLES LIKE 'app_migrations'")->fetchColumn()) {
        if ($pdo->query("SELECT version FROM app_migrations WHERE version=1")->fetchColumn()) return;
    }
    $lock = 'hospital_setup_'.substr(hash('sha256', DB_NAME), 0, 40);
    $statement = $pdo->prepare('SELECT GET_LOCK(?, 30)');
    $statement->execute([$lock]);
    if ((int)$statement->fetchColumn() !== 1) throw new RuntimeException('Database setup lock unavailable.');
    try {
        $pdo->exec('CREATE TABLE IF NOT EXISTS app_migrations (version INT PRIMARY KEY, applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB');
        if ($pdo->query('SELECT version FROM app_migrations WHERE version=1')->fetchColumn()) return;
        foreach (explode(';', file_get_contents(__DIR__.'/schema.sql')) as $sql) {
            if (trim($sql) !== '') $pdo->exec($sql);
        }
        $pdo->beginTransaction();
        // Seed only empty baseline tables, never replace existing records or passwords.
        foreach (explode(';', file_get_contents(__DIR__.'/seed.sql')) as $sql) {
            if (preg_match('/INSERT INTO (departments|lab_tests|rooms)\b/', $sql, $match) && (int)$pdo->query('SELECT COUNT(*) FROM '.$match[1])->fetchColumn() === 0) $pdo->exec($sql);
        }
        $statement = $pdo->prepare('SELECT id FROM users WHERE username=?');
        $statement->execute(['admin']);
        if (!$statement->fetchColumn()) {
            $initial = APP_INITIAL_ADMIN_PASSWORD;
            if (strlen($initial)<16 || strlen($initial)>72 || !preg_match('/[a-z]/',$initial)
                || !preg_match('/[A-Z]/',$initial) || !preg_match('/[0-9]/',$initial)
                || !preg_match('/[^a-zA-Z0-9]/',$initial) || str_contains($initial, "\0")) {
                throw new RuntimeException('Set a unique initial administrator password before first launch.');
            }
            $pdo->prepare('INSERT INTO users(full_name,username,password,role) VALUES(?,?,?,?)')
                ->execute(['مدير النظام','admin',password_hash($initial, PASSWORD_DEFAULT),'admin']);
            unset($initial);
        }
        $pdo->exec('INSERT INTO app_migrations(version) VALUES(1)');
        $pdo->commit();
    } finally {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);
    }
}

function initialize_authentication(PDO $pdo): void {
    initialize_schema($pdo);
    if ($pdo->query('SELECT version FROM app_migrations WHERE version=2')->fetchColumn()) return;
    $lock = 'hospital_auth_'.substr(hash('sha256', DB_NAME), 0, 40);
    $statement = $pdo->prepare('SELECT GET_LOCK(?, 30)');
    $statement->execute([$lock]);
    if ((int)$statement->fetchColumn() !== 1) throw new RuntimeException('Authentication migration lock unavailable.');
    try {
        if ($pdo->query('SELECT version FROM app_migrations WHERE version=2')->fetchColumn()) return;
        $column = $pdo->query("SHOW COLUMNS FROM users LIKE 'must_change_password'")->fetch();
        if (!$column) $pdo->exec('ALTER TABLE users ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0');
        $pdo->exec('CREATE TABLE IF NOT EXISTS login_limits (bucket CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY, failures INT NOT NULL DEFAULT 0, window_start BIGINT NOT NULL, blocked_until BIGINT NOT NULL DEFAULT 0, updated_at BIGINT NOT NULL, INDEX(updated_at)) ENGINE=InnoDB');
        $pdo->beginTransaction();
        $pdo->exec("UPDATE users SET must_change_password=1 WHERE username='admin'");
        $pdo->exec('INSERT INTO app_migrations(version) VALUES(2)');
        $pdo->commit();
    } finally {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);
    }
}

function initialize_database(PDO $pdo): void {
    initialize_authentication($pdo);
    require_once __DIR__.'/../includes/data_management.php';
    initialize_data_management($pdo);
    initialize_clinical_workflows($pdo);
    initialize_dispensing_and_staff_access($pdo);
    initialize_patient_team($pdo);
}

// Version 4 is additive and resumable. MySQL DDL commits implicitly; each
// migration component checks its own tables/columns/keys before creating them.
// The marker is written only after all components finish under one named lock.
function initialize_clinical_workflows(PDO $pdo): void {
    if ($pdo->query('SELECT version FROM app_migrations WHERE version=4')->fetchColumn()) return;
    $lock='hospital_workflows_'.substr(hash('sha256', DB_NAME),0,40);
    $statement=$pdo->prepare('SELECT GET_LOCK(?,30)');
    $statement->execute([$lock]);
    if ((int)$statement->fetchColumn() !== 1) throw new RuntimeException('Clinical workflow migration lock unavailable.');
    try {
        if ($pdo->query('SELECT version FROM app_migrations WHERE version=4')->fetchColumn()) return;
        require_once __DIR__.'/migrations/staff.php';
        require_once __DIR__.'/migrations/rooms.php';
        require_once __DIR__.'/migrations/clinical.php';
        require_once __DIR__.'/migrations/prescriptions.php';
        require_once __DIR__.'/migrations/billing.php';
        hospital_staff_migrate($pdo);
        hospital_rooms_migrate($pdo);
        hospital_clinical_migrate($pdo);
        hospital_prescriptions_migrate($pdo);
        hospital_billing_migrate($pdo);
        $pdo->exec('INSERT INTO app_migrations(version) VALUES(4)');
    } finally {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);
    }
}

// Version 5 extends existing prescriptions and staff authorization. No historical
// rows are deleted; each component is independently repeatable after an interrupted DDL.
function initialize_dispensing_and_staff_access(PDO $pdo): void {
    if ($pdo->query('SELECT version FROM app_migrations WHERE version=5')->fetchColumn()) return;
    $lock='hospital_workflows_v5_'.substr(hash('sha256', DB_NAME),0,36);
    $statement=$pdo->prepare('SELECT GET_LOCK(?,30)');
    $statement->execute([$lock]);
    if ((int)$statement->fetchColumn() !== 1) throw new RuntimeException('Dispensing and staff migration lock unavailable.');
    try {
        if ($pdo->query('SELECT version FROM app_migrations WHERE version=5')->fetchColumn()) return;
        require_once __DIR__.'/migrations/dispensing_queue.php';
        require_once __DIR__.'/migrations/clinical_staff_access.php';
        hospital_dispensing_queue_migrate($pdo);
        hospital_clinical_staff_access_migrate($pdo);
        $pdo->exec('INSERT INTO app_migrations(version) VALUES(5)');
    } finally {
        if ($pdo->inTransaction()) $pdo->rollBack();
        $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);
    }
}

// Version 6 creates only additive, resumable team/patient workflow tables.
function initialize_patient_team(PDO $pdo): void {
    if($pdo->query('SELECT version FROM app_migrations WHERE version=6')->fetchColumn())return;
    $lock='hospital_patient_team_v6_'.substr(hash('sha256',DB_NAME),0,32);
    $s=$pdo->prepare('SELECT GET_LOCK(?,30)');$s->execute([$lock]);
    if((int)$s->fetchColumn()!==1)throw new RuntimeException('Patient team migration lock unavailable.');
    try{
        if($pdo->query('SELECT version FROM app_migrations WHERE version=6')->fetchColumn())return;
        require_once __DIR__.'/migrations/patient_team.php';
        hospital_patient_team_migrate($pdo);
        $pdo->exec('INSERT INTO app_migrations(version) VALUES(6)');
    }finally{if($pdo->inTransaction())$pdo->rollBack();$pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lock]);}
}
