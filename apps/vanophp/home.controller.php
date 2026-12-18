<?php

class home
{
    public static function index(): Response
    {
        Html::title('Vano PHP');

        return Html::page('home');
    }
}