<article class="uk-article">

    <h1>Da ist etwas schiefgegangen</h1>

    <p>
        Die Seite konnte aufgrund eines internen Fehlers nicht geladen werden.
    </p>

    <p>
        <a href="<?= Html::escape(Backend::path('/')) ?>">Zur Startseite</a>
    </p>

    <?php
    $errorMessage = View::get('errorMessage');

    if (
        is_string($errorMessage)
        && $errorMessage !== ''
    ):
    ?>
        <details>
            <summary>Technische Details</summary>

            <pre><?= Html::escape($errorMessage) ?></pre>
        </details>
    <?php endif; ?>

</article>