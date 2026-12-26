<?php
declare(strict_types=1);

/** Additive, repeatable migration. Call under the central schema-migration lock after v3. */
function hospital_staff_migrate(PDO $pdo): void {
    $pdo->exec("ALTER TABLE users MODIFY role ENUM('admin','doctor','reception','pharmacist','accountant','lab','nurse','physician_assistant') NOT NULL");
    $pdo->exec("CREATE TABLE IF NOT EXISTS specialties (
        id INT NOT NULL PRIMARY KEY, name VARCHAR(150) NOT NULL UNIQUE,
        archived_at DATETIME NULL, archived_by INT NULL, INDEX(archived_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $catalog = [
        1=>'الطب العام',2=>'الباطنية',3=>'طب الأطفال',4=>'الجراحة العامة',
        5=>'النسائية والتوليد',6=>'طب الطوارئ',7=>'جراحة العظام',8=>'القلب',
        9=>'الأعصاب',10=>'الجلدية',11=>'طب العيون',12=>'الأنف والأذن والحنجرة',
        13=>'طب الأسنان',14=>'الطب النفسي',15=>'طب الأسرة',16=>'التخدير',
        17=>'الأشعة',18=>'المسالك البولية',19=>'أمراض الجهاز الهضمي',
        20=>'أمراض الكلى',21=>'أمراض الصدر',22=>'الأورام'
    ];
    $stmt = $pdo->prepare("INSERT INTO specialties(id,name) VALUES(?,?) ON DUPLICATE KEY UPDATE id=id");
    foreach ($catalog as $id=>$name) $stmt->execute([$id,$name]);
    // Incomplete profiles must be visible before a department has been selected.
    $department = $pdo->query("SHOW COLUMNS FROM doctors LIKE 'department_id'")->fetch();
    if (($department['Null'] ?? '') === 'NO') $pdo->exec('ALTER TABLE doctors MODIFY department_id INT NULL');
    if (!$pdo->query("SHOW COLUMNS FROM doctors LIKE 'specialty_id'")->fetch()) {
        $pdo->exec('ALTER TABLE doctors ADD COLUMN specialty_id INT NULL, ADD INDEX(specialty_id)');
    }
    $constraint=$pdo->prepare("SELECT COUNT(*) FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='doctors' AND CONSTRAINT_NAME='fk_doctors_specialty'");
    $constraint->execute();
    if (!(int)$constraint->fetchColumn()) $pdo->exec('ALTER TABLE doctors ADD CONSTRAINT fk_doctors_specialty FOREIGN KEY(specialty_id) REFERENCES specialties(id)');
    if (!$pdo->query("SHOW COLUMNS FROM doctors LIKE 'legacy_specialization'")->fetch()) {
        $pdo->exec('ALTER TABLE doctors ADD COLUMN legacy_specialization VARCHAR(150) NULL');
    }
    if (!$pdo->query("SHOW COLUMNS FROM doctors LIKE 'account_stub'")->fetch()) {
        $pdo->exec('ALTER TABLE doctors ADD COLUMN account_stub TINYINT(1) NOT NULL DEFAULT 0');
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS staff_profiles (
        id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL UNIQUE, department_id INT NULL,
        archived_at DATETIME NULL, archived_by INT NULL, INDEX(archived_at),
        CONSTRAINT fk_staff_user FOREIGN KEY(user_id) REFERENCES users(id),
        CONSTRAINT fk_staff_department FOREIGN KEY(department_id) REFERENCES departments(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    require_once __DIR__.'/../../includes/staff.php';
    $pdo->beginTransaction();
    try {
        $pdo->exec("UPDATE doctors SET legacy_specialization=specialization WHERE legacy_specialization IS NULL AND specialty_id IS NULL AND specialization IS NOT NULL AND specialization<>''");
        // Exact, curated synonyms only; no inference from names or fuzzy/potentially ambiguous values.
        $aliases = [1=>['عام','طب عام','الطب العام'],2=>['الباطنية','طب الباطنة','الطب الباطني'],
            3=>['الأطفال','طب الأطفال'],4=>['الجراحة العامة'],5=>['النسائية والتوليد'],
            6=>['الطوارئ','طب الطوارئ'],7=>['العظام','جراحة العظام']];
        $match=$pdo->prepare('UPDATE doctors SET specialty_id=? WHERE specialty_id IS NULL AND BINARY TRIM(specialization)=BINARY ?');
        foreach ($catalog as $id=>$name) {
            foreach (array_unique(array_merge([$name],$aliases[$id]??[])) as $literal) $match->execute([$id,$literal]);
        }
        // Never guess legacy doctors.user_id from free-text names. A new pending account profile
        // keeps login records visible and legacy unlinked rows are flagged for deliberate linking.
        foreach ($pdo->query("SELECT id FROM users WHERE archived_at IS NULL AND role IN ('doctor','pharmacist','nurse','physician_assistant','lab') ORDER BY id")->fetchAll(PDO::FETCH_COLUMN) as $userId) {
            hospital_sync_staff_account($pdo, (int)$userId);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}
