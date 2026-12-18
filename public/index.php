<?php
// Session starten, falls noch nicht aktiv

$configFile = __DIR__ . '/../config/installation.ini';
$backendFile = __DIR__ . "/../vano/Backend.php";
$errorHandlerFile = __DIR__ . '/../vano/ErrorHandler.php';

require_once $errorHandlerFile;

set_exception_handler(function (Throwable $e) {
    $msg = sprintf(
        "Blöd - eine unbehandelte Ausnahme: %s in %s Zeile %d",
        $e->getMessage(),
        $e->getFile(),
        $e->getLine()
    );
    ErrorHandler::error($msg);
});

set_error_handler(function (int $errno, string $errstr, string $errfile, int $errline) {
    if (!(error_reporting() & $errno)) {
        return false;
    }

    $msg = "Shit - ein PHP-Fehler: $errstr in $errfile Zeile $errline";
    ErrorHandler::error($msg);
});

error_reporting(E_ALL);
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');

require_once($backendFile);

Backend::initialize($configFile);

header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

Router::handleRequest();