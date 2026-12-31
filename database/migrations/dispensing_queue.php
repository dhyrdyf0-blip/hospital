<?php
declare(strict_types=1);

/** V5: extend the existing durable prescription/stock history without rewriting old rows. */
function hospital_dispensing_queue_migrate(PDO $pdo): void {
    $status=$pdo->query("SHOW COLUMNS FROM prescriptions LIKE 'status'")->fetch();
    if (!$status||!str_contains((string)$status['Type'],"'in_progress'")) {
        // Retain every existing enum value and ordinal. Approved means a newly submitted request.
        $pdo->exec("ALTER TABLE prescriptions MODIFY COLUMN status ENUM('draft','approved','dispensed','cancelled','in_progress') NOT NULL DEFAULT 'draft'");
    }
    if (!$pdo->query("SHOW COLUMNS FROM prescriptions LIKE 'started_by'")->fetch()) {
        $pdo->exec('ALTER TABLE prescriptions ADD COLUMN started_by INT NULL');
    }
    if (!$pdo->query("SHOW COLUMNS FROM prescriptions LIKE 'started_at'")->fetch()) {
        $pdo->exec('ALTER TABLE prescriptions ADD COLUMN started_at DATETIME NULL');
    }
    if (!$pdo->query("SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='prescriptions' AND CONSTRAINT_NAME='fk_prescription_started'")->fetchColumn()) {
        $pdo->exec('ALTER TABLE prescriptions ADD CONSTRAINT fk_prescription_started FOREIGN KEY(started_by) REFERENCES users(id)');
    }
    if (!$pdo->query("SHOW COLUMNS FROM prescription_items LIKE 'dose_instructions'")->fetch()) {
        // Historical quantities are not dosages; leave former unrecorded instructions NULL.
        $pdo->exec('ALTER TABLE prescription_items ADD COLUMN dose_instructions VARCHAR(255) NULL');
    }
    if (!$pdo->query("SHOW INDEX FROM prescriptions WHERE Key_name='ix_prescriptions_patient_date'")->fetch()) {
        $pdo->exec('ALTER TABLE prescriptions ADD INDEX ix_prescriptions_patient_date (patient_id,approved_at,id)');
    }
}
