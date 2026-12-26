<?php

final class hems
{
    /** Schützt die HEMS-Seite und merkt das Ziel für den Rücksprung nach dem Login. */
    public static function index(): Response
    {
        if (!Auth::check()) {
            return Auth::redirectToLogin(Backend::path('/login'));
        }

        if (!Auth::can('hems.view')) {
            return Response::text('Zugriff verweigert.', 403)->header('Cache-Control', 'no-store');
        }

        Html::title('HEMS – Pakabu');
        return Html::page('hems', 200, 'hems')->header('Cache-Control', 'no-store');
    }

    /** Liefert dem Dashboard JSON, auch wenn die Anmeldung inzwischen abgelaufen ist. */
    public static function data(): Response
    {
        if (!Auth::check()) {
            return self::error('unauthorized', 401);
        }
        if (!Auth::can('hems.view')) {
            return self::error('forbidden', 403);
        }

        try {
            return Response::json(['success' => true] + SymconSyncService::hemsSnapshot())
                ->header('Cache-Control', 'no-store');
        } catch (RuntimeException | JsonException) {
            Log::error('HEMS: Gespeicherte Daten konnten nicht gelesen werden.');
            return self::error('storage_error', 500);
        }
    }

    /** Hält Fehlerantworten frei von internen Details und verhindert deren Zwischenspeicherung. */
    private static function error(string $reason, int $status): Response
    {
        return Response::json(['success' => false, 'error' => $reason], $status)
            ->header('Cache-Control', 'no-store');
    }
}
