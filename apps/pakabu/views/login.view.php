<section class="uk-flex uk-flex-center uk-padding-small">
    <div class="uk-card uk-card-default uk-card-body uk-width-large uk-border-rounded">
        <h1 class="uk-card-title">Bei Pakabu anmelden</h1>
        <?php if (isset($error)): ?>
            <p class="uk-text-danger" role="alert"><?= Html::escape($error) ?></p>
        <?php endif; ?>
        <form class="uk-form-stacked" method="post" action="<?= Html::escape(Backend::path('/login')) ?>">
            <input type="hidden" name="token" value="<?= Html::escape($token) ?>">
            <div class="uk-margin">
                <label class="uk-form-label" for="username">Benutzername</label>
                <input class="uk-input" type="text" id="username" name="username"
                       autocomplete="username" autocapitalize="none" spellcheck="false" required>
            </div>
            <div class="uk-margin">
                <label class="uk-form-label" for="password">Passwort</label>
                <input class="uk-input" type="password" id="password" name="password"
                       autocomplete="current-password" required>
            </div>
            <button type="submit" class="uk-button uk-button-primary uk-width-1-1">Anmelden</button>
        </form>
    </div>
</section>
