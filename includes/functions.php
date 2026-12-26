<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/tables.php';
require_once __DIR__ . '/authentication.php';
require_once __DIR__ . '/staff.php';
require_once __DIR__ . '/forms.php';
function e($value): string { return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function redirect(string $path): never { header('Location: '.BASE_URL.'/'.$path); exit; }
function logged_in(): bool { return isset($_SESSION['user_id']); }
function require_login(): void {
    global $pdo;
    if (!logged_in()) redirect('auth/login.php');
    if (time() - (int)($_SESSION['last_activity'] ?? 0) >= 1800) {
        reset_authentication();
        flash('انتهت الجلسة بعد 30 دقيقة من عدم النشاط. سجّل الدخول مجددًا.', 'danger');
        redirect('auth/login.php');
    }
    $statement = $pdo->prepare('SELECT id,full_name,username,password,role,is_active,must_change_password FROM `users` WHERE archived_at IS NULL AND (id=?)');
    $statement->execute([(int)$_SESSION['user_id']]);
    $account = $statement->fetch();
    if (($_SESSION['security_epoch'] ?? '')!==security_epoch($pdo) || !$account || !(int)$account['is_active'] || !hash_equals($_SESSION['credential_version'] ?? '', hash('sha256', $account['password']))) {
        reset_authentication();
        flash('الحساب أو بيانات الدخول تغيرت. يرجى تسجيل الدخول مجددًا.', 'danger');
        redirect('auth/login.php');
    }
    $pdo->prepare('SET @app_actor_id=?,@app_actor_name=?')->execute([$account['id'],$account['full_name']]);
    $_SESSION['last_activity'] = time();
    $_SESSION['name'] = $account['full_name'];
    $_SESSION['role'] = $account['role'];
    if (time() - (int)($_SESSION['rotated_at'] ?? 0) >= 900) {
        session_regenerate_id(true);
        $_SESSION['rotated_at'] = time();
    }
    if ((int)$account['must_change_password'] && realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== realpath(__DIR__.'/../auth/change-password.php')) redirect('auth/change-password.php');
    header('Cache-Control: no-store');
}
function require_role(array $roles): void {
    require_login();
    // The route's module matrix limits the page-specific role requirement (which may be narrower).
    $role = (string)($_SESSION['role'] ?? '');
    $module = basename(dirname($_SERVER['SCRIPT_FILENAME'] ?? ''));
    $moduleRoles = hospital_module_roles($module);
    if (!in_array($role, $roles, true) || ($moduleRoles && !hospital_role_can($module, $role))) { render_error(403, 'الوصول غير متاح', 'ليس لديك صلاحية للوصول إلى هذه الصفحة.'); }
}
function csrf_token(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf'];
}
function verify_csrf(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' &&
        (!is_string($_POST['csrf'] ?? null) || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $_POST['csrf']))) {
        render_error(419, 'انتهت صلاحية الطلب', 'أعد تحميل الصفحة ثم حاول إرسال البيانات مجددًا.');
    }
}
function flash(string $message, string $type='success'): void { $_SESSION['flash']=['message'=>$message,'type'=>$type]; }
function show_flash(): void {
    if (!empty($_SESSION['flash'])) {
        $f=$_SESSION['flash']; echo '<div role="status" class="alert '.e($f['type']).'">'.e($f['message']).'</div>';
        unset($_SESSION['flash']);
    }
}
function money($amount): string { return number_format((float)$amount, 2).' ₪'; }

function render_page_heading(string $title, string $description, string $icon, ?array $action = null): void {
    echo '<div class="page-heading"><span class="page-symbol" aria-hidden="true"><svg><use href="'.e(BASE_URL).'/assets/brand/navigation.svg#'.e($icon).'"></use></svg></span><div class="page-heading-copy"><h1>'.e($title).'</h1><p>'.e($description).'</p></div>';
    if ($action) {
        $secondary = !empty($action['secondary']);
        echo '<a class="btn page-action'.($secondary ? '' : ' primary').'" href="'.e(BASE_URL.'/'.$action['path']).'"><svg aria-hidden="true"><use href="'.e(BASE_URL).'/assets/brand/navigation.svg#'.($secondary ? 'back' : 'plus').'"></use></svg><span>'.e($action['label']).'</span></a>';
    }
    echo '</div>';
}

function status_definitions(): array {
    return [
        'scheduled' => ['info', 'محجوز'],
        'completed' => ['success', 'مكتمل'],
        'cancelled' => ['danger', 'ملغى'],
        'pending' => ['warning', 'قيد الانتظار'],
        'paid' => ['success', 'مدفوعة'],
        'partial' => ['warning', 'مدفوعة جزئيًا'],
        'unpaid' => ['danger', 'غير مدفوعة'],
        'admitted' => ['info', 'قيد التنويم'],
        'discharged' => ['neutral', 'تم الخروج'],
        'available' => ['success', 'متاحة'],
        'occupied' => ['info', 'مشغولة'],
        'maintenance' => ['warning', 'قيد الصيانة'],
        'active' => ['success', 'فعال'],
        'inactive' => ['neutral', 'موقوف'],
    ];
}

function status_badge(string $status): string {
    [$tone, $label] = status_definitions()[$status] ?? ['neutral', $status];
    return '<span class="status-badge status-'.e($tone).'">'.e($label).'</span>';
}

function display_label(string $value): string {
    return ['male'=>'ذكر', 'female'=>'أنثى', ...hospital_role_labels()][$value] ?? $value;
}

function table_empty_state(array $rows, int $columns, string $message): void {
    if (!$rows) {
        echo '<tr><td colspan="'.$columns.'"><div class="empty-state"><svg aria-hidden="true"><use href="'.e(BASE_URL).'/assets/brand/navigation.svg#medical_records"></use></svg><span>'.e($message).'</span></div></td></tr>';
    }
}

function render_error(int $code, string $title, string $message): never {
    http_response_code($code);
    $error_code = $code;
    $error_title = $title;
    $error_message = $message;
    require __DIR__.'/error.php';
    exit;
}

function render_record_edit_link(string $module, int $id): void {
    echo '<a class="btn small record-action" href="'.e(BASE_URL.'/'.$module.'/edit.php?id='.$id).'" aria-label="تعديل السجل رقم '.$id.'"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="m15 5 4 4M4 20l4-1L20 7a2.8 2.8 0 0 0-4-4L4 15z"/></svg><span>تعديل</span></a>';
}

function render_record_delete_link(string $module, int $id): void {
    if (($_SESSION['role'] ?? '')!=='admin' || ($module==='auth' && $id===(int)$_SESSION['user_id'])) return;
    echo '<a class="btn small danger-outline record-action" href="'.e(BASE_URL.'/'.$module.'/delete.php?id='.$id).'" aria-label="أرشفة السجل رقم '.$id.'"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M3 3h18v5H3zM5 8v13h14V8M10 12h4"/></svg><span>أرشفة</span></a>';
}

function render_record_actions(string $module, int $id): void {
    echo '<div class="row-actions">';
    render_record_edit_link($module, $id);
    render_record_delete_link($module, $id);
    echo '</div>';
}
