<?php

final class Request
{
    private static bool $bodyLoaded = false;
    private static string $body = '';

    private static bool $jsonLoaded = false;
    private static mixed $json = null;

    private static ?array $headers = null;

    /**
     * Liefert die HTTP-Methode des aktuellen Requests in Großbuchstaben.
     */
    public static function method(): string
    {
        return strtoupper(
            trim((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'))
        );
    }

    /**
     * Liefert den vom Client angeforderten internen Pfad inklusive Query-String.
     */
    public static function uri(): string
    {
        $uri = trim(
            (string)($_SERVER['REQUEST_URI'] ?? '/')
        );

        return $uri !== ''
            ? $uri
            : '/';
    }

    /**
     * Liefert einen Query-Parameter oder alle öffentlichen Query-Parameter.
     */
    public static function query(?string $key = null, mixed $default = null): mixed
    {
        $query = $_GET;

        // "path" ist ein internes Routing-Feld aus der Rewrite-Regel
        // und kein vom Controller zu behandelnder Query-Parameter.
        unset($query['path']);

        if ($key === null) {
            return $query;
        }

        return array_key_exists($key, $query)
            ? $query[$key]
            : $default;
    }

    /**
     * Liefert einen POST-Parameter oder sämtliche POST-Daten.
     */
    public static function post(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $_POST;
        }

        return array_key_exists($key, $_POST)
            ? $_POST[$key]
            : $default;
    }

    /**
     * Liefert den unveränderten Request-Body und liest ihn höchstens einmal ein.
     */
    public static function body(): string
    {
        if (!self::$bodyLoaded) {
            $body = file_get_contents('php://input');

            self::$body = $body === false
                ? ''
                : $body;

            self::$bodyLoaded = true;
        }

        return self::$body;
    }

    /**
     * Liefert den JSON-Body als PHP-Wert oder einen einzelnen Schlüssel daraus.
     *
     * Ungültiges JSON löst bewusst eine JsonException aus.
     */
    public static function json(?string $key = null, mixed $default = null): mixed
    {
        if (!self::$jsonLoaded) {
            $body = trim(self::body());

            self::$json = $body === ''
                ? []
                : json_decode(
                    $body,
                    true,
                    512,
                    JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING
                );

            self::$jsonLoaded = true;
        }

        if ($key === null) {
            return self::$json;
        }

        return is_array(self::$json)
            && array_key_exists($key, self::$json)
                ? self::$json[$key]
                : $default;
    }

    /**
     * Liefert einen HTTP-Header unabhängig von seiner Schreibweise oder alle Header.
     */
    public static function header(?string $name = null, mixed $default = null): mixed
    {
        $headers = self::headers();

        if ($name === null) {
            return $headers;
        }

        $key = strtolower(trim($name));

        return array_key_exists($key, $headers)
            ? $headers[$key]
            : $default;
    }

    /**
     * Liefert ein Request-Cookie oder sämtliche Cookies.
     */
    public static function cookie(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $_COOKIE;
        }

        return array_key_exists($key, $_COOKIE)
            ? $_COOKIE[$key]
            : $default;
    }

    /**
     * Liefert eine hochgeladene Datei oder sämtliche Upload-Daten.
     */
    public static function file(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $_FILES;
        }

        return array_key_exists($key, $_FILES)
            ? $_FILES[$key]
            : $default;
    }

    /**
     * Baut die Request-Header einmalig aus der Webserver-Umgebung auf.
     */
    private static function headers(): array
    {
        if (self::$headers !== null) {
            return self::$headers;
        }

        $headers = [];

        if (function_exists('getallheaders')) {
            $nativeHeaders = getallheaders();

            if (is_array($nativeHeaders)) {
                foreach ($nativeHeaders as $name => $value) {
                    $headers[
                        strtolower(trim((string)$name))
                    ] = $value;
                }
            }
        }

        // Fallback für SAPIs/Webserver ohne vollständiges getallheaders().
        foreach ($_SERVER as $name => $value) {
            if (!str_starts_with($name, 'HTTP_')) {
                continue;
            }

            $headerName = strtolower(
                str_replace(
                    '_',
                    '-',
                    substr($name, 5)
                )
            );

            $headers[$headerName] ??= $value;
        }

        $specialHeaders = [
            'CONTENT_TYPE'   => 'content-type',
            'CONTENT_LENGTH' => 'content-length',
            'CONTENT_MD5'    => 'content-md5',
        ];

        foreach ($specialHeaders as $serverKey => $headerName) {
            if (isset($_SERVER[$serverKey])) {
                $headers[$headerName] ??= $_SERVER[$serverKey];
            }
        }

        // Apache reicht Authorization je nach Konfiguration
        // teilweise nur unter diesem Server-Key weiter.
        if (
            !isset($headers['authorization'])
            && isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])
        ) {
            $headers['authorization'] =
                $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
        }

        self::$headers = $headers;

        return self::$headers;
    }
}