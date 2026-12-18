<?php

class docs
{
    public const HTTP_METHODS = [
        'page' => ['GET'],
    ];

    public static function page(string $page): Response
    {
        if (!preg_match('/^[a-z0-9][a-z0-9_-]*$/', $page)) {
            return Html::page('404', 404);
        }

        $file = __DIR__ . '/content/' . $page . '.content';

        if (!is_file($file)) {
            return Html::page('404', 404);
        }

        Html::title('Vano Dokumentation');

        View::set(
            'markupContent',
            Markup::renderFile($file)
        );

        return Html::page('markup');
    }
}
