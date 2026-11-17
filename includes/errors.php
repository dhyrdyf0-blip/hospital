<?php
declare(strict_types=1);
ini_set('display_errors', '0');
ini_set('zend.exception_ignore_args', '1');

function error_log_directory(): string {
    $directory = getenv('APP_LOG_DIR') ?: dirname(__DIR__, 2).'/.hospital-logs';
    $root = realpath(dirname(__DIR__));
    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Cannot create private error directory.');
    }
    $real = realpath($directory);
    $documentRoot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '') ?: $root;
    if ($real === $root || str_starts_with($real, $root.DIRECTORY_SEPARATOR) || $real === $documentRoot || str_starts_with($real, $documentRoot.DIRECTORY_SEPARATOR)) {
        throw new RuntimeException('APP_LOG_DIR must be outside the web document root and checkout.');
    }
    return $real;
}

function log_application_error(Throwable $error): string {
    $id = bin2hex(random_bytes(8));
    // Do not record SQL values, submitted forms, cookies, URLs with query strings or trace arguments.
    $record = ['id'=>$id, 'time'=>gmdate('c'), 'type'=>get_class($error),
        'code'=>(string)$error->getCode(),
        'reason'=>$error instanceof PDOException ? match ((int)($error->errorInfo[1] ?? 0)) {
            1062=>'Duplicate unique value', 1451,1452=>'Foreign key constraint failed',
            1048,1364=>'Required field missing', 1265,1292,1406=>'Invalid or oversized field value',
            1044,1045=>'Database access denied', 1049=>'Database missing',
            2002,2003=>'Database connection unavailable', default=>'Database operation failed'
        } : 'Application runtime failure',
        'severity'=>$error instanceof ErrorException ? $error->getSeverity() : null,
        'driver_code'=>$error instanceof PDOException ? ($error->errorInfo[1] ?? null) : null,
        'file'=>$error->getFile(), 'line'=>$error->getLine(),
        'method'=>$_SERVER['REQUEST_METHOD'] ?? 'CLI',
        'user_id'=>$_SESSION['user_id'] ?? null,
        'trace'=>array_map(static fn($frame)=>array_intersect_key($frame, array_flip(['file','line','class','function'])), $error->getTrace())];
    try {
        $file = error_log_directory().'/errors-'.gmdate('Y-m-d').'.jsonl';
        $old = umask(0077);
        try {
            if (file_put_contents($file, json_encode($record, JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE).PHP_EOL, FILE_APPEND|LOCK_EX) === false) {
                throw new RuntimeException('Error log write failed.');
            }
        } finally { umask($old); }
    } catch (Throwable $loggingError) {
        error_log('Hospital error '.$id.'; private logging unavailable; type='.get_class($error).' code='.$error->getCode());
    }
    return $id;
}

function operation_error(Throwable $error, string $message): string {
    $detail = '';
    if ($error instanceof PDOException) {
        $detail = match ((int)($error->errorInfo[1] ?? 0)) {
            1062 => ' توجد قيمة مكررة في حقل يجب أن يكون فريدًا.',
            1451, 1452 => ' السجل المرتبط غير موجود أو مستخدم في سجلات أخرى.',
            1048, 1364 => ' بعض البيانات المطلوبة غير مكتملة.',
            1265, 1292, 1406 => ' تحقق من نوع البيانات وطولها والتاريخ المدخل.',
            default => ' تعذر تنفيذ العملية في قاعدة البيانات.',
        };
    }
    return $message.$detail.' رقم التتبع: '.log_application_error($error);
}

function show_error_page(int $code, ?string $reference = null): never {
    $pages = [400=>['طلب غير صالح','تحقق من البيانات ثم أعد المحاولة.'],401=>['يلزم تسجيل الدخول','سجّل الدخول للوصول إلى هذه الصفحة.'],403=>['الوصول ممنوع','ليس لديك صلاحية لتنفيذ هذه العملية.'],404=>['الصفحة غير موجودة','تحقق من الرابط المطلوب.'],405=>['طريقة الطلب غير مسموحة','استخدم النموذج المخصص لهذه العملية.'],419=>['انتهت صلاحية الطلب','أعد تحميل الصفحة ثم أرسل النموذج مجددًا.'],422=>['البيانات غير صالحة','راجع القيم المدخلة.'],429=>['محاولات كثيرة','انتظر قليلًا ثم حاول مجددًا.'],500=>['حدث خطأ غير متوقع','تعذر إكمال العملية. راجع مسؤول النظام برقم التتبع.'],503=>['الخدمة غير متاحة','تعذر الوصول إلى الخدمة المطلوبة. حاول لاحقًا.']];
    $error_code = isset($pages[$code]) ? $code : 500;
    [$error_title, $error_message] = $pages[$error_code];
    if ($reference) $error_message .= ' رقم التتبع: '.$reference;
    http_response_code($error_code);
    header('Cache-Control: no-store');
    require __DIR__.'/error.php';
    exit;
}

set_exception_handler(static function(Throwable $error): void {
    global $pdo;
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) $pdo->rollBack();
    $id = log_application_error($error);
    while (ob_get_level() > 0) ob_end_clean();
    show_error_page(500, $id);
});
if (PHP_SAPI !== 'cli') ob_start();
set_error_handler(static function(int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) return false;
    throw new ErrorException($message, 0, $severity, $file, $line);
});
register_shutdown_function(static function(): void {
    $last = error_get_last();
    if ($last && in_array($last['type'], [E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR], true)) {
        $id = log_application_error(new ErrorException('Fatal error', 0, $last['type'], $last['file'], $last['line']));
        while (ob_get_level() > 0) ob_end_clean();
        show_error_page(500, $id);
    }
});
