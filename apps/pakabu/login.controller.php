<?php

final class login
{
    public const HTTP_METHODS = ['index' => ['GET', 'POST']];

    /** Meldet den Familienzugang an und kehrt zum vorgemerkten Ziel zurück. */
    public static function index(): Response
    {
        if (Auth::check()) {
            return Auth::redirectAfterLogin(Backend::path('/'));
        }

        $status = 200;
        if (Request::method() === 'POST') {
            if (!PakabuLoginService::acceptToken()) {
                $status = 403;
                View::set('error', 'Bitte sende das Formular erneut ab.');
            } elseif (PakabuLoginService::matches(Request::post('username'), Request::post('password'))) {
                Auth::login('family', 'Familie', ['user']);
                return Auth::redirectAfterLogin(Backend::path('/'));
            } else {
                $status = 401;
                View::set('error', 'Benutzername oder Passwort stimmt nicht.');
            }
        }

        Html::title('Pakabu – Anmelden');
        View::set('token', PakabuLoginService::token());
        return Html::page('login', $status)->header('Cache-Control', 'no-store');
    }
}
