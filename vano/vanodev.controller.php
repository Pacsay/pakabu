<?php

final class vanodev
{
    public const HTTP_METHODS = [
        'index'   => ['GET'],
        'preview' => ['POST'],
        'update'  => ['POST'],
        'install' => ['POST'],
        'release' => ['POST'],
    ];

    /**
     * Zeigt die lokalen Entwicklungswerkzeuge der aktuellen Installation.
     */
    public function index(): Response
    {
        self::requireDevelopment();

        return self::renderPage();
    }
    
    /**
     * Zeigt die Änderungen eines Core-Syncs, ohne Dateien zu verändern.
     */
    public function preview(): Response
    {
        self::requireDevelopment();

        if (!self::isValidToken(Request::post('token'))) {
            return self::renderPage(
                [
                    'type'    => 'danger',
                    'title'   => 'Core-Prüfung abgelehnt',
                    'message' => 'Ungültiger oder fehlender Token.',
                ],
                403
            );
        }

        $sourceRoot = self::coreSourceRoot();
        $targetRoot = realpath(ROOT);

        if (
            $sourceRoot === null
            || $targetRoot === false
            || $sourceRoot === $targetRoot
        ) {
            return self::renderPage(
                [
                    'type'    => 'danger',
                    'title'   => 'Core-Prüfung fehlgeschlagen',
                    'message' => 'Quell- oder Zielverzeichnis konnte nicht eindeutig aufgelöst werden.',
                ],
                500
            );
        }

        try {
            $result = CoreSync::preview(
                $sourceRoot,
                $targetRoot
            );
        } catch (Throwable $e) {
            return self::renderPage(
                [
                    'type'    => 'danger',
                    'title'   => 'Core-Prüfung fehlgeschlagen',
                    'message' => $e->getMessage(),
                ],
                500
            );
        }

        $updated = $result['updated'] ?? [];
        $removed = $result['removed'] ?? [];

        if ($updated === [] && $removed === []) {
            return self::renderPage([
                'type'    => 'success',
                'title'   => 'Keine Abweichungen',
                'message' => 'Ein Core-Sync würde aktuell keine Dateien verändern.',
                'preview' => true,
            ]);
        }

        return self::renderPage([
            'type'    => 'warning',
            'title'   => 'Core-Abweichungen gefunden',
            'message' => sprintf(
                '%d Datei(en) würden aktualisiert, %d Datei(en) entfernt.',
                count($updated),
                count($removed)
            ),
            'preview' => true,
            'updated' => $updated,
            'removed' => $removed,
        ]);
    }

    /**
     * Synchronisiert den konfigurierten Vano-Core in die aktuelle Entwicklungs-App.
     */
    public function update(): Response
    {
        self::requireDevelopment();

        if (!self::isValidToken(Request::post('token'))) {
            return self::renderPage(
                [
                    'type'    => 'danger',
                    'title'   => 'Core-Sync abgelehnt',
                    'message' => 'Ungültiger oder fehlender Token.',
                ],
                403
            );
        }

        $sourceRoot = self::coreSourceRoot();
        $targetRoot = realpath(ROOT);

        if (
            $sourceRoot === null
            || $targetRoot === false
            || $sourceRoot === $targetRoot
        ) {
            return self::renderPage(
                [
                    'type'    => 'danger',
                    'title'   => 'Core-Sync fehlgeschlagen',
                    'message' => 'Quell- oder Zielverzeichnis konnte nicht eindeutig aufgelöst werden.',
                ],
                500
            );
        }

        try {
            $result = CoreSync::sync(
                $sourceRoot,
                $targetRoot
            );
        } catch (Throwable $e) {
            return self::renderPage(
                [
                    'type'    => 'danger',
                    'title'   => 'Core-Sync fehlgeschlagen',
                    'message' => $e->getMessage(),
                ],
                500
            );
        }

        $updated = $result['updated'] ?? [];
        $removed = $result['removed'] ?? [];

        if ($updated === [] && $removed === []) {
            return self::renderPage([
                'type'    => 'success',
                'title'   => 'Core ist aktuell',
                'message' => 'Es war keine Synchronisierung notwendig.',
            ]);
        }

        return self::renderPage([
            'type'    => 'success',
            'title'   => 'Core synchronisiert',
            'message' => sprintf(
                '%d Datei(en) aktualisiert, %d Datei(en) entfernt.',
                count($updated),
                count($removed)
            ),
            'updated' => $updated,
            'removed' => $removed,
        ]);
    }

    /**
     * Erstellt aus dem aktuellen Vano-Core eine neue Entwicklungs-App im parallelen vano-apps-Verzeichnis.
     */
    public function install(): Response
    {
        self::requireDevelopment();

        if (!self::isValidToken(Request::post('token'))) {
            return self::renderPage(
                [
                    'type'    => 'danger',
                    'title'   => 'Installation abgelehnt',
                    'message' => 'Ungültiger oder fehlender Token.',
                ],
                403
            );
        }

        $appName = Request::post('app');

        if (!is_string($appName)) {
            return self::renderPage(
                [
                    'type'    => 'danger',
                    'title'   => 'Installation abgelehnt',
                    'message' => 'Ungültiger App-Name.',
                ],
                400
            );
        }

        $displayName = trim($appName);

        if (
            $displayName === ''
            || !Backend::isValidAppName($displayName)
        ) {
            return self::renderPage(
                [
                    'type'    => 'danger',
                    'title'   => 'Installation abgelehnt',
                    'message' => 'Der App-Name darf nur Buchstaben, Zahlen, Bindestrich und Unterstrich enthalten.',
                ],
                400
            );
        }

        $appsRoot = self::appsRoot();

        if ($appsRoot === null) {
            return self::renderPage(
                [
                    'type'    => 'danger',
                    'title'   => 'Installation fehlgeschlagen',
                    'message' => 'Das parallele vano-apps-Verzeichnis wurde nicht gefunden.',
                ],
                500
            );
        }

        $app = strtolower($displayName);
        $targetRoot = $appsRoot . DIRECTORY_SEPARATOR . $app;

        if (file_exists($targetRoot)) {
            return self::renderPage(
                [
                    'type'    => 'danger',
                    'title'   => 'Installation abgebrochen',
                    'message' => "Die App '$app' existiert bereits.",
                ],
                409
            );
        }

        try {
            $updateToken = bin2hex(random_bytes(24));

            self::createDirectory($targetRoot);

            CoreSync::sync(
                ROOT,
                $targetRoot
            );

            self::createAppStructure(
                $targetRoot,
                $app
            );

            self::writeFile(
                $targetRoot . '/.gitignore',
                ".DS_Store\n"
                . "__MACOSX/\n\n"
                . "/apps/*/states/\n"
                . "/apps/*/logs/\n\n"
                . "*.log\n"
                . "*.tmp\n"
                . "*.zip\n"
            );

            self::writeFile(
                $targetRoot . '/apps/' . $app . '/' . $app . '.ini',
                self::appConfig(
                    $displayName,
                    $app
                )
            );

            self::writeFile(
                $targetRoot . '/apps/' . $app . '/' . $app . '-roles.ini',
                self::rolesConfig($app)
            );

            self::writeFile(
                $targetRoot . '/config/installation.ini',
                self::installationConfig(
                    $app,
                    $updateToken
                )
            );
        } catch (Throwable $e) {
            self::removeDirectory($targetRoot);

            return self::renderPage(
                [
                    'type'    => 'danger',
                    'title'   => 'Installation fehlgeschlagen',
                    'message' => $e->getMessage(),
                ],
                500
            );
        }

        return self::renderPage([
            'type'    => 'success',
            'title'   => 'App erstellt',
            'message' => "Die Entwicklungs-App '$app' wurde unter $targetRoot angelegt.",
        ]);
    }

    /**
     * Erstellt ein bereinigtes Prod-Abbild der aktuellen Entwicklungsinstallation.
     */
    public function release(): Response
    {
        self::requireDevelopment();

        if (!self::isValidToken(Request::post('token'))) {
            return self::renderPage(
                [
                    'type'    => 'danger',
                    'title'   => 'Prod-Build abgelehnt',
                    'message' => 'Ungültiger oder fehlender Token.',
                ],
                403
            );
        }

        $prodBaseRoot = self::prodBaseRoot();

        if ($prodBaseRoot === null) {
            return self::renderPage(
                [
                    'type'    => 'danger',
                    'title'   => 'Prod-Build fehlgeschlagen',
                    'message' => 'Das parallele vano-prod-Verzeichnis konnte nicht vorbereitet werden.',
                ],
                500
            );
        }

        try {
            $result = Release::build(
                ROOT,
                $prodBaseRoot
            );
        } catch (Throwable $e) {
            return self::renderPage(
                [
                    'type'    => 'danger',
                    'title'   => 'Prod-Build fehlgeschlagen',
                    'message' => $e->getMessage(),
                ],
                500
            );
        }

        $warnings = $result['configWarnings'] ?? [];
        $comparison = $result['configComparison'] ?? [];
        $needsReview = $warnings !== [] || array_any(
            $comparison,
            static fn(array $file): bool => $file['status'] !== 'compared' || $file['differences'] !== []
        );

        return self::renderPage([
            'type'     => $needsReview ? 'warning' : 'success',
            'title'    => !$needsReview
                ? 'Prod-Version bereit'
                : 'Prod-Version erstellt – Konfiguration prüfen',
            'message'  => sprintf(
                '%d Datei(en) übernommen. Ziel: %s',
                (int)($result['copied'] ?? 0),
                (string)($result['target'] ?? '')
            ),
            'warnings' => $warnings,
            'configComparison' => $comparison,
        ]);
    }

    /**
     * VanoDev ist ausschließlich in der erkannten Entwicklungsumgebung erreichbar.
     */
    private static function requireDevelopment(): void
    {
        if (!Config::isDevelopment()) {
            ErrorHandler::notFound(
                'VanoDev ist ausschließlich in der Entwicklungsumgebung verfügbar.'
            );
        }
    }

    /**
     * Rendert die kleine lokale VanoDev-Oberfläche.
     */
    private static function renderPage(
        ?array $summary = null,
        int $status = 200
    ): Response {
        $token = Config::get(
            'update',
            'updateToken'
        );

        View::set(
            'vanoDev',
            [
                'token'       => is_string($token) ? $token : '',
                'canSyncCore' => self::canSyncCore(),
                'canInstall'  => self::appsRoot() !== null,
                'canRelease'  => self::prodBaseRoot() !== null,
                'releaseTarget' => self::releaseTarget(),
                'summary'     => $summary,
            ]
        );

        Html::title('Vano Development');

        return Html::page(
            'vanodev',
            $status
        )->header(
            'Cache-Control',
            'no-store, no-cache, must-revalidate, max-age=0'
        );
    }

    /**
     * Prüft, ob für die aktuelle Installation ein externer Core synchronisiert werden kann.
     */
    private static function canSyncCore(): bool
    {
        $sourceRoot = self::coreSourceRoot();
        $targetRoot = realpath(ROOT);

        return
            $sourceRoot !== null
            && $targetRoot !== false
            && $sourceRoot !== $targetRoot;
    }

    /**
     * Löst den in installation.ini konfigurierten Core-Pfad auf.
     */
    private static function coreSourceRoot(): ?string
    {
        $relative = Config::get(
            'update',
            'updateResource'
        );

        if (!is_string($relative) || trim($relative) === '') {
            return null;
        }

        $root = realpath(
            dirname(ROOT)
            . DIRECTORY_SEPARATOR
            . $relative
        );

        return $root !== false && is_dir($root)
            ? $root
            : null;
    }

    /**
     * Liefert das parallele vano-apps-Verzeichnis, sofern es existiert.
     */
    private static function appsRoot(): ?string
    {
        $root = realpath(
            dirname(ROOT)
            . DIRECTORY_SEPARATOR
            . 'vano-apps'
        );

        return $root !== false && is_dir($root)
            ? $root
            : null;
    }

    /**
     * Liefert das parallele vano-prod-Verzeichnis. Es wird bei Bedarf vom Release-Builder angelegt.
     */
    private static function prodBaseRoot(): ?string
    {
        $root = realpath(ROOT);

        if ($root === false || !is_dir($root)) {
            return null;
        }

        $parent = dirname($root);

        // Entwicklungs-Apps liegen unter <workspace>/vano-apps/<app>.
        // vano-prod bleibt bewusst ein Geschwisterordner von vano-apps.
        $workspace = basename($parent) === 'vano-apps'
            ? dirname($parent)
            : $parent;

        $workspace = realpath($workspace);

        if ($workspace === false || !is_dir($workspace)) {
            return null;
        }

        return $workspace . DIRECTORY_SEPARATOR . 'vano-prod';
    }

    /**
     * Liefert den erwarteten Zielpfad des aktuellen Prod-Abbilds.
     */
    private static function releaseTarget(): ?string
    {
        $prodBaseRoot = self::prodBaseRoot();

        return $prodBaseRoot === null
            ? null
            : $prodBaseRoot . DIRECTORY_SEPARATOR . basename(ROOT);
    }

    /**
     * Prüft den übergebenen Token gegen die Installationskonfiguration.
     */
    private static function isValidToken(mixed $providedToken): bool
    {
        $expectedToken = Config::get(
            'update',
            'updateToken'
        );

        return
            is_string($expectedToken)
            && $expectedToken !== ''
            && is_string($providedToken)
            && hash_equals(
                $expectedToken,
                $providedToken
            );
    }

    /**
     * Legt die leeren App- und öffentlichen Asset-Verzeichnisse einer neuen Installation an.
     */
    private static function createAppStructure(
        string $targetRoot,
        string $app
    ): void {
        $directories = [
            $targetRoot . '/apps/' . $app . '/views',
            $targetRoot . '/public/assets/' . $app,
            $targetRoot . '/config',
        ];

        foreach ($directories as $directory) {
            self::createDirectory($directory);
        }
    }

    /**
     * Erzeugt die minimale App-Konfiguration inklusive vorbereitetem Asset-Pfad.
     */
    private static function appConfig(
        string $displayName,
        string $app
    ): string {
        return
            "; Vano App\n"
            . "; Diese Datei enthält ausschließlich Einstellungen dieser App.\n"
            . "; Framework- und Installationseinstellungen gehören nicht hierher.\n\n"
            . "[app]\n"
            . 'name = "' . self::iniValue($displayName) . '"' . "\n"
            . 'version = "0.0"' . "\n"
            . "\n[assets]\n"
            . 'path = "assets/' . self::iniValue($app) . '"' . "\n";
    }

    /**
     * Erzeugt eine minimale Rollen-Konfiguration für eine neue App.
     */
    private static function rolesConfig(string $app): string
    {
        return
            "; Vano Rollen\n"
            . "; Diese Datei definiert Rollen und deren Abilities für diese App.\n"
            . "; Die Rolle user ist ein Beispiel und kann frei angepasst oder ersetzt werden.\n\n"
            . "[user]\n"
            . 'abilities[] = "' . self::iniValue($app) . '.access"' . "\n"
            . "\n[admin]\n"
            . "superuser = true\n";
    }

    /**
     * Erzeugt die installationsweite Konfiguration für eine neue Vano-App.
     */
    private static function installationConfig(
        string $app,
        string $updateToken
    ): string {
        $developmentHost = (string)(
            Config::get('system', 'developmentHost') ?? ''
        );

        $controllerSuffixes = Config::get(
            'system',
            'controllerSuffixes'
        );

        if (!is_array($controllerSuffixes) || $controllerSuffixes === []) {
            $controllerSuffixes = [
                '.controller.php',
            ];
        }

        $suffixLines = '';

        foreach ($controllerSuffixes as $suffix) {
            if (!is_scalar($suffix)) {
                continue;
            }

            $suffixLines .=
                'controllerSuffixes[] = "'
                . self::iniValue((string)$suffix)
                . '"'
                . "\n";
        }

        if ($suffixLines === '') {
            $suffixLines =
                "controllerSuffixes[] = \".controller.php\"\n";
        }

        $phpErrorLevel = (int)(
            Config::get('logging', 'phpErrorLevel') ?? E_NOTICE
        );

        $serverLogLevel = (int)(
            Config::get('logging', 'serverLogLevel') ?? E_WARNING
        );

        $clientLogLevel = (int)(
            Config::get('logging', 'clientLogLevel') ?? E_ALL
        );

        return
            "; Vano Installation\n"
            . "; Diese Datei enthält ausschließlich Einstellungen dieser konkreten Installation.\n"
            . "; Framework- und App-Einstellungen gehören nicht hierher.\n\n"
            . "[system]\n"
            . 'defaultApp = "' . self::iniValue($app) . '"' . "\n"
            . 'developmentHost = "' . self::iniValue($developmentHost) . '"' . "\n"
            . $suffixLines
            . "\n[update]\n"
            . 'updateResource = "../' . self::iniValue(basename(ROOT)) . '"' . "\n"
            . 'updateToken = "' . self::iniValue($updateToken) . '"' . "\n"
            . "\n[logging]\n"
            . "phpErrorLevel = $phpErrorLevel\n"
            . "serverLogLevel = $serverLogLevel\n"
            . "clientLogLevel = $clientLogLevel\n";
    }

    /**
     * Maskiert einen Wert für die sichere Verwendung innerhalb eines doppelt quotierten INI-Werts.
     */
    private static function iniValue(string $value): string
    {
        return addcslashes(
            $value,
            "\\\""
        );
    }

    /**
     * Legt ein Verzeichnis rekursiv an und bricht bei einem Fehler kontrolliert ab.
     */
    private static function createDirectory(string $directory): void
    {
        if (
            is_dir($directory)
            || mkdir(
                $directory,
                0777,
                true
            )
        ) {
            return;
        }

        throw new RuntimeException(
            "Verzeichnis konnte nicht erstellt werden: $directory"
        );
    }

    /**
     * Schreibt eine Installationsdatei vollständig unter Dateisperre.
     */
    private static function writeFile(
        string $file,
        string $content
    ): void {
        if (
            file_put_contents(
                $file,
                $content,
                LOCK_EX
            ) !== false
        ) {
            return;
        }

        throw new RuntimeException(
            "Datei konnte nicht geschrieben werden: $file"
        );
    }

    /**
     * Entfernt nach einem fehlgeschlagenen Installationsversuch ausschließlich das neu angelegte Zielverzeichnis.
     */
    private static function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator(
                $directory,
                FilesystemIterator::SKIP_DOTS
            ),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $item) {
            if ($item->isDir()) {
                @rmdir($item->getPathname());
            } else {
                @unlink($item->getPathname());
            }
        }

        @rmdir($directory);
    }
}
