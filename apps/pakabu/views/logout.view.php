<section class="uk-flex uk-flex-center uk-padding-small">
    <div class="uk-card uk-card-default uk-card-body uk-width-large uk-border-rounded">
        <h1 class="uk-card-title">Von Pakabu abmelden?</h1>
        <?php if (isset($error)): ?>
            <p class="uk-text-danger" role="alert"><?= Html::escape($error) ?></p>
        <?php endif; ?>
        <form method="post" action="<?= Html::escape(Backend::path('/logout')) ?>">
            <input type="hidden" name="token" value="<?= Html::escape($token) ?>">
            <button type="submit" class="uk-button uk-button-primary">Abmelden</button>
            <a class="uk-button uk-button-text uk-margin-small-left"
               href="<?= Html::escape(Backend::path('/')) ?>">Abbrechen</a>
        </form>
    </div>
</section>
