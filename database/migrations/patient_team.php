<?php
declare(strict_types=1);

/** V6: no guessed patient relationships; old v5 team links and medical records remain intact. */
function hospital_patient_team_migrate(PDO $pdo): void {
    if(!$pdo->query("SHOW COLUMNS FROM staff_profiles LIKE 'contact_phone'")->fetch())
        $pdo->exec('ALTER TABLE staff_profiles ADD COLUMN contact_phone VARCHAR(30) NULL');
    $pdo->exec("CREATE TABLE IF NOT EXISTS patient_team_assignments (
        id INT AUTO_INCREMENT PRIMARY KEY, patient_id INT NOT NULL, doctor_id INT NOT NULL,
        nurse_profile_id INT NOT NULL, assistant_profile_id INT NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL,
        UNIQUE KEY uq_patient_team(patient_id,doctor_id), INDEX(nurse_profile_id,doctor_id), INDEX(assistant_profile_id,doctor_id),
        CONSTRAINT fk_pt_patient FOREIGN KEY(patient_id) REFERENCES patients(id),
        CONSTRAINT fk_pt_doctor FOREIGN KEY(doctor_id) REFERENCES doctors(id),
        CONSTRAINT fk_pt_nurse FOREIGN KEY(nurse_profile_id) REFERENCES staff_profiles(id),
        CONSTRAINT fk_pt_assistant FOREIGN KEY(assistant_profile_id) REFERENCES staff_profiles(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS clinical_team_tasks (
        id INT AUTO_INCREMENT PRIMARY KEY, medical_record_id INT NOT NULL, patient_id INT NOT NULL, doctor_id INT NOT NULL,
        task_number INT NOT NULL, assigned_role ENUM('nurse','physician_assistant') NOT NULL,
        assigned_profile_id INT NOT NULL, task_text TEXT NOT NULL,
        status ENUM('new','in_progress','completed') NOT NULL DEFAULT 'new',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, started_at DATETIME NULL,
        executed_by_profile_id INT NULL, executed_at DATETIME NULL,
        UNIQUE KEY uq_team_task_number(medical_record_id,task_number), INDEX(assigned_profile_id,status), INDEX(patient_id,doctor_id),
        CONSTRAINT fk_ct_record_context FOREIGN KEY(medical_record_id,patient_id,doctor_id) REFERENCES medical_records(id,patient_id,doctor_id) ON UPDATE RESTRICT ON DELETE RESTRICT,
        CONSTRAINT fk_ct_patient FOREIGN KEY(patient_id) REFERENCES patients(id),
        CONSTRAINT fk_ct_doctor FOREIGN KEY(doctor_id) REFERENCES doctors(id),
        CONSTRAINT fk_ct_assigned FOREIGN KEY(assigned_profile_id) REFERENCES staff_profiles(id),
        CONSTRAINT fk_ct_executor FOREIGN KEY(executed_by_profile_id) REFERENCES staff_profiles(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $pdo->exec("CREATE TABLE IF NOT EXISTS clinical_team_notifications (
        id INT AUTO_INCREMENT PRIMARY KEY, staff_profile_id INT NOT NULL, patient_id INT NOT NULL, doctor_id INT NOT NULL,
        task_id INT NULL, kind ENUM('patient_assigned','task_assigned') NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, read_at DATETIME NULL,
        INDEX(staff_profile_id,read_at),
        CONSTRAINT fk_cn_staff FOREIGN KEY(staff_profile_id) REFERENCES staff_profiles(id),
        CONSTRAINT fk_cn_patient FOREIGN KEY(patient_id) REFERENCES patients(id),
        CONSTRAINT fk_cn_doctor FOREIGN KEY(doctor_id) REFERENCES doctors(id),
        CONSTRAINT fk_cn_task FOREIGN KEY(task_id) REFERENCES clinical_team_tasks(id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}
