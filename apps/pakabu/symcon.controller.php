<?php

final class symcon
{
    public const HTTP_METHODS = [
        'sync' => ['POST'],
    ];

    /** Nimmt ausschließlich authentifizierte Symcon-Messdaten entgegen. */
    public function sync(): Response
    {
        $key = Config::get('symcon', 'apiKey');
        $provided = Request::header('X-API-Key');
        if (!is_string($key) || trim($key) === '' || !is_string($provided)
            || !hash_equals($key, $provided)) {
            return self::error('unauthorized', 401);
        }

        $type = explode(';', (string) Request::header('Content-Type', ''))[0];
        if (strtolower(trim($type)) !== 'application/json') {
            return self::error('json_required', 415);
        }

        $body = Request::body();
        if (strlen($body) > 65536) {
            return self::error('payload_too_large', 413);
        }

        try {
            // Objekte und Listen müssen für die Strukturprüfung unterscheidbar bleiben.
            $payload = json_decode($body, false, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return self::error('invalid_json', 400);
        }

        try {
            $result = SymconSyncService::receive($payload);
            return Response::json(['success' => true] + $result);
        } catch (InvalidArgumentException) {
            return self::error('invalid_payload', 422);
        } catch (RuntimeException | JsonException) {
            Log::error('Symcon: Energiestatus konnte nicht gelesen oder gespeichert werden.');
            return self::error('storage_error', 500);
        }
    }

    /** Liefert ein einheitliches Fehlerformat ohne interne Details. */
    private static function error(string $error, int $status): Response
    {
        return Response::json(['success' => false, 'error' => $error], $status);
    }
}
