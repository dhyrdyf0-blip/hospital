<?php
require_once __DIR__.'/../config/config.php';
$code = filter_var($_GET['code'] ?? 500, FILTER_VALIDATE_INT);
show_error_page($code ?: 500);
