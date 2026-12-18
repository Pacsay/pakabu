<?php

class ErrorHandler
{
    private static bool $handlingError = false;

    private static array $levelToPhpError = [
        'DEBUG'   => E_NOTICE,
        'WARNING' => E_WARNING,
        'ERROR'   => E_ERROR,
    ];

    /**
     * Verarbeitet eine Debugmeldung, wenn Notices aktiviert sind.
     */
    public static function debug(string $message): void
    {
        if (error_reporting() & E_NOTICE) {
            self::output('DEBUG', $message);
        }
    }

    /**
     * Verarbeitet eine Warnmeldung, wenn Warnings aktiviert sind.
     */
    public static function warn(string $message): void
    {
        if (error_reporting() & E_WARNING) {
            self::output('WARNING', $message);
        }
    }

    /**
     * Verarbeitet einen internen Fehler und beendet den Request.
     */
    public static function error(string $message): void
    {
        // Bereits gesetzte Fehlercodes wie 403 nicht überschreiben.
        if (http_response_code() < 400) {
            http_response_code(500);
        }

        if (class_exists('Log')) {
            Log::error($message);
        }

        // Falls bereits die Fehlerseite selbst fehlschlägt,
        // direkt auf den unabhängigen Notfallpfad zurückfallen.
        if (self::$handlingError) {
            self::output(
                'ERROR',
                $message,
                false
            );

            exit(1);
        }

        self::$handlingError = true;

        $development =
            class_exists('Config', false)
            && Config::isDevelopment();

        try {
            if (
                class_exists('Html')
                && class_exists('View')
            ) {
                View::set(
                    'errorMessage',
                    $development
                        ? $message
                        : null
                );

                Html::title('Interner Fehler');

                $response = Html::page(
                    '500',
                    http_response_code()
                );

                $response->send();

                exit(1);
            }

        } catch (Throwable $e) {
            if (class_exists('Log')) {
                Log::error(
                    '500-View fehlgeschlagen: '
                    . $e->getMessage()
                );
            }
        }

        self::output(
            'ERROR',
            $message,
            false
        );

        exit(1);
    }

    /**
     * Liefert eine neutrale 404-Antwort.
     * Die interne Ursache wird nur im Development protokolliert.
     */
    public static function notFound(string $internalMessage): void
    {
        http_response_code(404);

        $development =
            class_exists('Config', false)
            && Config::isDevelopment();

        if ($development && class_exists('Log')) {
            Log::warning('404: ' . $internalMessage);
        }

        try {
            Html::title('Seite nicht gefunden');

            $response = Html::page(
                '404',
                404
            );

            $response->send();

        } catch (Throwable $e) {
            if (class_exists('Log')) {
                Log::error('404-View fehlgeschlagen: ' . $e->getMessage());
            }

            echo 'Die gewünschte Seite konnte nicht gefunden werden.';
        }

        exit;
    }

    /**
     * Protokolliert eine Systemmeldung und gibt sie abhängig vom Environment aus.
     */
    private static function output(
        string $level,
        string $message,
        bool $writeLog = true
    ): void {
        $level = strtoupper($level);

        // Config nicht autoloaden: Fehlerbehandlung muss auch bei
        // unvollständigem oder fehlgeschlagenem Bootstrap funktionieren.
        $development =
            class_exists('Config', false)
            && Config::isDevelopment();

        if (
            $writeLog
            && class_exists('Log')
        ) {
            $phpLevel = self::$levelToPhpError[$level] ?? E_NOTICE;
            Log::add($message, $phpLevel);
        }

        if (!$development && $level !== 'ERROR') {
            return;
        }

        $visibleMessage = $development
            ? $message
            : 'Es ist ein interner Fehler aufgetreten.';

        $safeMessage = htmlspecialchars(
            $visibleMessage,
            ENT_QUOTES,
            'UTF-8'
        );

        $colors = [
            'DEBUG'   => '#444444',
            'WARNING' => '#d97c00',
            'ERROR'   => '#cc0000',
        ];

        $color = $colors[$level] ?? '#000';

        echo "<div style='
            font-weight: bold;
            font-family: sans-serif;
            font-size: 1.1rem;
            margin-top: 1em;
            margin-bottom: 0.3em;
        '>Systemmeldung</div>";

        echo "<div style='
            margin: 0.5em 0;
            padding: 0.75em 1em;
            border-left: 4px solid $color;
            background: #f9f9f9;
            font-family: monospace;
            color: $color;
            font-size: 1rem;
        '><strong>[$level]</strong> $safeMessage</div>";

        if ($development) {
            $name = Config::get('core', 'name') ?? 'Vano';
            $version = Config::get('core', 'version') ?? '';

            $vanoHint = trim($name . ' ' . $version);

            echo "<div style='
                font-size: 0.8rem;
                font-family: sans-serif;
                color: #666;
                margin-top: 0.5em;
            '>sent by $vanoHint</div>";
        }
    }
}