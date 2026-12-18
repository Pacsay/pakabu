<?php

class Log
{
    private static array $messages = [];

    private static int $phpErrorLevel = 0;
    private static int $serverLogLevel = 0;
    private static int $clientLogLevel = 0;

    // Verhindert eine Rekursion, falls ausgerechnet das Schreiben des Logs fehlschlägt.
    private static bool $isLoggingInternalError = false;

    private static string $logFile = ROOT . '/logs/app.log';

    /**
     * Setzt die Fehler- und Logging-Stufen für PHP, Serverlog und Clientlog.
     */
    public static function setReporting(
        ?int $newPEL = null,
        ?int $newSLL = null,
        ?int $newCLL = null
    ): void {
        self::$phpErrorLevel = $newPEL ?? self::$phpErrorLevel;
        self::$serverLogLevel = $newSLL ?? self::$serverLogLevel;
        self::$clientLogLevel = $newCLL ?? self::$clientLogLevel;

        error_reporting(
            self::phpErrorMask(self::$phpErrorLevel)
        );
    }

    /**
     * Übersetzt die Vano-Fehlerstufe in die von PHP erwartete Bitmaske.
     */
    private static function phpErrorMask(int $level): int
    {
        $errors =
            E_ERROR
            | E_PARSE
            | E_CORE_ERROR
            | E_COMPILE_ERROR
            | E_USER_ERROR
            | E_RECOVERABLE_ERROR;

        $warnings =
            $errors
            | E_WARNING
            | E_CORE_WARNING
            | E_COMPILE_WARNING
            | E_USER_WARNING;

        return match ($level) {
            E_ERROR   => $errors,
            E_WARNING => $warnings,
            E_NOTICE  => $warnings | E_NOTICE | E_USER_NOTICE,
            default   => $level,
        };
    }

    /**
     * Fügt eine Meldung entsprechend der konfigurierten Logging-Stufen hinzu.
     */
    public static function add(string $message, int $msgLevel = E_NOTICE): void
    {
        $timestamp = date('[Y-m-d H:i:s]');

        $mapping = [
            E_ERROR   => '[Error]    ',
            E_WARNING => '[Warning]  ',
            E_NOTICE  => '[Notice]   ',
        ];

        $msgLevelText = $mapping[$msgLevel] ?? '[undefined]';
        $logEntry = "$timestamp [$msgLevel] $msgLevelText $message";

        if (self::$clientLogLevel >= $msgLevel) {
            self::$messages[] = $logEntry;
        }

        if (self::$serverLogLevel >= $msgLevel) {
            $logDir = dirname(self::$logFile);

            if (!is_dir($logDir)) {
                @mkdir($logDir, 0777, true);
            }

            if (!file_exists(self::$logFile)) {
                @touch(self::$logFile);
            }

            if (
                !self::$isLoggingInternalError
                && @file_put_contents(
                    self::$logFile,
                    $logEntry . PHP_EOL,
                    FILE_APPEND | LOCK_EX
                ) === false
            ) {
                self::$isLoggingInternalError = true;

                ErrorHandler::warn(
                    'Logfile konnte nicht geschrieben werden: ' . self::$logFile
                );

                self::$isLoggingInternalError = false;
            }
        }
    }

    /**
     * Schreibt eine Informationsmeldung.
     */
    public static function info(string $msg): void
    {
        self::add($msg, E_NOTICE);
    }

    /**
     * Schreibt eine Warnmeldung.
     */
    public static function warning(string $msg): void
    {
        self::add($msg, E_WARNING);
    }

    /**
     * Schreibt eine Fehlermeldung.
     */
    public static function error(string $msg): void
    {
        self::add($msg, E_ERROR);
    }

    /**
     * Liefert die während des Requests gesammelten Clientmeldungen.
     */
    public static function getMessages(): array
    {
        return self::$messages;
    }
}