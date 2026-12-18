<?php

class impressum
{
    public static function index(): Response
    {
        return Html::page('impressum');
    }
}