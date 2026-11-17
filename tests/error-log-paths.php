<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(403); exit; }
require __DIR__.'/../config/config.php';
function check_log(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
check_log(log_path_is_within('C:\\XAMPP\\htdocs\\logs', 'c:/xampp/htdocs'), 'Windows separators and case must match.');
check_log(!log_path_is_within('C:/xampp/htdocs-backup/logs', 'C:/xampp/htdocs'), 'Sibling names must not match.');
check_log(default_error_log_directory('C:/xampp/htdocs/shifa_hospital', 'C:/xampp/htdocs')==='C:/xampp/.hospital-logs', 'XAMPP log path must be outside htdocs.');
$temporary = sys_get_temp_dir().'/hospital-log-test-'.bin2hex(random_bytes(6));
$public = $temporary.'/htdocs';
$project = $public.'/shifa_hospital';
mkdir($project.'/includes', 0700, true);
copy(__DIR__.'/../includes/errors.php', $project.'/includes/errors.php');
try {
    $code = <<<'CODE'
putenv('APP_LOG_DIR');
$_SERVER['DOCUMENT_ROOT'] = $argv[1];
require $argv[2].'/includes/errors.php';
$directory = error_log_directory();
$id = log_application_error(new RuntimeException('private-message-not-for-the-log'));
$result = read_application_errors();
if ($result['unavailable'] || count($result['records']) !== 1 || $result['records'][0]['id'] !== $id) exit(1);
echo $directory;
CODE;
    $process = proc_open([PHP_BINARY, '-n', '-r', $code, $public, $project], [1=>['pipe','w'],2=>['pipe','w']], $pipes);
    $output = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]);
    check_log(proc_close($process)===0, 'XAMPP layout subprocess failed: '.$stderr);
    check_log(str_replace('\\','/',$output)===str_replace('\\','/',$temporary.'/.hospital-logs'), 'Physical log directory must be outside the public root.');
    // Configuration errors and corrupt rows must not crash the log reader.
    putenv('APP_LOG_DIR='.$public);
    $_SERVER['DOCUMENT_ROOT'] = $public;
    check_log(read_application_errors()['unavailable'], 'Unsafe log path needs an unavailable state.');
    putenv('APP_LOG_DIR='.$temporary.'/.hospital-logs');
    $file = glob($temporary.'/.hospital-logs/*.jsonl')[0];
    file_put_contents($file, "not-json\n{\"time\":[]}\n", FILE_APPEND);
    $result = read_application_errors();
    check_log(!$result['unavailable'] && count($result['records'])===1, 'Malformed log rows must be skipped.');
    check_log(!str_contains(file_get_contents($file),'private-message-not-for-the-log'), 'Private exception message must stay out of logs.');
    echo "PASS: Windows path normalization, XAMPP public-root layout, private log write/read, unsafe-path graceful handling, corrupt records and safe logging.\n";
} finally {
    putenv('APP_LOG_DIR');
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($temporary, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($iterator as $item) { $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname()); }
    rmdir($temporary);
}
