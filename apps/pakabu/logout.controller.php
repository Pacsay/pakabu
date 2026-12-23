<?php

final class logout
{
    public const HTTP_METHODS = ['index' => ['GET', 'POST']];

    /** Der Footer öffnet die Bestätigung. Erst der bestätigte POST meldet ab. */
    public static function index(): Response
    {
        if (!Auth::check()) {
            return Response::redirect(Backend::path('/login'), 303);
        }

        $status = 200;
        if (Request::method() === 'POST') {
            if (PakabuLoginService::acceptToken()) {
                Auth::logout();
                return Response::redirect(Backend::path('/login'), 303);
            }
            $status = 403;
            View::set('error', 'Bitte bestätige die Abmeldung erneut.');
        }

        Html::title('Pakabu – Abmelden');
        View::set('token', PakabuLoginService::token());
        return Html::page('logout', $status)->header('Cache-Control', 'no-store');
    }
}
