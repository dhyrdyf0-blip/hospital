<?php
declare(strict_types=1);

/** Additive, retry-safe schema changes. The database initializer holds a migration lock. */
function hospital_prescriptions_migrate(PDO $pdo): void {
    if (!$pdo->query("SHOW COLUMNS FROM medicines LIKE 'dispensing_unit'")->fetch()) {
        // Existing medicines remain readable. Their unit is deliberately not inferred.
        $pdo->exec('ALTER TABLE medicines ADD COLUMN dispensing_unit VARCHAR(80) NULL');
    }
    $index = $pdo->query("SHOW INDEX FROM medical_records WHERE Key_name='uq_record_prescription_context'")->fetch();
    if (!$index) {
        $pdo->exec('ALTER TABLE medical_records ADD UNIQUE KEY uq_record_prescription_context (id,patient_id,doctor_id)');
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS prescriptions (
        id INT AUTO_INCREMENT PRIMARY KEY,
        medical_record_id INT NOT NULL UNIQUE,
        patient_id INT NOT NULL,
        doctor_id INT NOT NULL,
        status ENUM('draft','approved','dispensed','cancelled') NOT NULL DEFAULT 'draft',
        created_by INT NOT NULL,
        approved_by INT NULL,
        dispensed_by INT NULL,
        cancelled_by INT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        approved_at DATETIME NULL,
        dispensed_at DATETIME NULL,
        cancelled_at DATETIME NULL,
        INDEX ix_prescriptions_queue (status,approved_at,id),
        CONSTRAINT fk_prescription_context FOREIGN KEY(medical_record_id,patient_id,doctor_id) REFERENCES medical_records(id,patient_id,doctor_id) ON UPDATE RESTRICT ON DELETE RESTRICT,
        CONSTRAINT fk_prescription_created FOREIGN KEY(created_by) REFERENCES users(id),
        CONSTRAINT fk_prescription_approved FOREIGN KEY(approved_by) REFERENCES users(id),
        CONSTRAINT fk_prescription_dispensed FOREIGN KEY(dispensed_by) REFERENCES users(id),
        CONSTRAINT fk_prescription_cancelled FOREIGN KEY(cancelled_by) REFERENCES users(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS prescription_items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        prescription_id INT NOT NULL,
        medicine_id INT NOT NULL,
        medicine_name VARCHAR(150) NOT NULL,
        quantity INT NOT NULL,
        dispensing_unit VARCHAR(80) NOT NULL,
        UNIQUE KEY uq_prescription_medicine (prescription_id,medicine_id),
        CONSTRAINT fk_prescription_item_parent FOREIGN KEY(prescription_id) REFERENCES prescriptions(id),
        CONSTRAINT fk_prescription_item_medicine FOREIGN KEY(medicine_id) REFERENCES medicines(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS medicine_stock_movements (
        id INT AUTO_INCREMENT PRIMARY KEY,
        prescription_item_id INT NOT NULL UNIQUE,
        medicine_id INT NOT NULL,
        quantity INT NOT NULL,
        dispensing_unit VARCHAR(80) NOT NULL,
        quantity_before INT NOT NULL,
        quantity_after INT NOT NULL,
        actor_id INT NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX ix_medicine_stock_history (medicine_id,created_at,id),
        CONSTRAINT fk_stock_movement_item FOREIGN KEY(prescription_item_id) REFERENCES prescription_items(id),
        CONSTRAINT fk_stock_movement_medicine FOREIGN KEY(medicine_id) REFERENCES medicines(id),
        CONSTRAINT fk_stock_movement_actor FOREIGN KEY(actor_id) REFERENCES users(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}
