<?php
declare(strict_types=1);

function hospital_rx_positive_id(mixed $value): int {
    if ((!is_string($value) && !is_int($value)) || !preg_match('/^[1-9][0-9]{0,9}$/D',(string)$value) || (int)$value>2147483647) {
        throw new DomainException('يجب اختيار سجل صحيح وإدخال كمية صرف صحيحة وموجبة.');
    }
    return (int)$value;
}

/** Only numeric medicine IDs and positive integer quantities are accepted, never the search text. */
function hospital_rx_input(array $post): array {
    $medicines=$post['rx_medicine']??[];
    $quantities=$post['rx_quantity']??[];
    if (!is_array($medicines)||!is_array($quantities)||!array_is_list($medicines)||!array_is_list($quantities)||count($medicines)!==count($quantities)||count($medicines)>20) {
        throw new DomainException('بنود الوصفة غير صالحة. الحد الأقصى عشرون بندًا.');
    }
    $items=[];
    foreach ($medicines as $i=>$raw) {
        $quantity=$quantities[$i];
        if ($raw==='' && $quantity==='') continue;
        $id=hospital_rx_positive_id($raw);
        if (isset($items[$id])) throw new DomainException('لا تكرر الدواء في الوصفة؛ حدد كمية إجمالية في بند واحد.');
        $items[$id]=hospital_rx_positive_id($quantity);
    }
    ksort($items,SORT_NUMERIC);
    return $items;
}

/** Per-medicine clinical instructions are explicit, never inferred from stock quantity. */
function hospital_rx_doses(array $post,bool $required): array {
    $medicines=$post['rx_medicine']??[];
    $quantities=$post['rx_quantity']??[];
    if (!is_array($medicines)||!is_array($quantities)||!array_is_list($medicines)||!array_is_list($quantities)||count($medicines)!==count($quantities)||count($medicines)>20) throw new DomainException('بنود الوصفة غير صالحة.');
    $doses=$post['rx_dose']??array_fill(0,count($medicines),'');
    if (!is_array($doses)||!array_is_list($doses)||count($doses)!==count($medicines)) throw new DomainException('تعليمات الجرعات غير صالحة.');
    $result=[];
    foreach($medicines as $i=>$raw) {
        if (!is_string($doses[$i])) throw new DomainException('تعليمات الجرعة غير صالحة.');
        $dose=trim($doses[$i]);
        if ($raw===''&&$quantities[$i]==='') {
            if ($dose!=='') throw new DomainException('اختر الدواء والكمية قبل إدخال الجرعة.');
            continue;
        }
        $id=hospital_rx_positive_id($raw);
        if ($dose===''&&$required) throw new DomainException('حدد الجرعة وتعليمات الاستخدام لكل دواء قبل اعتماد الوصفة.');
        if ($dose!==''&&!preg_match('/^[^\\p{C}\\r\\n]{1,255}$/uD',$dose)) throw new DomainException('تعليمات الجرعة يجب ألا تتجاوز 255 حرفًا، دون محارف تحكم.');
        $result[$id]=$dose===''?null:$dose;
    }
    return $result;
}

/** Bounded failed-create form recovery, keeping rows aligned and UTF-8 instructions intact. */
function hospital_rx_recovery(array $post): ?array {
    $rx=[];
    foreach (['rx_medicine','rx_quantity'] as $key) {
        if (!is_array($post[$key]??null)||!array_is_list($post[$key])) return null;
        $rx[$key]=array_map(static fn($v)=>is_string($v)?substr($v,0,20):'',array_slice($post[$key],0,20));
    }
    if (count($rx['rx_medicine'])!==count($rx['rx_quantity'])) return null;
    $raw=$post['rx_dose']??[];
    $rx['rx_dose']=[];
    for($i=0;$i<count($rx['rx_medicine']);$i++) {
        $value=is_array($raw)&&array_is_list($raw)&&is_string($raw[$i]??null)?$raw[$i]:'';
        // The pattern fallback also preserves whole UTF-8 characters on restricted hosts.
        $rx['rx_dose'][]=function_exists('mb_substr')?mb_substr($value,0,255,'UTF-8'):(preg_match('/^.{0,255}/us',$value,$match)?$match[0]:'');
    }
    $rx['rx_action']=($post['rx_action']??null)==='approve'?'approve':'draft';
    return $rx;
}

function hospital_rx_actor(PDO $pdo,array $roles): array {
    $id=hospital_rx_positive_id($_SESSION['user_id']??0);
    $s=$pdo->prepare('SELECT id,role FROM users WHERE id=? AND is_active=1 AND archived_at IS NULL');
    $s->execute([$id]); $actor=$s->fetch();
    if (!$actor||!in_array($actor['role'],$roles,true)||$actor['role']!==($_SESSION['role']??'')) {
        throw new DomainException('ليس لديك صلاحية لهذه العملية.');
    }
    return $actor;
}

/** Check the source clinical record and owning doctor's account, not submitted patient/doctor text. */
function hospital_rx_record(PDO $pdo,int $recordId,bool $lock=false): array {
    $actor=hospital_rx_actor($pdo,['admin','doctor']);
    $s=$pdo->prepare('SELECT m.id,m.patient_id,m.doctor_id,m.prescription,p.full_name AS patient,d.full_name AS doctor FROM medical_records m JOIN patients p ON p.id=m.patient_id AND p.archived_at IS NULL JOIN doctors d ON d.id=m.doctor_id AND d.archived_at IS NULL WHERE m.id=? AND m.archived_at IS NULL'.($lock?' FOR UPDATE':''));
    $s->execute([$recordId]); $record=$s->fetch();
    if (!$record) throw new DomainException('السجل الطبي غير متاح.');
    if ($actor['role']==='doctor') {
        // Reuse the same account-to-doctor policy as booking and the visit flow.
        $doctor=hospital_active_doctor($pdo,(int)$actor['id'],$lock);
        if (!$doctor||(int)$doctor['id']!==(int)$record['doctor_id']) throw new DomainException('الوصفة تخص سجل طبيب آخر أو ملف الطبيب غير مكتمل.');
    }
    return $record;
}

function hospital_rx_get(PDO $pdo,int $recordId,bool $lock=false): ?array {
    $s=$pdo->prepare('SELECT * FROM prescriptions WHERE medical_record_id=?'.($lock?' FOR UPDATE':''));
    $s->execute([$recordId]); $row=$s->fetch();
    return $row?:null;
}

function hospital_rx_items(PDO $pdo,int $prescriptionId,bool $lock=false): array {
    $s=$pdo->prepare('SELECT * FROM prescription_items WHERE prescription_id=? ORDER BY medicine_id'.($lock?' FOR UPDATE':''));
    $s->execute([$prescriptionId]); return $s->fetchAll();
}

function hospital_rx_labels(): array {
    return ['draft'=>'مسودة وصفة','approved'=>'جديد، بانتظار الصرف','in_progress'=>'قيد الصرف','dispensed'=>'تم الصرف','cancelled'=>'ملغي'];
}

/** Called within the same medical-record transaction after insertion/update. */
function save_record_prescription(PDO $pdo,int $recordId,array $post): void {
    if (!array_key_exists('rx_form',$post)) return; // old forms/immutable prescription display
    if (($post['rx_form']??null)!=='1') throw new DomainException('نموذج الوصفة غير صالح.');
    if (!$pdo->inTransaction()) throw new LogicException('Prescription requires the clinical transaction.');
    $record=hospital_rx_record($pdo,$recordId,true);
    $actor=hospital_rx_actor($pdo,['admin','doctor']);
    if($actor['role']==='doctor'){
        require_once __DIR__.'/patient_team.php';
        patient_team_apply($pdo,(int)$record['patient_id'],(int)$record['doctor_id'],$post);
    }
    $existing=hospital_rx_get($pdo,$recordId,true);
    if ($existing&&$existing['status']!=='draft') throw new DomainException('الوصفة معتمدة أو منتهية؛ لا يمكن تعديل بنودها.');
    $action=$post['rx_action']??'draft';
    if (!in_array($action,['draft','approve'],true)) throw new DomainException('إجراء الوصفة غير صالح.');
    $items=hospital_rx_input($post);
    $doses=hospital_rx_doses($post,$action==='approve');
    if (!$items) {
        if ($action==='approve') throw new DomainException('أضف بند دواء واحدًا على الأقل لاعتماد الوصفة.');
        // A deliberately emptied draft can be discarded, but an approved or dispensed prescription is never deleted.
        if ($existing) {
            $pdo->prepare('DELETE FROM prescription_items WHERE prescription_id=?')->execute([$existing['id']]);
            $pdo->prepare("DELETE FROM prescriptions WHERE id=? AND status='draft'")->execute([$existing['id']]);
            audit_event($pdo,'discard_draft','prescriptions',(int)$existing['id']);
        }
        return;
    }
    $medicineRows=[];
    foreach ($items as $id=>$quantity) {
        // Sorted IDs keep concurrent prescriptions/dispensings consistent. Quantity is NOT deducted here.
        $s=$pdo->prepare('SELECT id,name,dispensing_unit,expiry_date FROM medicines WHERE archived_at IS NULL AND id=? FOR UPDATE');
        $s->execute([$id]); $medicine=$s->fetch();
        if (!$medicine||trim((string)$medicine['dispensing_unit'])==='') throw new DomainException('أحد الأدوية غير متاح أو لم يحدد الصيدلي وحدة صرفه المعتمدة.');
        if ($medicine['expiry_date']!==null && $medicine['expiry_date']<date('Y-m-d')) throw new DomainException('لا يمكن اعتماد دواء منتهي الصلاحية.');
        $medicineRows[$id]=$medicine;
    }
    if ($existing) {
        $prescriptionId=(int)$existing['id'];
        $pdo->prepare('DELETE FROM prescription_items WHERE prescription_id=?')->execute([$prescriptionId]);
    } else {
        $pdo->prepare('INSERT INTO prescriptions(medical_record_id,patient_id,doctor_id,created_by) VALUES(?,?,?,?)')->execute([$recordId,$record['patient_id'],$record['doctor_id'],$actor['id']]);
        $prescriptionId=(int)$pdo->lastInsertId();
    }
    $s=$pdo->prepare('INSERT INTO prescription_items(prescription_id,medicine_id,medicine_name,quantity,dispensing_unit,dose_instructions) VALUES(?,?,?,?,?,?)');
    foreach ($items as $medicineId=>$quantity) {
        $medicine=$medicineRows[$medicineId];
        $s->execute([$prescriptionId,$medicineId,$medicine['name'],$quantity,$medicine['dispensing_unit'],$doses[$medicineId]??null]);
    }
    if ($action==='approve') {
        $s=$pdo->prepare("UPDATE prescriptions SET status='approved',approved_by=?,approved_at=NOW() WHERE id=? AND status='draft'");
        $s->execute([$actor['id'],$prescriptionId]);
        if ($s->rowCount()!==1) throw new DomainException('تغيرت حالة الوصفة؛ أعد تحميل الصفحة.');
    }
    audit_event($pdo,$action==='approve'?'approve':($existing?'update_draft':'create_draft'),'prescriptions',$prescriptionId);
}

function hospital_cancel_prescription(PDO $pdo,int $recordId): void {
    $pdo->beginTransaction();
    try {
        hospital_rx_record($pdo,$recordId,true);
        $actor=hospital_rx_actor($pdo,['admin','doctor']);
        $existing=hospital_rx_get($pdo,$recordId,true);
        if (!$existing||!in_array($existing['status'],['approved','in_progress'],true)) throw new DomainException('لا يمكن إلغاء وصفة صُرفت أو لم تعتمد بعد.');
        $s=$pdo->prepare("UPDATE prescriptions SET status='cancelled',cancelled_by=?,cancelled_at=NOW() WHERE id=? AND status IN ('approved','in_progress')");
        $s->execute([$actor['id'],$existing['id']]);
        if ($s->rowCount()!==1) throw new DomainException('تغيرت حالة الوصفة؛ أعد تحميل الصفحة.');
        audit_event($pdo,'cancel','prescriptions',(int)$existing['id']);
        $pdo->commit();
    } catch(Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); throw $e; }
}

/** Mark a durable request in progress without touching inventory. The same lock order as dispensing/cancellation. */
function hospital_start_dispensing(PDO $pdo,int $id): bool {
    $actor=hospital_rx_actor($pdo,['admin','pharmacist']);
    $s=$pdo->prepare('SELECT medical_record_id FROM prescriptions WHERE id=?');$s->execute([$id]);$recordId=$s->fetchColumn();
    if (!$recordId) throw new DomainException('الوصفة غير موجودة.');
    $pdo->beginTransaction();
    try {
        $s=$pdo->prepare('SELECT m.id FROM medical_records m JOIN patients p ON p.id=m.patient_id AND p.archived_at IS NULL WHERE m.id=? AND m.archived_at IS NULL FOR UPDATE');
        $s->execute([$recordId]);
        if (!$s->fetchColumn()) throw new DomainException('السجل الطبي أو ملف المريض لم يعد نشطًا.');
        $s=$pdo->prepare('SELECT status FROM prescriptions WHERE id=? FOR UPDATE');$s->execute([$id]);$status=$s->fetchColumn();
        if ($status==='in_progress') {$pdo->commit();return false;}
        if ($status!=='approved') throw new DomainException('لا يمكن بدء صرف وصفة منتهية أو غير معتمدة.');
        $s=$pdo->prepare("UPDATE prescriptions SET status='in_progress',started_by=?,started_at=NOW() WHERE id=? AND status='approved'");
        $s->execute([$actor['id'],$id]);
        if ($s->rowCount()!==1) throw new DomainException('تغيرت حالة الوصفة؛ أعد تحميل الصفحة.');
        audit_event($pdo,'start_dispensing','prescriptions',$id);
        $pdo->commit();return true;
    } catch(Throwable $e) {if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}

/** Dispense the entire approved/in-progress prescription atomically. No partial or duplicate deduction. */
function hospital_dispense_prescription(PDO $pdo,int $id): bool {
    $actor=hospital_rx_actor($pdo,['admin','pharmacist']);
    $s=$pdo->prepare('SELECT medical_record_id FROM prescriptions WHERE id=?');$s->execute([$id]);$recordId=$s->fetchColumn();
    if (!$recordId) throw new DomainException('الوصفة غير موجودة.');
    $pdo->beginTransaction();
    try {
        $s=$pdo->prepare('SELECT id FROM medical_records WHERE id=? FOR UPDATE');$s->execute([$recordId]);$s->fetchColumn();
        $s=$pdo->prepare('SELECT * FROM prescriptions WHERE id=? FOR UPDATE');
        $s->execute([$id]); $rx=$s->fetch();
        if (!$rx) throw new DomainException('الوصفة غير موجودة.');
        if ($rx['status']==='dispensed') { $pdo->commit(); return false; }
        if (!in_array($rx['status'],['approved','in_progress'],true)) throw new DomainException('لا يمكن صرف وصفة غير معتمدة أو ملغاة.');
        $s=$pdo->prepare('SELECT m.id FROM medical_records m JOIN patients p ON p.id=m.patient_id AND p.archived_at IS NULL WHERE m.id=? AND m.archived_at IS NULL FOR UPDATE');
        $s->execute([$rx['medical_record_id']]);
        if (!$s->fetchColumn()) throw new DomainException('السجل الطبي أو ملف المريض لم يعد نشطًا.');
        $items=hospital_rx_items($pdo,$id,true);
        if (!$items) throw new DomainException('لا توجد بنود دوائية في الوصفة.');
        $medicineRows=[];
        // Check every item before any stock update; locks stay held until commit.
        foreach ($items as $item) {
            $quantity=(int)$item['quantity'];
            $s=$pdo->prepare('SELECT * FROM medicines WHERE id=? AND archived_at IS NULL FOR UPDATE');
            $s->execute([$item['medicine_id']]); $medicine=$s->fetch();
            if (!$medicine||$quantity<1||trim((string)$medicine['dispensing_unit'])===''||$medicine['dispensing_unit']!==$item['dispensing_unit']) {
                throw new DomainException('أحد الأدوية لم يعد متاحًا أو تغيرت وحدة صرفه. راجع الوصفة.');
            }
            if ($medicine['expiry_date']!==null && $medicine['expiry_date']<date('Y-m-d')) throw new DomainException('لا يمكن صرف دواء منتهي الصلاحية.');
            if ((int)$medicine['quantity']<$quantity) throw new DomainException('الرصيد لا يكفي لصرف جميع البنود. لم يخصم أي دواء.');
            $medicineRows[(int)$medicine['id']]=$medicine;
        }
        foreach ($items as $item) {
            $quantity=(int)$item['quantity']; $medicine=$medicineRows[(int)$item['medicine_id']];
            $before=(int)$medicine['quantity']; $after=$before-$quantity;
            $s=$pdo->prepare('UPDATE medicines SET quantity=quantity-? WHERE id=? AND quantity>=? AND archived_at IS NULL');
            $s->execute([$quantity,$item['medicine_id'],$quantity]);
            if ($s->rowCount()!==1) throw new DomainException('الرصيد تغير؛ لم يخصم أي دواء.');
            audit_mutation($pdo,'update','medicines',(int)$item['medicine_id']);
            // Unique prescription_item_id is an additional database guard against duplicate movement.
            $pdo->prepare('INSERT INTO medicine_stock_movements(prescription_item_id,medicine_id,quantity,dispensing_unit,quantity_before,quantity_after,actor_id) VALUES(?,?,?,?,?,?,?)')
                ->execute([$item['id'],$item['medicine_id'],$quantity,$item['dispensing_unit'],$before,$after,$actor['id']]);
        }
        $s=$pdo->prepare("UPDATE prescriptions SET status='dispensed',dispensed_by=?,dispensed_at=NOW(),started_by=COALESCE(started_by,?),started_at=COALESCE(started_at,NOW()) WHERE id=? AND status IN ('approved','in_progress')");
        $s->execute([$actor['id'],$actor['id'],$id]);
        if ($s->rowCount()!==1) throw new DomainException('تغيرت حالة الوصفة؛ أعد تحميل الصفحة.');
        audit_event($pdo,'dispense','prescriptions',$id);
        $pdo->commit(); return true;
    } catch (Throwable $e) { if($pdo->inTransaction())$pdo->rollBack(); throw $e; }
}

/** Called by the archive transaction while its parent row lock is held. */
function hospital_prescription_archive_guard(PDO $pdo,string $table,int $id,bool $restore): void {
    if ($restore||!in_array($table,['medical_records','medicines','patients','doctors'],true)) return;
    if (!$pdo->inTransaction()) throw new LogicException('Prescription archive guard requires a transaction.');
    $query=match($table) {
        'medical_records'=>"SELECT id FROM prescriptions WHERE medical_record_id=? AND status IN ('draft','approved','in_progress') LIMIT 1 FOR UPDATE",
        'patients'=>"SELECT id FROM prescriptions WHERE patient_id=? AND status IN ('draft','approved','in_progress') LIMIT 1 FOR UPDATE",
        'doctors'=>"SELECT id FROM prescriptions WHERE doctor_id=? AND status IN ('draft','approved','in_progress') LIMIT 1 FOR UPDATE",
        'medicines'=>"SELECT p.id FROM prescriptions p JOIN prescription_items i ON i.prescription_id=p.id WHERE i.medicine_id=? AND p.status IN ('draft','approved','in_progress') LIMIT 1 FOR UPDATE",
    };
    $s=$pdo->prepare($query);$s->execute([$id]);
    if ($s->fetchColumn()) throw new DomainException('السجل مرتبط بوصفة نشطة. أنهِ الوصفة أو ألغِها قبل الأرشفة.');
}

function hospital_set_medicine_unit(PDO $pdo,int $id,string $unit): void {
    hospital_rx_actor($pdo,['admin','pharmacist']);
    $unit=trim($unit);
    if ($unit===''||!preg_match('/^[^\p{C}\r\n]{1,80}$/uD',$unit)) throw new DomainException('أدخل وحدة صرف واضحة، مثل قرص أو عبوة، بحد أقصى 80 حرفًا.');
    $pdo->beginTransaction();
    try {
        $s=$pdo->prepare('SELECT quantity,dispensing_unit FROM medicines WHERE id=? AND archived_at IS NULL FOR UPDATE');$s->execute([$id]);$medicine=$s->fetch();
        if (!$medicine) throw new DomainException('الدواء غير متاح.');
        $previous=trim((string)$medicine['dispensing_unit']);
        if ($previous!==''&&$previous!==$unit) {
            $s=$pdo->prepare('SELECT id FROM prescription_items WHERE medicine_id=? LIMIT 1 FOR UPDATE');$s->execute([$id]);
            if ((int)$medicine['quantity']!==0||$s->fetchColumn()) throw new DomainException('لا يمكن تغيير وحدة صرف دواء له رصيد أو سجل وصفات. أنشئ تعريف دواء بوحدة مستقلة بدل تغيير معنى الكميات القديمة.');
        }
        if ($previous!==$unit) {
            $pdo->prepare('UPDATE medicines SET dispensing_unit=? WHERE id=?')->execute([$unit,$id]);
            audit_mutation($pdo,'update','medicines',$id);
        }
        $pdo->commit();
    } catch(Throwable $e) {if($pdo->inTransaction())$pdo->rollBack();throw $e;}
}

function hospital_rx_render_items(array $items): void {
    if (!$items) { echo '<p class="muted">لا توجد بنود دوائية منظمة.</p>'; return; }
    echo '<ul class="rx-items">';
    foreach ($items as $item) echo '<li>'.e($item['medicine_name']).' — '.(int)$item['quantity'].' '.e($item['dispensing_unit']).'<br><span>الجرعة: '.e(trim((string)($item['dose_instructions']??''))!==''?$item['dose_instructions']:'غير مسجلة').'</span></li>';
    echo '</ul>';
}

/** Inline status for the authorized clinical list. Does not reveal extra patient details. */
function render_record_prescription(PDO $pdo,int $id): void {
    $rx=hospital_rx_get($pdo,$id);
    if ($rx) {
        echo '<p><b>'.e(hospital_rx_labels()[$rx['status']]).'</b></p>';
        hospital_rx_render_items(hospital_rx_items($pdo,(int)$rx['id']));
    }
}

function prescription_fields(PDO $pdo,?int $recordId,?array $post=null): void {
    $rx=$recordId?hospital_rx_get($pdo,$recordId):null;
    echo '<fieldset class="wide prescription-fields" style="min-width:0;border:1px solid #d6e1e4;border-radius:12px;padding:1rem"><legend>بنود الأدوية المنظمة</legend>';
    if ($rx&&$rx['status']!=='draft') {
        echo '<p><b>'.e(hospital_rx_labels()[$rx['status']]).'</b>؛ البنود للقراءة فقط بعد الاعتماد.</p>';
        hospital_rx_render_items(hospital_rx_items($pdo,(int)$rx['id']));
        echo '</fieldset>'; return;
    }
    $medicines=$pdo->query("SELECT id,name,dispensing_unit FROM medicines WHERE archived_at IS NULL AND dispensing_unit IS NOT NULL AND TRIM(dispensing_unit)<>'' AND (expiry_date IS NULL OR expiry_date>=CURRENT_DATE()) ORDER BY name,id")->fetchAll();
    $selected=$rx?hospital_rx_items($pdo,(int)$rx['id']):[];
    if ($post&&is_array($post['rx_medicine']??null)&&is_array($post['rx_quantity']??null)) {
        $selected=[];
        foreach(array_slice($post['rx_medicine'],0,20) as $key=>$id) {
            if (!is_scalar($id)||!is_scalar($post['rx_quantity'][$key]??null)) continue;
            $selected[]=['medicine_id'=>(string)$id,'quantity'=>(string)$post['rx_quantity'][$key],'dose_instructions'=>is_string($post['rx_dose'][$key]??null)?$post['rx_dose'][$key]:''];
        }
    }
    echo '<p class="field-hint">اختر دواءً من القائمة وحدد كمية صرف صحيحة وموجبة والجرعة وتعليمات الاستخدام قبل الاعتماد. يمكن حفظ مسودة، أو اعتمادها وإرسالها لطابور الصيدلية. لا يُخصم المخزون عند كتابة الوصفة.</p>';
    if (!$medicines) echo '<p class="alert danger" role="status">لا توجد أدوية صالحة بوحدة صرف محددة. اطلب من الصيدلية استكمال وحدات الأدوية أولًا.</p>';
    echo '<input type="hidden" name="rx_form" value="1">';
    // Avoid losing draft instructions when JavaScript is unavailable. Five initial rows and up to 20 total.
    $visible=max(5,min(20,count($selected)));
    for ($i=0;$i<20;$i++) {
        if ($i===$visible) echo '<details><summary>بنود دوائية إضافية (حتى 20 بندًا)</summary>';
        $value=(string)($selected[$i]['medicine_id']??'');
        echo '<div class="rx-line" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,14rem),1fr));gap:.75rem;margin:.75rem 0"><label>الدواء '.($i+1).'<select name="rx_medicine[]"><option value="">اختر دواءً</option>';
        $found=false;
        foreach($medicines as $medicine) {
            $isSelected=(string)$medicine['id']===$value;if($isSelected)$found=true;
            echo '<option value="'.(int)$medicine['id'].'"'.($isSelected?' selected':'').'>'.e($medicine['name'].' — '.$medicine['dispensing_unit']).'</option>';
        }
        if($value!==''&&!$found)echo '<option value="'.e($value).'" selected>اختيار غير متاح، اختر دواءً آخر</option>';
        echo '</select></label><label>كمية الصرف<input type="number" name="rx_quantity[]" min="1" max="2147483647" step="1" value="'.e($selected[$i]['quantity']??'').'"></label><label>الجرعة وتعليمات الاستخدام<input type="text" name="rx_dose[]" maxlength="255" value="'.e($selected[$i]['dose_instructions']??'').'" placeholder="كما حددها الطبيب"></label></div>';
    }
    if($visible<20)echo '</details>';
    $approve=($post['rx_action']??'')==='approve';
    echo '<label>إجراء الوصفة<select name="rx_action" data-search="false"><option value="draft">حفظ مسودة</option><option value="approve"'.($approve?' selected':'').'>اعتماد الوصفة وإرسالها للصيدلية</option></select></label></fieldset>';
}

/** Load complete immutable prescription details for one display page (no per-row SQL or truncation). */
function hospital_rx_grouped_items(PDO $pdo,array $rows): array {
    $ids=array_map(fn($row)=>(int)$row['id'],$rows);
    if (!$ids) return [];
    $s=$pdo->prepare('SELECT * FROM prescription_items WHERE prescription_id IN ('.implode(',',array_fill(0,count($ids),'?')).') ORDER BY prescription_id,medicine_id');
    $s->execute($ids); $result=[];
    foreach($s->fetchAll() as $item) $result[(int)$item['prescription_id']][]=$item;
    return $result;
}

function hospital_rx_history_date(mixed $value): string {
    if ($value===null||$value==='') return '';
    if (!is_string($value)||!preg_match('/^[0-9]{4}-[0-9]{2}-[0-9]{2}$/D',$value)) throw new DomainException('تاريخ الفلترة غير صالح.');
    $date=DateTimeImmutable::createFromFormat('!Y-m-d',$value);
    if (!$date||$date->format('Y-m-d')!==$value||(int)substr($value,0,4)<1000) throw new DomainException('تاريخ الفلترة غير صالح.');
    return $value;
}

/** Terminal requests only; historical rows remain visible after related soft archives. */
function hospital_dispensing_history(PDO $pdo,array $filters): array {
    hospital_rx_actor($pdo,['admin','pharmacist']);
    $patient=$filters['patient']??'';
    if (!is_string($patient)||!preg_match('/^.{0,150}$/usD',$patient)) throw new DomainException('بحث المريض غير صالح.');
    $patient=trim($patient);
    $from=hospital_rx_history_date($filters['from']??null);
    $to=hospital_rx_history_date($filters['to']??null);
    if ($from!==''&&$to!==''&&$from>$to) throw new DomainException('تاريخ البداية بعد تاريخ النهاية.');
    $status=$filters['status']??'';
    if (!in_array($status,['','dispensed','cancelled'],true)) throw new DomainException('حالة الطلب غير صالحة.');
    $page=filter_var($filters['page']??1,FILTER_VALIDATE_INT)?:1;
    $size=25;
    $conditions=["r.status IN ('dispensed','cancelled')"];
    $params=[];
    if ($patient!=='') {
        $term='%'.str_replace(['!','%','_'],['!!','!%','!_'],$patient).'%';
        $conditions[]="(p.full_name LIKE ? ESCAPE '!' OR p.patient_number LIKE ? ESCAPE '!')";
        $params[]=$term;$params[]=$term;
    }
    if ($from!=='') {$conditions[]='COALESCE(r.approved_at,r.created_at)>=?';$params[]=$from.' 00:00:00';}
    if ($to!=='') {$conditions[]='COALESCE(r.approved_at,r.created_at)<=?';$params[]=$to.' 23:59:59';}
    if ($status!=='') {$conditions[]='r.status=?';$params[]=$status;}
    $sql=' FROM prescriptions r JOIN patients p ON p.id=r.patient_id JOIN doctors d ON d.id=r.doctor_id LEFT JOIN users u ON u.id=r.dispensed_by LEFT JOIN users cu ON cu.id=r.cancelled_by WHERE '.implode(' AND ',$conditions);
    $s=$pdo->prepare('SELECT COUNT(*)'.$sql);$s->execute($params);$total=(int)$s->fetchColumn();
    $pages=max(1,(int)ceil($total/$size));$page=max(1,min($page,$pages));
    $s=$pdo->prepare('SELECT r.*,COALESCE(r.approved_at,r.created_at) request_at,p.full_name patient,p.patient_number,d.full_name doctor,u.full_name pharmacist,cu.full_name cancelled_actor'.$sql.' ORDER BY COALESCE(r.dispensed_at,r.cancelled_at,r.approved_at,r.created_at) DESC,r.id DESC LIMIT ? OFFSET ?');
    foreach($params as $i=>$param)$s->bindValue($i+1,$param,PDO::PARAM_STR);
    $s->bindValue(count($params)+1,$size,PDO::PARAM_INT);
    $s->bindValue(count($params)+2,($page-1)*$size,PDO::PARAM_INT);
    $s->execute();$rows=$s->fetchAll();
    return ['rows'=>$rows,'items'=>hospital_rx_grouped_items($pdo,$rows),'total'=>$total,'page'=>$page,'pages'=>$pages,'patient'=>$patient,'from'=>$from,'to'=>$to,'status'=>$status];
}
