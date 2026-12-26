<?php
require_once __DIR__.'/../includes/functions.php';
require_once __DIR__.'/../includes/clinical.php';
require_role(['admin','doctor']);
clinical_require_doctor($pdo);
if ($_SERVER['REQUEST_METHOD']!=='POST') {
    header('Allow: POST');render_error(405,'عملية غير صالحة','ابدأ الزيارة من إجراء الموعد.');
}
verify_csrf();
$id=clinical_id($_POST['appointment_id']??'');
if (!$id) render_error(400,'موعد غير صالح','اختر موعدًا صالحًا.');
try {
    $visit=clinical_start_visit($pdo,$id);
    redirect('appointments/visit.php?id='.$visit);
} catch (Throwable $error) {
    flash($error instanceof DomainException?$error->getMessage():operation_error($error,'تعذر بدء الزيارة.'),'danger');
    redirect('appointments/index.php');
}
