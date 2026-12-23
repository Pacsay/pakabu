<?php

final class PakabuLoginService
{
    private const TOKEN = 'pakabu.login.token';

    /** Prüft die gemeinsamen Zugangsdaten ohne Benutzerverwaltung. */
    public static function matches(mixed $username, mixed $password): bool
    {
        $name = Config::get('login', 'username');
        $hash = Config::get('login', 'passwordHash');
        if (!is_string($name) || trim($name) === '' || !is_string($hash) || $hash === ''
            || !is_string($username) || !is_string($password) || $password === ''
            || str_contains($password, "\0")) {
            return false;
        }

        // Bei bcrypt dürfen längere Eingaben nicht stillschweigend gekürzt werden.
        if (password_get_info($hash)['algoName'] === 'bcrypt' && strlen($password) > 72) {
            return false;
        }
        return password_verify($password, $hash) && hash_equals($name, $username);
    }

    /** Bindet die Formulare an die von Vano-Auth gestartete Sitzung. */
    public static function token(): string
    {
        if (!Session::has(self::TOKEN)) {
            Session::set(self::TOKEN, bin2hex(random_bytes(32)));
        }
        return Session::get(self::TOKEN);
    }

    /** Verbraucht ein gültiges Formular-Token und weist fremde Anfragen ab. */
    public static function acceptToken(): bool
    {
        $token = Request::post('token');
        $stored = Session::get(self::TOKEN);
        if (!is_string($token) || !is_string($stored) || !hash_equals($stored, $token)) {
            return false;
        }
        Session::remove(self::TOKEN);
        return true;
    }
}
