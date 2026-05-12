<?php

declare(strict_types=1);

$logDir = __DIR__ . '/../logs';
$logFile = $logDir . '/error.log';

if (!is_dir($logDir)) {
    @mkdir($logDir, 0755, true);
}

ini_set('log_errors', '1');
ini_set('error_log', $logFile);
error_reporting(E_ALL);
ini_set('display_errors', '0');

register_shutdown_function(static function (): void {
    $last = error_get_last();
    if ($last === null) {
        return;
    }
    $fatal = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR];
    if (!in_array($last['type'], $fatal, true)) {
        return;
    }
    $msg = sprintf(
        '[%s] %s in %s:%d',
        date('c'),
        $last['message'],
        $last['file'],
        $last['line']
    );
    error_log($msg);
});
