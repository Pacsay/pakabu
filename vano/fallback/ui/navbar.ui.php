<?php

Html::css('/assets/vano/navbar/navbar.css');

$assetPath = trim((string)(Config::get('assets', 'path') ?? ''), '/');
$bannerImages = Config::get('assets', 'bannerImg') ?? [];

if (!is_array($bannerImages)) {
    $bannerImages = [$bannerImages];
}

$bannerImages = array_values(
    array_filter(
        array_map(
            static fn($file) => trim((string)$file),
            $bannerImages
        ),
        static fn($file) => $file !== ''
    )
);
?>

<div class="uk-navbar-container va-headerbar" uk-sticky>
    <div class="uk-container uk-container-expand uk-padding-remove">
        <nav class="uk-navbar uk-margin-right">

            <div class="uk-navbar-left">
                <a aria-label="Startseite" class="uk-navbar-item uk-logo" 
                    href="<?= Html::escape(Backend::path('/')) ?>">
                    <img src="<?= Html::escape(View::value('assetsLogo', View::value('coreAssetsLogo', ''))) ?>" alt="" class="uk-margin-small-right va-headerbar-logo">
                </a>
            </div>
            <div class="uk-visible@s va-headerbar-slogan">{{appSlogan}}</div>


            <div class="uk-navbar-right uk-flex uk-flex-middle">
                <?php if ($bannerImages !== []): ?>
                    <div class="va-navbar-banners">
                        <?php foreach ($bannerImages as $bannerImage): ?>
                            <img alt="" class="va-navbar-banner" 
                                src="<?= Html::escape('/' . $assetPath . '/' . ltrim($bannerImage, '/')) ?>">
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
                <a class="uk-navbar-toggle uk-hidden@m" href="#offcanvas" uk-navbar-toggle-icon uk-toggle aria-label="Menü öffnen"></a>
            </div>
        </nav>
    </div>
</div>