<?php
declare(strict_types=1);

/** v5: additive tables for clinician assignments and role-specific visit work.
 * Existing incomplete staff profiles deliberately remain unassigned.
 */
function hospital_clinical_staff_access_migrate(PDO $pdo): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS clinical_staff_assignments (
        id INT AUTO_INCREMENT PRIMARY KEY,
        staff_profile_id INT NOT NULL, doctor_id INT NOT NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NULL,
        UNIQUE KEY uq_clinical_staff_doctor(staff_profile_id,doctor_id),
        INDEX idx_clinical_assign_doctor(doctor_id,is_active),
        CONSTRAINT fk_clinical_assign_staff FOREIGN KEY(staff_profile_id) REFERENCES staff_profiles(id),
        CONSTRAINT fk_clinical_assign_doctor FOREIGN KEY(doctor_id) REFERENCES doctors(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    // Keep the patient and physician as immutable encounter snapshots. A later
    // reassignment of the appointment cannot disclose these entries to a new patient/doctor.
    $pdo->exec("CREATE TABLE IF NOT EXISTS clinical_staff_nursing (
        id INT AUTO_INCREMENT PRIMARY KEY,
        appointment_id INT NOT NULL, patient_id INT NOT NULL, doctor_id INT NOT NULL, staff_profile_id INT NOT NULL,
        temperature DECIMAL(4,1) NULL, pulse SMALLINT UNSIGNED NULL,
        respiratory_rate SMALLINT UNSIGNED NULL, bp_systolic SMALLINT UNSIGNED NULL,
        bp_diastolic SMALLINT UNSIGNED NULL, oxygen_saturation DECIMAL(4,1) NULL,
        notes TEXT NULL, recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_nursing_context(appointment_id,patient_id,doctor_id),
        CONSTRAINT fk_nursing_appt FOREIGN KEY(appointment_id) REFERENCES appointments(id),
        CONSTRAINT fk_nursing_patient FOREIGN KEY(patient_id) REFERENCES patients(id),
        CONSTRAINT fk_nursing_doctor FOREIGN KEY(doctor_id) REFERENCES doctors(id),
        CONSTRAINT fk_nursing_staff FOREIGN KEY(staff_profile_id) REFERENCES staff_profiles(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS clinical_staff_preparations (
        id INT AUTO_INCREMENT PRIMARY KEY,
        appointment_id INT NOT NULL, patient_id INT NOT NULL, doctor_id INT NOT NULL, staff_profile_id INT NOT NULL,
        patient_reason VARCHAR(1000) NULL, documents_ready TINYINT(1) NOT NULL DEFAULT 0,
        notes TEXT NULL, recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_prep_context(appointment_id,patient_id,doctor_id),
        CONSTRAINT fk_prep_appt FOREIGN KEY(appointment_id) REFERENCES appointments(id),
        CONSTRAINT fk_prep_patient FOREIGN KEY(patient_id) REFERENCES patients(id),
        CONSTRAINT fk_prep_doctor FOREIGN KEY(doctor_id) REFERENCES doctors(id),
        CONSTRAINT fk_prep_staff FOREIGN KEY(staff_profile_id) REFERENCES staff_profiles(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}
