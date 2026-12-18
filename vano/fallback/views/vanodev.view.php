<?php
$data = View::get('vanoDev');

if (!is_array($data)) {
    throw new RuntimeException(
        'VanoDev: Seitendaten fehlen.'
    );
}

$token = is_string($data['token'] ?? null)
    ? $data['token']
    : '';

$canSyncCore = ($data['canSyncCore'] ?? false) === true;
$canInstall = ($data['canInstall'] ?? false) === true;
$canRelease = ($data['canRelease'] ?? false) === true;
$releaseTarget = is_string($data['releaseTarget'] ?? null)
    ? $data['releaseTarget']
    : '';
$summary = is_array($data['summary'] ?? null)
    ? $data['summary']
    : null;
$configComparison = $summary['configComparison'] ?? [];

// INI-Werte sind reiner Text, auch wenn sie Vano-Platzhalter enthalten.
$escapeConfig = static fn(string $value): string => str_replace(
    ['{', '}'], ['&#123;', '&#125;'], Html::escape($value)
);
?>
<article class="uk-article">

    <h1>Vano Development</h1>

    <p class="uk-text-lead">
        Lokale Werkzeuge für die aktuelle Vano-Entwicklungsumgebung.
    </p>

    <?php if ($summary !== null): ?>
        <?php
        $summaryType = match ($summary['type'] ?? '') {
            'danger'  => 'danger',
            'warning' => 'warning',
            default   => 'success',
        };
        ?>
        <div class="uk-alert-<?= Html::escape($summaryType) ?>" uk-alert>
            <p>
                <strong><?= Html::escape($summary['title'] ?? '') ?></strong><br>
                <?= Html::escape($summary['message'] ?? '') ?>
            </p>

            <?php
            $isPreview = ($summary['preview'] ?? false) === true;

            $summaryLists = $isPreview
                ? [
                    'updated' => 'Würde aktualisieren',
                    'removed' => 'Würde entfernen',
                ]
                : [
                    'updated' => 'Aktualisiert',
                    'removed' => 'Entfernt',
                ];
            ?>

            <?php foreach ($summaryLists as $key => $label): ?>
                <?php if (!empty($summary[$key]) && is_array($summary[$key])): ?>
                    <p><strong><?= Html::escape($label) ?>:</strong></p>
                    <ul class="uk-list uk-list-bullet">
                        <?php foreach ($summary[$key] as $file): ?>
                            <li><code><?= Html::escape($file) ?></code></li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            <?php endforeach; ?>

            <?php if ($configComparison === [] && !empty($summary['warnings']) && is_array($summary['warnings'])): ?>
                <p><strong>Manuell prüfen:</strong></p>
                <ul class="uk-list uk-list-bullet">
                    <?php foreach ($summary['warnings'] as $warning): ?>
                        <li><?= Html::escape($warning) ?></li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($configComparison !== []): ?>
        <h2>Konfigurationsvergleich</h2>
        <p class="uk-text-meta">
            Vorhandene Prod-Konfigurationen bleiben unverändert. Unterschiede bitte manuell prüfen.
            Sensible Werte werden anhand typischer Schlüsselnamen und Wertmuster maskiert.
        </p>

        <?php foreach ($configComparison as $file): ?>
            <?php $differences = $file['differences']; ?>
            <div class="uk-margin-medium-bottom">
                <h3 class="uk-margin-small-bottom uk-text-break"><?= $escapeConfig($file['path']) ?></h3>
                <p class="uk-text-meta uk-margin-remove-top">
                    <?= match ($file['status']) {
                        'missing-dev' => 'Dev-Datei fehlt – kein Vergleich möglich.',
                        'missing-prod' => 'Prod-Datei fehlt vollständig – bitte manuell anlegen.',
                        'unreadable-prod' => 'Prod-Datei konnte nicht gelesen werden – kein Vergleich möglich.',
                        default => $differences === []
                            ? 'Prod-Datei unverändert erhalten · keine Abweichungen.'
                            : 'Prod-Datei unverändert erhalten · ' . count($differences) . ' Abweichung(en).',
                    } ?>
                </p>
                <?php if ($differences !== []): ?>
                    <div class="uk-overflow-auto">
                        <table class="uk-table uk-table-small uk-table-divider uk-table-middle uk-margin-remove-top">
                            <thead>
                                <tr><th>Section / Key</th><th>Dev</th><th>Prod</th><th>Status</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($differences as $row): ?>
                                    <tr>
                                        <td class="uk-text-break">
                                            <?php if ($row['section'] !== ''): ?>
                                                <div class="uk-text-meta">[<?= $escapeConfig($row['section']) ?>]</div>
                                            <?php endif; ?>
                                            <strong><?= $escapeConfig($row['key'] ?? 'Section') ?></strong>
                                        </td>
                                        <?php foreach (['dev', 'prod'] as $side): ?>
                                            <td class="uk-text-break">
                                                <?php if ($row[$side] === null): ?>
                                                    <span class="<?= $side === 'prod' ? 'uk-text-danger' : 'uk-text-meta' ?>">Fehlt</span>
                                                <?php else: ?>
                                                    <code class="uk-text-break"><?= $escapeConfig($row[$side]) ?></code>
                                                <?php endif; ?>
                                            </td>
                                        <?php endforeach; ?>
                                        <td>
                                            <?= match ($row['status']) {
                                                'missing-prod' => '<span class="uk-text-danger">'
                                                    . ($row['sectionMissing'] ? 'Section fehlt in Prod' : 'Fehlt in Prod') . '</span>',
                                                'prod-only' => '<span class="uk-text-meta">'
                                                    . ($row['sectionMissing'] ? 'Section nur in Prod' : 'Nur in Prod') . '</span>',
                                                default => '<span class="uk-text-warning">Abweichend</span>',
                                            } ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <?php if ($token === ''): ?>
        <div class="uk-alert-danger" uk-alert>
            <p>
                In <code>config/installation.ini</code> ist kein Update-Token konfiguriert.
            </p>
        </div>
    <?php endif; ?>

    <?php if ($canSyncCore): ?>
        <h2>Core synchronisieren</h2>

        <p>
            Übernimmt den aktuellen Vano-Core in diese Entwicklungs-App.
        </p>

        <form
            method="post"
            action="<?= Html::escape(Backend::path('/vanodev/preview')) ?>"
            class="uk-display-inline-block uk-margin-small-right"
        >
            <input
                type="hidden"
                name="token"
                value="<?= Html::escape($token) ?>"
            >

            <button
                class="uk-button uk-button-default"
                type="submit"
                <?= $token === '' ? 'disabled' : '' ?>
            >
                Änderungen prüfen
            </button>
        </form>

        <form
            method="post"
            action="<?= Html::escape(Backend::path('/vanodev/update')) ?>"
            class="uk-display-inline-block"
        >
            <input
                type="hidden"
                name="token"
                value="<?= Html::escape($token) ?>"
            >

            <button
                class="uk-button uk-button-primary"
                type="submit"
                <?= $token === '' ? 'disabled' : '' ?>
            >
                Core synchronisieren
            </button>
        </form>
    <?php endif; ?>

    <?php if ($canInstall): ?>
        <h2>Neue App erstellen</h2>

        <p>
            Erstellt eine neue Entwicklungs-App im parallelen <code>vano-apps</code>-Verzeichnis.
        </p>

        <form method="post" action="<?= Html::escape(Backend::path('/vanodev/install')) ?>" class="uk-form-stacked">
            <input type="hidden" name="token" value="<?= Html::escape($token) ?>">

            <div class="uk-margin">
                <label class="uk-form-label" for="vanodev-app">App-Name</label>
                <div class="uk-form-controls">
                    <input
                        id="vanodev-app"
                        class="uk-input uk-form-width-medium"
                        type="text"
                        name="app"
                        pattern="[A-Za-z0-9_-]+"
                        autocomplete="off"
                        required
                    >
                </div>
            </div>

            <button
                class="uk-button uk-button-primary"
                type="submit"
                <?= $token === '' ? 'disabled' : '' ?>
            >
                App erstellen
            </button>
        </form>
    <?php endif; ?>

    <?php if ($canRelease): ?>
        <h2>Prod-Version erstellen</h2>

        <p>
            Erstellt ein bereinigtes Prod-Abbild der aktuellen Installation unter
            <code><?= Html::escape($releaseTarget) ?></code>.
        </p>

        <form method="post" action="<?= Html::escape(Backend::path('/vanodev/release')) ?>">
            <input type="hidden" name="token" value="<?= Html::escape($token) ?>">

            <button
                class="uk-button uk-button-primary"
                type="submit"
                <?= $token === '' ? 'disabled' : '' ?>
            >
                Prod-Version erstellen
            </button>
        </form>
    <?php endif; ?>

    <?php if (!$canSyncCore && !$canInstall && !$canRelease): ?>
        <p>
            Für diese Installation ist aktuell keine Entwicklungsaktion verfügbar.
        </p>
    <?php endif; ?>

</article>
