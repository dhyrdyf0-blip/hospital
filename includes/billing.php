<?php
declare(strict_types=1);
const HOSPITAL_MAX_INVOICE_CENTS = 9999999999;
const HOSPITAL_MAX_INVOICE_LINES = 50;

function hospital_billing_decimal(int $cents): string {
    return sprintf('%d.%02d', intdiv($cents, 100), $cents % 100);
}

/** Validate all line values before any write; submitted totals are never trusted. */
function hospital_invoice_validate_lines(array $input): array {
    $names = $input['service_name'] ?? null;
    $quantities = $input['service_quantity'] ?? null;
    $prices = $input['service_unit_price'] ?? null;
    if (!is_array($names) || !is_array($quantities) || !is_array($prices)
        || !array_is_list($names) || !array_is_list($quantities) || !array_is_list($prices)
        || count($names) < 1 || count($names) > HOSPITAL_MAX_INVOICE_LINES
        || count($names) !== count($quantities) || count($names) !== count($prices)) {
        throw new DomainException('أضف بند خدمة واحدًا على الأقل، وبحد أقصى 50 بندًا.');
    }
    $lines = [];
    $total = 0;
    foreach ($names as $i=>$rawName) {
        $rawQuantity = $quantities[$i];
        $rawPrice = $prices[$i];
        if (!is_string($rawName) || !is_string($rawQuantity) || !is_string($rawPrice)) throw new DomainException('تحقق من بيانات بنود الفاتورة.');
        $name = trim($rawName); $quantityText = trim($rawQuantity); $price = trim($rawPrice);
        if (!preg_match('/^.{1,150}$/us', $name) || str_contains($name, "\0")
            || !preg_match('/^[1-9]\d{0,9}$/D', $quantityText) || (int)$quantityText > 2147483647
            || !preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $price)) {
            throw new DomainException('تحقق من اسم الخدمة والكمية الموجبة وسعر الوحدة (حتى منزلتين عشريتين).');
        }
        $quantity = (int)$quantityText;
        $unitCents = form_money_cents($price);
        // Check the bound before multiplying, to avoid integer overflow.
        if ($unitCents > intdiv(HOSPITAL_MAX_INVOICE_CENTS-$total, $quantity)) {
            throw new DomainException('إجمالي الفاتورة يتجاوز الحد المسموح.');
        }
        $lineCents = $quantity*$unitCents;
        $total += $lineCents;
        $lines[] = ['service_name'=>$name, 'quantity'=>$quantity,
            'unit_price'=>hospital_billing_decimal($unitCents),
            'line_total'=>hospital_billing_decimal($lineCents)];
    }
    return ['lines'=>$lines, 'total'=>hospital_billing_decimal($total)];
}

function hospital_invoice_status(int $total, int $paid): string {
    if ($total < $paid) throw new DomainException('لا يمكن جعل إجمالي الفاتورة أقل من المبلغ المدفوع.');
    return $total === $paid ? 'paid' : ($paid > 0 ? 'partial' : 'unpaid');
}

function hospital_invoice_lines(PDO $pdo, int $id): array {
    $query = $pdo->prepare('SELECT service_name,quantity,unit_price,line_total FROM invoice_items WHERE invoice_id=? ORDER BY id');
    $query->execute([$id]);
    return $query->fetchAll();
}

/** Caller must hold the corresponding invoice lock; audit the invoice in the same transaction. */
function hospital_invoice_replace_lines(PDO $pdo, int $id, array $lines): void {
    if (!$pdo->inTransaction()) throw new LogicException('Invoice lines require a transaction.');
    $pdo->prepare('DELETE FROM invoice_items WHERE invoice_id=?')->execute([$id]);
    $insert = $pdo->prepare('INSERT INTO invoice_items(invoice_id,service_name,quantity,unit_price,line_total) VALUES(?,?,?,?,?)');
    foreach ($lines as $line) $insert->execute([$id,$line['service_name'],$line['quantity'],$line['unit_price'],$line['line_total']]);
}

function hospital_invoice_create(PDO $pdo, array $input): int {
    $fields = ['patient_id'=>['المريض','reference','patients','full_name']];
    $values = validate_form_fields($pdo,$fields,$input);
    $validated = hospital_invoice_validate_lines($input);
    $pdo->beginTransaction();
    try {
        lock_form_references($pdo,$fields,$values);
        $status = hospital_invoice_status(form_money_cents($validated['total']),0);
        $pdo->prepare('INSERT INTO invoices(patient_id,total_amount,paid_amount,status) VALUES(?,?,0,?)')
            ->execute([$values['patient_id'],$validated['total'],$status]);
        $id = (int)$pdo->lastInsertId();
        hospital_invoice_replace_lines($pdo,$id,$validated['lines']);
        audit_mutation($pdo,'create','invoices',$id);
        $pdo->commit();
        return $id;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

function hospital_invoice_edit(PDO $pdo, int $id, array $input): void {
    $fields = ['patient_id'=>['المريض','reference','patients','full_name']];
    $values = validate_form_fields($pdo,$fields,$input);
    $pdo->beginTransaction();
    try {
        lock_form_references($pdo,$fields,$values);
        $query = $pdo->prepare('SELECT * FROM invoices WHERE archived_at IS NULL AND id=? FOR UPDATE');
        $query->execute([$id]);
        $current = $query->fetch();
        if (!$current) throw new DomainException('الفاتورة لم تعد متاحة.');
        $structured = (bool)hospital_invoice_lines($pdo,$id);
        if ($structured) {
            $validated = hospital_invoice_validate_lines($input);
            $total = $validated['total'];
        } else {
            // Legacy invoices retain their original amount and no service rows are invented.
            // Explicitly editing the legacy amount remains the existing authorized behavior.
            $legacy = validate_form_fields($pdo,['total_amount'=>['إجمالي الفاتورة','money']],$input);
            $total = $legacy['total_amount'];
        }
        $status = hospital_invoice_status(form_money_cents($total),form_money_cents($current['paid_amount']));
        $pdo->prepare('UPDATE invoices SET patient_id=?,total_amount=?,status=? WHERE id=?')
            ->execute([$values['patient_id'],$total,$status,$id]);
        if ($structured) hospital_invoice_replace_lines($pdo,$id,$validated['lines']);
        audit_mutation($pdo,'update','invoices',$id);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $e;
    }
}

/** Only safe scalar values from failed input are redisplayed. */
function hospital_invoice_draft_lines(array $input): array {
    if (!is_array($input['service_name']??null)) return [];
    $rows=[];
    foreach (array_slice($input['service_name'],0,HOSPITAL_MAX_INVOICE_LINES,true) as $i=>$name) {
        $rows[] = ['service_name'=>is_string($name)?substr($name,0,600):'',
            'quantity'=>is_string($input['service_quantity'][$i]??null)?substr($input['service_quantity'][$i],0,10):'',
            'unit_price'=>is_string($input['service_unit_price'][$i]??null)?substr($input['service_unit_price'][$i],0,12):''];
    }
    return $rows;
}

function hospital_invoice_render_line(array $line = []): void { ?>
<div class="invoice-line form-grid">
    <label>اسم الخدمة<input type="text" name="service_name[]" maxlength="150" value="<?= e($line['service_name']??'') ?>" required></label>
    <label>الكمية<input type="number" name="service_quantity[]" min="1" max="2147483647" step="1" value="<?= e($line['quantity']??'1') ?>" required></label>
    <label>سعر الوحدة<input type="number" name="service_unit_price[]" min="0" max="99999999.99" step=".01" value="<?= e($line['unit_price']??'') ?>" required></label>
    <label>إجمالي البند<output class="amount-due" data-line-total><?= isset($line['line_total'])?money($line['line_total']):'—' ?></output></label>
    <div class="wide"><button class="btn small danger-outline" type="button" data-remove-line>حذف البند</button></div>
</div>
<?php }

function hospital_invoice_render_lines(array $lines): void { ?>
<link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/invoice-lines.css">
<fieldset class="wide invoice-items"><legend>بنود الخدمات</legend>
<p class="field-hint">اختر كمية صحيحة موجبة وأدخل سعر الوحدة. يُحتسب الإجمالي عند الحفظ.</p>
<div data-invoice-lines><?php foreach ($lines?:[[]] as $line) hospital_invoice_render_line($line); ?></div>
<template data-invoice-template><?php hospital_invoice_render_line(); ?></template>
<div class="form-actions"><button type="button" class="btn" data-add-line>إضافة بند خدمة</button><strong>إجمالي الفاتورة: <output data-invoice-total>—</output></strong></div>
<noscript>يمكن حفظ البند الأول دون JavaScript. لإضافة بنود أخرى فعّل JavaScript.</noscript>
</fieldset>
<script src="<?= e(BASE_URL) ?>/assets/js/invoice-lines.js"></script>
<?php }
