<?php
Html::css('/assets/pakabu/pakabu.css');
Html::css('/assets/pakabu/hems.css');
Html::script('/assets/uikit/uikit.min.js');
Html::script('/assets/uikit/uikit-icons.min.js');
Html::script('/assets/pakabu/hems.js');
?>
<header class="hems-header uk-flex uk-flex-middle">
    <a class="hems-brand uk-flex uk-flex-middle" href="<?= Html::escape(Backend::path('/')) ?>" aria-label="Pakabu Startseite">
        <svg width="26" height="26" viewBox="0 0 28 28" fill="none" stroke="currentColor"
             stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="M3 13V11L14 3l11 8v12a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-3"/>
            <path d="M1 17h8l3-6 4 10 3-6h3"/>
        </svg>
        Pakabu
    </a>
    <h1>HEMS</h1>
    <div class="uk-margin-auto-left uk-flex uk-flex-middle">
        <button type="button" class="hems-status uk-flex uk-flex-middle" aria-label="Symcon-Verbindungen">
            <span data-source="symcon4">S4</span>
            <span data-source="symcon9">S9</span>
        </button>
        <div class="uk-padding-small uk-text-small" uk-dropdown="pos: bottom-right; mode: hover, click">
            <div id="symcon4-info">S4 – wird geprüft</div>
            <div id="symcon9-info">S9 – wird geprüft</div>
        </div>
        <a class="hems-action" href="<?= Html::escape(Backend::path('/logout')) ?>"
           aria-label="Abmelden" title="Abmelden" uk-icon="icon: sign-out"></a>
        <button type="button" class="hems-action" aria-label="Menü öffnen" aria-controls="offcanvas"
                uk-icon="icon: menu; ratio: 1.2" uk-toggle="target: #offcanvas"></button>
    </div>
</header>
<?= View::ui('sidebar') ?>
<main class="hems-main" data-url="<?= Html::escape(Backend::path('/hems/data')) ?>" aria-label="Energieübersicht">
    <?= $layout['content'] ?>
</main>
