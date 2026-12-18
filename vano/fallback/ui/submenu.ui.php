<?php

Html::css('/assets/vano/submenu/submenu.css');

$items = $ui['items'] ?? [];

if (!is_array($items) || $items === []) {
    throw new InvalidArgumentException(
        "UI 'submenu': items wird benötigt."
    );
}

?>

<nav
    class="va-submenu"
    uk-sticky
    aria-label="Seitennavigation"
>
    <?php foreach ($items as $item): ?>
        <?php
        if (!is_array($item)) {
            throw new InvalidArgumentException(
                "UI 'submenu': Jeder Eintrag muss ein Array sein."
            );
        }

        $label = trim((string)($item['label'] ?? ''));
        $href = trim((string)($item['href'] ?? ''));
        $icon = trim((string)($item['icon'] ?? ''));

        if ($label === '' || $href === '') {
            throw new InvalidArgumentException(
                "UI 'submenu': label und href werden benötigt."
            );
        }
        ?>

        <a
            class="va-submenu-item"
            href="<?= Html::escape($href) ?>"
        >
            <?php if ($icon !== ''): ?>
                <span
                    uk-icon="<?= Html::escape('icon: ' . $icon) ?>"
                ></span>
            <?php endif; ?>

            <?= Html::escape($label) ?>
        </a>
    <?php endforeach; ?>
</nav>