<?php
function record_edit_definitions(): array {
    $patient = ['المريض','reference','patients','full_name'];
    $doctor = ['الطبيب','reference','doctors','full_name'];
    return [
        'departments'=>['table'=>'departments','title'=>'تعديل القسم','roles'=>['admin'],'fields'=>[
            'name'=>['اسم القسم','text',120,true], 'description'=>['الوصف','textarea',65535,false]]],
        'doctors'=>['table'=>'doctors','title'=>'تعديل بيانات الطبيب','roles'=>['admin','reception'],'fields'=>[
            'department_id'=>['القسم','reference','departments','name'], 'full_name'=>['اسم الطبيب','text',150,true],
            'specialization'=>['التخصص','text',150,false], 'phone'=>['رقم الهاتف','text',30,false],
            'email'=>['البريد الإلكتروني','email',150,false], 'consultation_fee'=>['رسوم المعاينة','money']]],
        'appointments'=>['table'=>'appointments','title'=>'تعديل الموعد','roles'=>['admin','reception','doctor'],'fields'=>[
            'patient_id'=>$patient,'doctor_id'=>$doctor,'appointment_date'=>['تاريخ الموعد','date',true],
            'appointment_time'=>['وقت الموعد','time'],'status'=>['الحالة','enum',['scheduled'=>'محجوز','completed'=>'مكتمل','cancelled'=>'ملغى']],
            'notes'=>['ملاحظات','textarea',65535,false]]],
        'medical_records'=>['table'=>'medical_records','title'=>'تعديل السجل الطبي','roles'=>['admin','doctor'],'fields'=>[
            'patient_id'=>$patient,'doctor_id'=>$doctor,'diagnosis'=>['التشخيص','textarea',65535,true],
            'treatment'=>['العلاج','textarea',65535,false],'prescription'=>['الوصفة الطبية','textarea',65535,false]]],
        'laboratory'=>['table'=>'lab_requests','title'=>'تعديل طلب الفحص','roles'=>['admin','doctor','lab'],'fields'=>[
            'patient_id'=>$patient,'doctor_id'=>$doctor,'test_id'=>['الفحص','reference','lab_tests','test_name'],
            'status'=>['الحالة','enum',['pending'=>'قيد الانتظار','completed'=>'مكتمل','cancelled'=>'ملغى']],
            'result'=>['نتيجة الفحص','textarea',65535,false]]],
        'pharmacy'=>['table'=>'medicines','title'=>'تعديل الدواء','roles'=>['admin','pharmacist'],'fields'=>[
            'name'=>['اسم الدواء','text',150,true], 'category'=>['التصنيف','text',100,false],
            'quantity'=>['الكمية','integer'], 'unit_price'=>['سعر الوحدة','money'], 'expiry_date'=>['تاريخ الصلاحية','date',false]]],
        'billing'=>['table'=>'invoices','title'=>'تعديل الفاتورة','roles'=>['admin','accountant','reception'],'fields'=>[
            'patient_id'=>$patient,'total_amount'=>['إجمالي الفاتورة','money']]],
        'admissions'=>['table'=>'admissions','title'=>'تعديل التنويم','roles'=>['admin','reception'],'fields'=>[
            'patient_id'=>$patient,'room_id'=>['الغرفة','reference','rooms','room_number'],
            'admission_date'=>['تاريخ الدخول','date',true],'discharge_date'=>['تاريخ الخروج','date',false]]],
    ];
}
