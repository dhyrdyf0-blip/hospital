<?php
declare(strict_types=1);
function reset_authentication(): void {
    $_SESSION = [];
    session_regenerate_id(true);
}

/** Counters are shared by all PHP workers and browser sessions; never trust forwarded IP headers. */
function authenticate_user(PDO $pdo, string $username, string $password): array {
    $now = time();
    $statement = $pdo->prepare('SELECT * FROM `users` WHERE archived_at IS NULL AND (username=?) LIMIT 1');
    $statement->execute([$username]);
    $account = $statement->fetch();
    // Existing accounts use the numeric ID so collation-equivalent usernames share one limit.
    $normalized = $pdo->prepare('SELECT LOWER(?)');
    $normalized->execute([$username]);
    $accountKey = hash('sha256', 'account:'.($account ? 'id:'.$account['id'] : 'name:'.$normalized->fetchColumn()));
    $ipKey = hash('sha256', 'ip:'.($_SERVER['REMOTE_ADDR'] ?? 'local'));
    $buckets = [$accountKey=>5, $ipKey=>30];
    ksort($buckets);
    $pdo->prepare('DELETE FROM login_limits WHERE updated_at < ? LIMIT 100')->execute([$now-86400]);
    $pdo->beginTransaction();
    try {
        $rows = [];
        foreach ($buckets as $key=>$limit) {
            $pdo->prepare('INSERT INTO login_limits(bucket,window_start,updated_at) VALUES(?,?,?) ON DUPLICATE KEY UPDATE bucket=VALUES(bucket)')->execute([$key,$now,$now]);
            $statement = $pdo->prepare('SELECT * FROM login_limits WHERE bucket=? FOR UPDATE');
            $statement->execute([$key]);
            $rows[$key] = $statement->fetch();
        }
        $retry = 0;
        foreach ($rows as $row) $retry = max($retry, (int)$row['blocked_until']-$now);
        if ($retry > 0) { $pdo->commit(); return ['account'=>null, 'retry_after'=>$retry]; }
        // A fixed valid dummy hash keeps unknown-user failures on the password verification path.
        $valid = password_verify($password, $account['password'] ?? '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi.');
        if ($account && (int)$account['is_active'] && $valid) {
            $pdo->prepare('DELETE FROM login_limits WHERE bucket=?')->execute([$accountKey]);
            $pdo->commit();
            return ['account'=>$account, 'retry_after'=>0];
        }
        foreach ($buckets as $key=>$limit) {
            $row = $rows[$key];
            $fresh = $now-(int)$row['window_start'] >= 900;
            $failures = $fresh ? 1 : (int)$row['failures']+1;
            $blocked = $failures >= $limit ? $now+900 : 0;
            $retry = max($retry, $blocked-$now);
            $pdo->prepare('UPDATE login_limits SET failures=?,window_start=?,blocked_until=?,updated_at=? WHERE bucket=?')->execute([$failures,$fresh ? $now : $row['window_start'],$blocked,$now,$key]);
        }
        $pdo->commit();
        return ['account'=>null, 'retry_after'=>max(0,$retry)];
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        throw $error;
    }
}

function password_policy_error(string $password): string {
    if (strlen($password)>72 || str_contains($password, "\0") || !preg_match('/^.{12,}$/us', $password)) return 'استخدم كلمة مرور من 12 حرفًا على الأقل، وبحد أقصى 72 بايت.';
    if (!preg_match('/[a-z]/', $password) || !preg_match('/[A-Z]/', $password) || !preg_match('/[0-9]/', $password) || !preg_match('/[^a-zA-Z0-9]/', $password)) return 'أضف حرفًا كبيرًا وحرفًا صغيرًا ورقمًا ورمزًا.';
    return '';
}
