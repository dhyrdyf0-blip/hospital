<?php
declare(strict_types=1);

/**
 * Add clinical visit relationships, preserving every historical record. The central
 * migration runner supplies the lock/version. Each DDL step can resume safely.
 */
function hospital_clinical_migrate(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS visits (
        id INT AUTO_INCREMENT PRIMARY KEY,
        appointment_id INT NOT NULL UNIQUE,
        patient_id INT NOT NULL,
        doctor_id INT NOT NULL,
        started_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        archived_at DATETIME NULL, archived_by INT NULL, INDEX(archived_at),
        CONSTRAINT fk_visit_appointment FOREIGN KEY (appointment_id) REFERENCES appointments(id),
        CONSTRAINT fk_visit_patient FOREIGN KEY (patient_id) REFERENCES patients(id),
        CONSTRAINT fk_visit_doctor FOREIGN KEY (doctor_id) REFERENCES doctors(id)
    ) ENGINE=InnoDB");
    foreach (['medical_records'=>true,'lab_requests'=>false] as $table=>$onePerVisit) {
        if (!$pdo->query("SHOW COLUMNS FROM `$table` LIKE 'visit_id'")->fetch()) {
            $pdo->exec("ALTER TABLE `$table` ADD COLUMN visit_id INT NULL");
        }
        $index = 'idx_'.$table.'_visit';
        $s = $pdo->prepare("SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND INDEX_NAME=?");
        $s->execute([$table,$index]);
        if (!$s->fetchColumn()) {
            $pdo->exec("ALTER TABLE `$table` ADD ".($onePerVisit?'UNIQUE ':'')."INDEX `$index` (visit_id)");
        }
        $fk = 'fk_'.$table.'_visit';
        $s = $pdo->prepare("SELECT 1 FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME=? AND CONSTRAINT_NAME=?");
        $s->execute([$table,$fk]);
        if (!$s->fetchColumn()) $pdo->exec("ALTER TABLE `$table` ADD CONSTRAINT `$fk` FOREIGN KEY (visit_id) REFERENCES visits(id)");
    }
}
