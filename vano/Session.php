<?php

final class Session
{
    /** Startet die Standardsession oder die installationsweit aktivierte gleitende Sitzung. */
    public static function boot(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $lifetime = self::lifetime();
        if ($lifetime > 0) {
            self::configureStorage($lifetime);
        }

        // Strict mode verhindert Session-Fixation über frei erfundene IDs
        ini_set('session.use_strict_mode', '1');

        // Cookie-basierte Sessions erzwingen
        ini_set('session.use_only_cookies', '1');

        // Cookie-Flags (Secure nur wenn HTTPS)
        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443);

        $cookie = [
            'path'     => '/',
            'domain'   => '',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ];

        session_set_cookie_params(['lifetime' => $lifetime] + $cookie);
        if (!session_start() && $lifetime > 0) {
            throw new RuntimeException('Session: Start fehlgeschlagen.');
        }

        if ($lifetime > 0) {
            self::renew($lifetime, $cookie);
        }
    }

    /** Null erhält das bisherige Verhalten. Nur ganze Sekunden sind zulässig. */
    private static function lifetime(): int
    {
        $raw = Config::get('session', 'lifetime') ?? 0;
        $seconds = filter_var($raw, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 0, 'max_range' => PHP_INT_MAX - time()],
        ]);
        if ($seconds === false) {
            throw new RuntimeException('Session: [session] lifetime muss eine ganze Zahl ab 0 sein.');
        }
        return $seconds;
    }

    /** Isoliert langlebige Sitzungen von der Bereinigung anderer Installationen. */
    private static function configureStorage(int $lifetime): void
    {
        $dir = ROOT . '/.vano-sessions';
        if ((!is_dir($dir) && !@mkdir($dir, 0700) && !is_dir($dir)) || is_link($dir)) {
            throw new RuntimeException('Session: Privates Session-Verzeichnis nicht verfügbar.');
        }

        // Schützt auch bestehende Repositories, ohne deren .gitignore zu ändern.
        $ignore = $dir . '/.gitignore';
        if (!file_exists($ignore) && !is_link($ignore)) {
            @file_put_contents($ignore, "*\n", LOCK_EX);
        }
        if (is_link($ignore) || @file_get_contents($ignore) !== "*\n") {
            throw new RuntimeException('Session: Git-Ausschluss konnte nicht eingerichtet werden.');
        }

        if ((ini_get('session.save_handler') !== 'files' && @ini_set('session.save_handler', 'files') === false)
            || @session_save_path($dir) === false
            || @ini_set('session.gc_maxlifetime', (string) $lifetime) === false) {
            throw new RuntimeException('Session: Dateispeicher oder Lebensdauer nicht konfigurierbar.');
        }

        // Bei abgeschalteter PHP-Bereinigung hat der eigene Speicher keinen Host-Cronjob.
        if ((int) ini_get('session.gc_probability') === 0
            && (@ini_set('session.gc_divisor', '100') === false
                || @ini_set('session.gc_probability', '1') === false)) {
            throw new RuntimeException('Session: Bereinigung nicht konfigurierbar.');
        }
    }

    /** Prüft die Frist unabhängig von der Dateibereinigung und verlängert bekannte Cookies. */
    private static function renew(int $lifetime, array $cookie): void
    {
        $now = time();
        $last = $_SESSION['__vano_session_activity'] ?? null;
        $existing = ($_COOKIE[session_name()] ?? null) === session_id();

        if ($existing && (!is_int($last) || $last > $now || $now - $last >= $lifetime)) {
            $_SESSION = [];
            if (!session_regenerate_id(true)) {
                throw new RuntimeException('Session: Abgelaufene Sitzung konnte nicht ersetzt werden.');
            }
        } elseif ($existing) {
            // Bei neuen oder ausgetauschten IDs sendet PHP das Cookie bereits selbst.
            if (!setcookie(session_name(), session_id(), ['expires' => $now + $lifetime] + $cookie)) {
                throw new RuntimeException('Session: Cookie konnte nicht verlängert werden.');
            }
        }

        $_SESSION['__vano_session_activity'] = $now;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return $_SESSION[$key] ?? $default;
    }

    public static function set(string $key, mixed $value): void
    {
        $_SESSION[$key] = $value;
    }

    public static function has(string $key): bool
    {
        return array_key_exists($key, $_SESSION);
    }

    public static function remove(string $key): void
    {
        unset($_SESSION[$key]);
    }

    public static function regenerate(): void
    {
        // neue Session-ID, alte Daten übernehmen
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    public static function destroy(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            return;
        }

        // Session-Daten leeren
        $_SESSION = [];

        // Cookie invalidieren
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }

        session_destroy();
    }

}
