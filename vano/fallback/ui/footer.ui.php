<?php
Html::css('/assets/vano/footer/footer.css');
?>
<footer class="va-footer">
    <div class="va-footer-inner">

        <div class="va-footer-side">
            <img src="<?= Html::escape(View::value('assetsLogo', View::value('coreAssetsLogo', ''))) ?>" class="va-footer-logo" alt="{{appName}}">
            <span class="va-footer-text">{{appSlogan}}</span>
        </div>

        <div class="va-footer-legal">
            <a href="<?= Html::escape(Backend::path('/impressum')) ?>">Impressum</a>

            <?php if (Backend::app() !== null): ?>
                <?php if (Auth::check()): ?>
                    <a title="Abmelden" class="uk-icon-button va-footer-auth"
                        href="<?= Html::escape(Backend::path('/logout')) ?>"
                        uk-icon="icon: sign-out; ratio: 0.7" aria-label="Abmelden">
                    </a>
                <?php else: ?>
                    <a title="Anmelden" class="uk-icon-button va-footer-auth"
                        href="<?= Html::escape(Backend::path('/login')) ?>"
                        uk-icon="icon: sign-in; ratio: 0.7" aria-label="Anmelden">
                    </a>
                <?php endif; ?>
            <?php endif; ?>

            <a href="<?= Html::escape(Backend::path('/datenschutz')) ?>">Datenschutz</a>
        </div>

        <div class="va-footer-side">
            <span class="va-footer-text">{{coreHeart}}</span>
            <img src="{{coreAssetsLogo}}" class="va-footer-logo" alt="{{coreName}}">
        </div>

    </div>
</footer>
