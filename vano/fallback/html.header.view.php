<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= Html::escape($html['title']) ?></title>

    <meta name="application-name" content="<?= Html::escape($html['appName']) ?>">
    <meta name="apple-mobile-web-app-title" content="<?= Html::escape($html['appName']) ?>">

    <meta http-equiv="Cache-Control" content="no-store, no-cache, must-revalidate">
    <meta http-equiv="Pragma" content="no-cache">
    <meta http-equiv="Expires" content="0">

    <meta name="apple-touch-fullscreen" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black">

<?php
$iconLinks = [];

if ($html['favicon'] !== '') {
    $iconLinks[] =
        '    <link rel="icon" type="image/png" sizes="512x512" href="'
        . Html::escape($html['favicon'])
        . '">';
}

if ($html['appleTouchIcon'] !== '') {
    $iconLinks[] =
        '    <link rel="apple-touch-icon" sizes="512x512" href="'
        . Html::escape($html['appleTouchIcon'])
        . '">';
}

if ($iconLinks !== []) {
    echo implode(PHP_EOL, $iconLinks) . PHP_EOL;
}

if ($iconLinks !== [] && $html['stylesheets'] !== []) {
    echo PHP_EOL;
}

foreach ($html['stylesheets'] as $stylesheet) {
    echo
        '    <link rel="stylesheet" href="'
        . Html::escape($stylesheet)
        . '">' . PHP_EOL;
}
?>
</head>
<body>