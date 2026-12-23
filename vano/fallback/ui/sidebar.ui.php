<?php

Html::css('/assets/vano/sidebar/sidebar.css');

$menu = Navigation::items();

// Optionale App-Ergänzung: einmal rendern, in Desktop und Offcanvas ausgeben.
$systemInfo = View::ui('system-info');

$renderMenu = function (array $items, int $level = 1) use (&$renderMenu): void {
    foreach ($items as $item) {
        $children = $item['children'] ?? [];
        $hasChildren = $children !== [];
        $iconRatio = $level === 1 ? 1 : 0.8;

        $classes = [];

        if ($hasChildren) {
            $classes[] = 'uk-parent';

            if ($item['open'] ?? false) {
                $classes[] = 'uk-open';
            }
        } elseif ($item['active'] ?? false) {
            $classes[] = 'uk-active';
        }

        $href = (string)($item['href'] ?? '#');
        $newTab = ($item['target'] ?? '') === '_blank'
            || preg_match('~^https?://~i', $href) === 1;
        ?>
        <li<?= $classes ? ' class="' . implode(' ', $classes) . '"' : '' ?>>
            <a href="<?= Html::escape($href) ?>"<?= $newTab ? ' target="_blank" rel="noopener noreferrer"' : '' ?>>

                <?php if (isset($item['icon'])): ?>
                    <span uk-icon="<?= Html::escape(
                        'icon: ' . $item['icon'] . '; ratio: ' . $iconRatio
                    ) ?>"></span>
                <?php endif; ?>

                <?= Html::escape($item['label']) ?>

                <?php if ($hasChildren): ?>
                    <span uk-nav-parent-icon></span>
                <?php endif; ?>

            </a>

            <?php if ($hasChildren): ?>
                <ul class="uk-nav-sub">
                    <?php $renderMenu($children, $level + 1); ?>
                </ul>
            <?php endif; ?>
        </li>
        <?php
    }
};

?>

<div class="va-sidebar uk-visible@m uk-padding">

    <ul
        class="uk-nav-default uk-margin-top"
        uk-nav="multiple: true"
    >
        <?php $renderMenu($menu); ?>
    </ul>

    <ul class="uk-nav uk-nav-default uk-margin-top">
        <li class="uk-nav-header">
            System Info
        </li>

        <li class="uk-text-meta">
            <?php if (View::value('appName') !== null): ?>
                {{appName}} {{appVersion}} <br>
            <?php endif; ?>
            {{coreName}} {{coreVersion}}
        </li>

        <?= $systemInfo ?>
    </ul>

</div>

<div
    id="offcanvas"
    uk-offcanvas="mode: slide; overlay: true"
>
    <div class="uk-offcanvas-bar">
        <div class="uk-panel">

            <ul
                class="uk-nav-default uk-margin-top"
                uk-nav="multiple: true"
            >
                <?php $renderMenu($menu); ?>
            </ul>

            <ul class="uk-nav uk-nav-default uk-margin-top">
                <li class="uk-nav-header">
                    System Info
                </li>

                <li class="uk-text-meta">
                    <?php if (View::value('appName') !== null): ?>
                        {{appName}} {{appVersion}} <br>
                    <?php endif; ?>
                    {{coreName}} {{coreVersion}}
                </li>

                <?= $systemInfo ?>
            </ul>

        </div>
    </div>
</div>