<?php

return [
    [
        'label' => 'Home',
        'href'  => '/',
        'icon'  => 'home',
    ],
    [
        'label' => 'Legal',
        'icon'  => 'file-text',
        'children' => [
            [
                'label' => 'Impressum',
                'href'  => '/impressum',
            ],
            [
                'label' => 'Datenschutz',
                'href'  => '/datenschutz',
            ],
        ],
    ],
];