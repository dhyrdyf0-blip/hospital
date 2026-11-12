<?php
// شغّلي هذا الملف مرة واحدة بعد استيراد قاعدة البيانات ثم احذفيه فوراً.
require_once __DIR__.'/../config/database.php';
$name='مدير النظام'; $username='admin'; $password='admin@123';
$hash=password_hash($password,PASSWORD_DEFAULT);
$stmt=$pdo->prepare("INSERT INTO users(full_name,username,password,role) VALUES(?,?,?,'admin') ON DUPLICATE KEY UPDATE password=VALUES(password),full_name=VALUES(full_name),role='admin'");
$stmt->execute([$name,$username,$hash]);
echo "تم إعداد حساب المدير. اسم المستخدم: admin — كلمة المرور: Admin@12345. احذفي هذا الملف الآن.";
