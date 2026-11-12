CREATE DATABASE IF NOT EXISTS shifa_hospital CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE shifa_hospital;
SET FOREIGN_KEY_CHECKS=0;
DROP TABLE IF EXISTS payments, invoices, admissions, rooms, medicines, lab_requests, lab_tests, medical_records, appointments, doctors, patients, departments, users;
SET FOREIGN_KEY_CHECKS=1;

CREATE TABLE users (
 id INT AUTO_INCREMENT PRIMARY KEY, full_name VARCHAR(150) NOT NULL,
 username VARCHAR(80) NOT NULL UNIQUE, password VARCHAR(255) NOT NULL,
 role ENUM('admin','doctor','reception','pharmacist','accountant','lab') NOT NULL,
 is_active TINYINT(1) NOT NULL DEFAULT 1, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE departments (
 id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL UNIQUE,
 description TEXT, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE patients (
 id INT AUTO_INCREMENT PRIMARY KEY, patient_number VARCHAR(30) NOT NULL UNIQUE,
 full_name VARCHAR(150) NOT NULL, gender ENUM('male','female') NOT NULL,
 birth_date DATE NULL, phone VARCHAR(30), address VARCHAR(255), blood_type VARCHAR(5),
 emergency_contact VARCHAR(30), created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE doctors (
 id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NULL UNIQUE, department_id INT NOT NULL,
 full_name VARCHAR(150) NOT NULL, specialization VARCHAR(150), phone VARCHAR(30),
 email VARCHAR(150), consultation_fee DECIMAL(10,2) NOT NULL DEFAULT 0,
 CONSTRAINT fk_doctor_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE SET NULL,
 CONSTRAINT fk_doctor_department FOREIGN KEY(department_id) REFERENCES departments(id)
) ENGINE=InnoDB;
CREATE TABLE appointments (
 id INT AUTO_INCREMENT PRIMARY KEY, patient_id INT NOT NULL, doctor_id INT NOT NULL,
 appointment_date DATE NOT NULL, appointment_time TIME NOT NULL,
 status ENUM('scheduled','completed','cancelled') NOT NULL DEFAULT 'scheduled',
 notes TEXT, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_appointment_patient FOREIGN KEY(patient_id) REFERENCES patients(id),
 CONSTRAINT fk_appointment_doctor FOREIGN KEY(doctor_id) REFERENCES doctors(id),
 UNIQUE KEY uq_doctor_slot(doctor_id,appointment_date,appointment_time)
) ENGINE=InnoDB;
CREATE TABLE medical_records (
 id INT AUTO_INCREMENT PRIMARY KEY, patient_id INT NOT NULL, doctor_id INT NOT NULL,
 diagnosis TEXT NOT NULL, treatment TEXT, prescription TEXT,
 record_date DATETIME DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(patient_id) REFERENCES patients(id), FOREIGN KEY(doctor_id) REFERENCES doctors(id)
) ENGINE=InnoDB;
CREATE TABLE lab_tests (
 id INT AUTO_INCREMENT PRIMARY KEY, test_name VARCHAR(150) NOT NULL,
 description TEXT, price DECIMAL(10,2) NOT NULL DEFAULT 0
) ENGINE=InnoDB;
CREATE TABLE lab_requests (
 id INT AUTO_INCREMENT PRIMARY KEY, patient_id INT NOT NULL, doctor_id INT NOT NULL,
 test_id INT NOT NULL, result TEXT, status ENUM('pending','completed','cancelled') DEFAULT 'pending',
 request_date DATETIME DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(patient_id) REFERENCES patients(id), FOREIGN KEY(doctor_id) REFERENCES doctors(id),
 FOREIGN KEY(test_id) REFERENCES lab_tests(id)
) ENGINE=InnoDB;
CREATE TABLE medicines (
 id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(150) NOT NULL, category VARCHAR(100),
 quantity INT NOT NULL DEFAULT 0, unit_price DECIMAL(10,2) NOT NULL DEFAULT 0,
 expiry_date DATE NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE rooms (
 id INT AUTO_INCREMENT PRIMARY KEY, room_number VARCHAR(30) NOT NULL UNIQUE,
 room_type VARCHAR(80), daily_price DECIMAL(10,2) NOT NULL DEFAULT 0,
 status ENUM('available','occupied','maintenance') DEFAULT 'available'
) ENGINE=InnoDB;
CREATE TABLE admissions (
 id INT AUTO_INCREMENT PRIMARY KEY, patient_id INT NOT NULL, room_id INT NOT NULL,
 admission_date DATE NOT NULL, discharge_date DATE NULL,
 status ENUM('admitted','discharged') DEFAULT 'admitted',
 FOREIGN KEY(patient_id) REFERENCES patients(id), FOREIGN KEY(room_id) REFERENCES rooms(id)
) ENGINE=InnoDB;
CREATE TABLE invoices (
 id INT AUTO_INCREMENT PRIMARY KEY, patient_id INT NOT NULL,
 total_amount DECIMAL(10,2) NOT NULL DEFAULT 0, paid_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
 status ENUM('unpaid','partial','paid') DEFAULT 'unpaid',
 invoice_date DATETIME DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(patient_id) REFERENCES patients(id)
) ENGINE=InnoDB;
CREATE TABLE payments (
 id INT AUTO_INCREMENT PRIMARY KEY, invoice_id INT NOT NULL, amount DECIMAL(10,2) NOT NULL,
 payment_method ENUM('cash','card','transfer') DEFAULT 'cash',
 payment_date DATETIME DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(invoice_id) REFERENCES invoices(id)
) ENGINE=InnoDB;

INSERT INTO departments(name,description) VALUES
('الباطنية','قسم الأمراض الباطنية'),('الأطفال','قسم طب الأطفال'),
('الجراحة','قسم الجراحة العامة'),('النسائية والتوليد','قسم النساء والولادة'),
('الطوارئ','قسم الطوارئ'),('العظام','قسم العظام');
INSERT INTO lab_tests(test_name,description,price) VALUES
('صورة دم كاملة CBC','فحص تعداد الدم الكامل',30),('فحص سكر الدم','قياس مستوى السكر',15),
('فحص وظائف الكلى','فحص وظائف الكلى',40),('فحص وظائف الكبد','فحص وظائف الكبد',45);
INSERT INTO rooms(room_number,room_type,daily_price) VALUES
('101','مفردة',150),('102','مفردة',150),('201','مزدوجة',100),('202','مزدوجة',100);
INSERT INTO users(full_name,username,password,role) VALUES
('مدير النظام','admin','$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.','admin');
-- كلمة مرور حساب admin الافتراضي هي: password
