<?php

class home
{
    /**
     * Liefert die Vano-Fallback-Startseite.
     */
    public static function index(): Response
    {
        return Html::page('home');
    }
}