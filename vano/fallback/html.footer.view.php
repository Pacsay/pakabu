<?php
echo PHP_EOL;

foreach ($html['scripts'] as $script) {
    echo
        '    <script src="'
        . Html::escape($script)
        . '"></script>' . PHP_EOL;
}

if (!empty($html['javascript'])) {
    if ($html['scripts'] !== []) {
        echo PHP_EOL;
    }

    echo '    <script>' . PHP_EOL;
    echo implode(PHP_EOL, $html['javascript']) . PHP_EOL;
    echo '    </script>' . PHP_EOL;
}

if ($html['scripts'] !== [] || !empty($html['javascript'])) {
    echo PHP_EOL;
}
?>
</body>
</html>