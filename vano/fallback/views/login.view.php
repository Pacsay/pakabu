<section class="uk-flex uk-flex-center uk-padding">
    <div class="uk-card uk-card-default uk-card-body uk-width-large uk-border-rounded">
        <p class="uk-text-meta uk-text-uppercase">Go for more...</p>
        <h1 class="uk-card-title">Login</h1>

        <form method="post" action="<?= Html::escape(Backend::path('/login')) ?>">
            
            <div class="uk-margin">
                <div class="uk-inline uk-width-1-1">
                    <span class="uk-form-icon" uk-icon="icon: user"></span>
                    <input class="uk-input" type="text"
                        name="username" placeholder="Benutzername" autocomplete="username">
                </div>
            </div>

            <div class="uk-margin">
                <div class="uk-inline uk-width-1-1">
                    <span class="uk-form-icon" uk-icon="icon: lock"></span>
                    <input class="uk-input" type="password" required autofocus
                        name="password" placeholder="Passwort" autocomplete="current-password">
                </div>
            </div>

            <button type="submit" class="uk-button uk-button-primary uk-width-1-1">
                Login
            </button>
        </form>
    </div>
</section>