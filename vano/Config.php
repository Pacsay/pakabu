<?php

class Config
{
    private static array $data = [];
    private static bool $development = false;

    private const CACHE_TTL = 60;

    private const APP_PROTECTED_SECTIONS = [
        'system',
        'update',
        'coreAssets',
    ];

    private const DEFAULT_VIEW_SECTIONS = [
        'app',
        'core',
        'coreAssets',
        'fallback',
        'assets',
    ];

    private const ASSET_VALUE_KEYS = [
        'path',
        'logo',
        'favicon',
        'appleTouchIcon',
        'css',
        'js',
    ];

    /**
     * Lädt und kombiniert Framework-, Installations- und App-Konfiguration.
     */
    public static function load(string $file): void
    {
        $vanoFile = __DIR__ . '/vano.ini';

        // Installation immer frisch lesen:
        // Sie bestimmt Environment, Default-App und damit die Cache-Strategie.
        $installation = file_exists($file)
            ? self::parseFile($file)
            : [];

        self::$development = self::detectDevelopment($installation);

        $defaultApp = self::resolveDefaultApp($installation);
        $requestedApp = Backend::requestedApp();

        // Installationsspezifischer Cache-Key verhindert Kollisionen
        // zwischen mehreren Vano-Installationen im selben APCu.
        $cacheKey =
            'vano.config.' . md5(ROOT) . '.' .
            ($defaultApp !== '' ? $defaultApp : '__noapp__') . '.' .
            ($requestedApp ?? '__noapp__');

        $data = null;

        if (!self::$development && function_exists('apcu_fetch')) {
            $cached = apcu_fetch($cacheKey, $success);

            if ($success && is_array($cached)) {
                $data = $cached;
            }
        }

        if ($data === null) {
            self::$data = self::buildConfig(
                $vanoFile,
                $installation,
                $defaultApp,
                $requestedApp
            );

            if (
                !self::$development
                && function_exists('apcu_store')
            ) {
                apcu_store(
                    $cacheKey,
                    self::$data,
                    self::CACHE_TTL
                );
            }
        } else {
            self::$data = $data;
        }

        // Alle Apps einer Installation teilen dasselbe Session-Cookie und denselben Speicher.
        // Auch bei einem APCu-Treffer gilt ausschließlich die aktuelle Installationsfrist.
        self::$data['session']['lifetime'] = $installation['session']['lifetime'] ?? 0;

        self::assignViewValues();
    }

    /**
     * Erkennt Development nur bei passendem Host und lokalem Request.
     */
    private static function detectDevelopment(array $installation): bool
    {
        $developmentHost = strtolower(
            trim((string)($installation['system']['developmentHost'] ?? ''))
        );

        $serverName = strtolower(
            trim((string)($_SERVER['SERVER_NAME'] ?? ''))
        );

        $remoteAddress = $_SERVER['REMOTE_ADDR'] ?? '';

        $localRequest = in_array(
            $remoteAddress,
            ['127.0.0.1', '::1'],
            true
        );

        $hostMatches =
            $developmentHost !== ''
            && (
                str_starts_with($developmentHost, '.')
                    ? str_ends_with($serverName, $developmentHost)
                    : $serverName === $developmentHost
            );

        return $localRequest && $hostMatches;
    }

    /**
     * Liefert die konfigurierte Default-App oder einen leeren Wert bei ungültigem Namen.
     */
    private static function resolveDefaultApp(array $installation): string
    {
        $defaultApp = trim(
            (string)($installation['system']['defaultApp'] ?? ''),
            "/\\"
        );

        if (
            $defaultApp !== ''
            && !Backend::isValidAppName($defaultApp)
        ) {
            return '';
        }

        return $defaultApp;
    }

    /**
     * Baut die wirksame Konfiguration in ihrer festgelegten Merge-Reihenfolge auf.
     */
    private static function buildConfig(
        string $vanoFile,
        array $installation,
        string $defaultApp,
        ?string $requestedApp
    ): array {
        $base = self::parseFile($vanoFile);

        $requestedAppIni =
            $requestedApp !== null
            && $requestedApp !== $defaultApp
                ? self::loadAppConfig($requestedApp)
                : [];

        $requestedAppFallsBackToCore =
            $requestedApp !== null
            && $requestedApp !== $defaultApp
            && filter_var(
                $requestedAppIni['app']['fallbackToCore'] ?? false,
                FILTER_VALIDATE_BOOLEAN
            );

        $defaultAppIni = $requestedAppFallsBackToCore
            ? []
            : self::loadAppConfig($defaultApp);

        // fallbackToCore ist eine Eigenschaft der ausdrücklich
        // angeforderten App und darf nicht von der Default-App erben.
        if (
            $requestedApp !== null
            && $requestedApp !== $defaultApp
        ) {
            unset($defaultAppIni['app']['fallbackToCore']);
        }

        // Bei eigenem App-Assetpfad kein Core-Logo in den App-Pfad vererben.
        if (isset($defaultAppIni['assets']['path'])) {
            unset($base['assets']['logo']);
        }

        $data = array_replace_recursive(
            $base,
            $installation,
            $defaultAppIni,
            $requestedAppIni
        );

        // App-Assets gehören immer zur tatsächlich angeforderten App und
        // dürfen weder vollständig noch teilweise von der defaultApp erben.
        if (
            $requestedApp !== null
            && $requestedApp !== $defaultApp
        ) {
            if (array_key_exists('assets', $requestedAppIni)) {
                $data['assets'] = $requestedAppIni['assets'];
            } else {
                unset($data['assets']);
            }
        }

        return $data;
    }

    /**
     * Lädt eine vorhandene App-Konfiguration und entfernt für Apps geschützte Sections.
     */
    private static function loadAppConfig(string $app): array
    {
        if ($app === '') {
            return [];
        }

        $file =
            ROOT . DIRECTORY_SEPARATOR . 'apps' .
            DIRECTORY_SEPARATOR . $app .
            DIRECTORY_SEPARATOR . $app . '.ini';

        if (!file_exists($file)) {
            return [];
        }

        return self::sanitizeAppConfig(
            self::parseFile($file)
        );
    }

    /**
     * Entfernt Sections, die eine App nicht überschreiben darf.
     */
    private static function sanitizeAppConfig(array $config): array
    {
        foreach (self::APP_PROTECTED_SECTIONS as $section) {
            unset($config[$section]);
        }

        return $config;
    }

    /**
     * Stellt die freigegebenen Config-Sections als vorhersehbare View-Platzhalter bereit.
     *
     * Regel:
     * [section] key = value  ->  {{sectionKey}}
     *
     * Apps können zusätzliche Sections über [app] viewSections[] freigeben.
     */
    private static function assignViewValues(): void
    {
        $sections = self::DEFAULT_VIEW_SECTIONS;

        $additionalSections =
            self::$data['app']['viewSections']
            ?? [];

        if (is_scalar($additionalSections)) {
            $additionalSections = [
                (string)$additionalSections,
            ];
        }

        if (is_array($additionalSections)) {
            foreach ($additionalSections as $section) {
                if (!is_scalar($section)) {
                    continue;
                }

                $section = trim((string)$section);

                if (
                    $section !== ''
                    && !in_array($section, $sections, true)
                ) {
                    $sections[] = $section;
                }
            }
        }

        foreach ($sections as $section) {
            self::assignViewSection($section);
        }

        self::assignAssetLists();
    }

    /**
     * Stellt alle skalaren Werte einer Config-Section nach einer einzigen Naming-Regel bereit.
     */
    private static function assignViewSection(string $section): void
    {
        $values = self::$data[$section] ?? null;

        if (!is_array($values)) {
            return;
        }

        foreach ($values as $key => $value) {
            if (!is_scalar($value)) {
                continue;
            }

            $key = (string)$key;
            $viewValue = $value;

            // Asset-Sections behalten dieselbe Naming-Regel.
            // Nur ihre Dateiwert-Auflösung ist fachlich speziell.
            if (
                $section === 'coreAssets'
                || (
                    $section === 'assets'
                    && in_array($key, self::ASSET_VALUE_KEYS, true)
                )
            ) {
                $path = isset($values['path']) && is_scalar($values['path'])
                    ? rtrim(
                        trim((string)$values['path']),
                        '/'
                    )
                    : '';

                if ($key === 'path') {
                    $viewValue =
                        self::rootRelativeAssetPath(
                            (string)$value
                        );
                } else {
                    $file = trim((string)$value);

                    if ($file === '') {
                        continue;
                    }

                    if (
                        preg_match(
                            '~^(?:https?:)?//~i',
                            $file
                        ) === 1
                    ) {
                        $viewValue = $file;
                    } else {
                        $viewValue =
                            self::rootRelativeAssetPath(
                                $path !== ''
                                    ? $path . '/' . ltrim($file, '/')
                                    : $file
                            );
                    }
                }
            }

            View::assign(
                $section . ucfirst($key),
                $viewValue
            );
        }
    }

    /**
     * Stellt globale CSS- und Javascript-Dateien der aktiven App bereit.
     *
     * Ein einzelner Wert bleibt kompatibel zum bisherigen path-Modell:
     * css = "app.css" -> /<assets.path>/app.css
     *
     * Listen enthalten dagegen vollständige öffentliche Pfade:
     * css[] = "/assets/library/library.css"
     * css[] = "/assets/app/app.css"
     */
    private static function assignAssetLists(): void
    {
        $assets = self::$data['assets'] ?? null;

        if (!is_array($assets)) {
            View::set('assetStylesheets', []);
            View::set('assetScripts', []);

            return;
        }

        View::set(
            'assetStylesheets',
            self::resolveAssetList(
                $assets,
                'css'
            )
        );

        View::set(
            'assetScripts',
            self::resolveAssetList(
                $assets,
                'js'
            )
        );
    }

    /**
     * Löst einen einzelnen kompatiblen Assetwert oder eine geordnete Assetliste auf.
     */
    private static function resolveAssetList(
        array $assets,
        string $key
    ): array {
        $value = $assets[$key] ?? null;

        if ($value === null) {
            return [];
        }

        // Bisheriges Modell:
        // path = "assets/app"
        // css  = "app.css"
        if (!is_array($value)) {
            if (!is_scalar($value)) {
                return [];
            }

            $file = trim(
                (string)$value
            );

            if ($file === '') {
                return [];
            }

            $path = isset($assets['path']) && is_scalar($assets['path'])
                ? rtrim(
                    trim((string)$assets['path']),
                    '/'
                )
                : '';

            if ($path === '') {
                return [
                    self::rootRelativeAssetPath(
                        $file
                    ),
                ];
            }

            return [
                self::rootRelativeAssetPath(
                    $path . '/' . ltrim($file, '/')
                ),
            ];
        }

        // Neues Listenmodell:
        // Die Reihenfolge in der INI bleibt erhalten.
        $resolved = [];

        foreach ($value as $asset) {
            if (!is_scalar($asset)) {
                continue;
            }

            $asset = trim(
                (string)$asset
            );

            if ($asset === '') {
                continue;
            }

            // Externe URLs unverändert lassen.
            if (
                preg_match(
                    '~^(?:https?:)?//~i',
                    $asset
                ) === 1
            ) {
                $resolvedAsset = $asset;
            } else {
                $resolvedAsset =
                    self::rootRelativeAssetPath(
                        $asset
                    );
            }

            if (!in_array($resolvedAsset, $resolved, true)) {
                $resolved[] = $resolvedAsset;
            }
        }

        return $resolved;
    }

    /**
     * Macht einen lokalen öffentlichen Assetpfad unabhängig von der Request-Tiefe.
     */
    private static function rootRelativeAssetPath(string $path): string
    {
        $path = trim($path);

        if ($path === '') {
            return '';
        }

        return '/' . ltrim(
            $path,
            '/'
        );
    }

    /**
     * Liest eine INI-Datei als nach Sections gegliedertes Array.
     */
    private static function parseFile(string $file): array
    {
        if (!file_exists($file)) {
            throw new Exception(
                'Config-Datei fehlt: ' . $file
            );
        }

        return parse_ini_file($file, true);
    }

    /**
     * Liefert eine Config-Section oder einen einzelnen Wert daraus.
     */
    public static function get(string $section, ?string $key = null)
    {
        return $key === null
            ? self::$data[$section] ?? null
            : self::$data[$section][$key] ?? null;
    }

    /**
     * Gibt zurück, ob der aktuelle Request als Development erkannt wurde.
     */
    public static function isDevelopment(): bool
    {
        return self::$development;
    }
}
