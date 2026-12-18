<?php

class Backend
{
    private static ?string $requestedApp = null;
    private static array $rawSegments = [];
    private static array $routeSegments = [];

    /**
     * Gibt zurück, ob für den aktuellen Request eine wirksame App vorhanden ist.
     */
    public static function hasApp(): bool
    {
        return self::app() !== null;
    }

    /**
     * Liefert die ausdrücklich über die URL angeforderte App.
     */
    public static function requestedApp(): ?string
    {
        return self::$requestedApp;
    }

    /**
     * Liefert die installationsweit konfigurierte Default-App.
     */
    public static function defaultApp(): ?string
    {
        // Kein Autoload: Die Methode muss auch während des Bootstraps
        // funktionieren, bevor Config vollständig verfügbar ist.
        if (!class_exists('Config', false)) {
            return null;
        }

        $app = trim(
            (string)(Config::get('system', 'defaultApp') ?? ''),
            "/\\"
        );

        return $app !== '' && self::isValidAppName($app)
            ? $app
            : null;
    }

    /**
     * Prüft, ob ein App-Name ausschließlich erlaubte Zeichen enthält.
     */
    public static function isValidAppName(string $app): bool
    {
        return preg_match('/^[a-zA-Z0-9_-]+$/', $app) === 1;
    }

    /**
     * Liefert die wirksame App aus Requested-App oder Default-App.
     */
    public static function app(): ?string
    {
        return self::requestedApp() ?? self::defaultApp();
    }

    /**
     * Liefert einen internen Pfad im aktuellen URL-App-Kontext.
     *
     * Wurde eine App ausdrücklich über die URL aufgerufen, wird ihr
     * Name vorangestellt. Bei einer Default-App bleibt der Pfad kurz.
     */
    public static function path(string $path = '/'): string
    {
        $path = '/' . trim($path, '/');

        $requestedApp = self::requestedApp();

        if ($requestedApp === null) {
            return $path;
        }

        return '/' . $requestedApp
            . ($path === '/' ? '' : $path);
    }

    /**
     * Liefert die ursprünglichen URL-Segmente vor der App-Erkennung.
     */
    public static function rawSegments(): array
    {
        return self::$rawSegments;
    }

    /**
     * Liefert die für das Routing verbleibenden URL-Segmente.
     */
    public static function routeSegments(): array
    {
        return self::$routeSegments;
    }

    /**
     * Ermittelt Requested-App und Route aus dem aktuellen Request-Pfad.
     */
    private static function buildRequestContext(): void
    {
        $path = $_GET['path'] ?? '';
        $path = trim($path, '/');

        $segments = $path === ''
            ? []
            : explode('/', $path);

        self::$rawSegments = $segments;

        $requestedApp = null;

        if (!empty($segments)) {
            $candidate = strtolower($segments[0] ?? '');

            if ($candidate !== '' && self::isValidAppName($candidate)) {
                $candidateDir =
                    ROOT . DIRECTORY_SEPARATOR .
                    'apps' . DIRECTORY_SEPARATOR .
                    $candidate;

                if (is_dir($candidateDir)) {
                    $requestedApp = $candidate;
                    array_shift($segments);
                }
            }
        }

        self::$requestedApp = $requestedApp;
        self::$routeSegments = array_values($segments);
    }

    /**
     * Liefert die Basispfade in der Reihenfolge ihrer Fallback-Priorität.
     */
    public static function basePaths(): array
    {
        $paths = [];

        $requestedApp = self::requestedApp();

        if ($requestedApp !== null) {
            $paths[] = 'apps/' . $requestedApp;
        }

        $defaultApp = self::defaultApp();

        $fallbackToCore =
            $requestedApp !== null
            && class_exists('Config', false)
            && filter_var(
                Config::get('app', 'fallbackToCore') ?? false,
                FILTER_VALIDATE_BOOLEAN
            );

        if (
            $defaultApp !== null
            && $defaultApp !== $requestedApp
            && !$fallbackToCore
        ) {
            $paths[] = 'apps/' . $defaultApp;
        }

        $paths[] = 'apps';
        $paths[] = 'ui';
        $paths[] = 'vano/fallback';
        $paths[] = 'vano';

        return $paths;
    }

    /**
     * Liefert für Service-Klassen den verbindlichen Service-Dateipfad.
     *
     * Beispiele:
     * ManualService   -> manual.service.php
     * UserAuthService -> userauth.service.php
     */
    private static function servicePathForClass(string $classRel): ?string
    {
        $separator = DIRECTORY_SEPARATOR;
        $position = strrpos($classRel, $separator);

        $directory = $position === false
            ? ''
            : substr($classRel, 0, $position + 1);

        $className = $position === false
            ? $classRel
            : substr($classRel, $position + 1);

        $suffix = 'Service';

        if (
            !str_ends_with($className, $suffix)
            || strlen($className) <= strlen($suffix)
        ) {
            return null;
        }

        $serviceName = substr(
            $className,
            0,
            -strlen($suffix)
        );

        return $directory
            . strtolower($serviceName)
            . '.service.php';
    }

    /**
     * Registriert den einfachen Vano-Autoloader für Core- und App-Klassen.
     */
    private static function registerAutoloader(): void
    {
        spl_autoload_register(function (string $class): void {
            $classRel = str_replace(
                '\\',
                DIRECTORY_SEPARATOR,
                $class
            );

            $servicePath = self::servicePathForClass(
                $classRel
            );

            if ($servicePath !== null) {
                $classPaths = [
                    $servicePath,
                ];
            } else {
                $classPaths = [
                    $classRel . '.controller.php',
                    $classRel . '.php',
                    'views' . DIRECTORY_SEPARATOR . $classRel . '.php',
                    'ui' . DIRECTORY_SEPARATOR . $classRel . '.php',
                    'lib' . DIRECTORY_SEPARATOR . $classRel . '.php',
                ];
            }

            foreach (self::basePaths() as $basePath) {
                $location =
                    ROOT . DIRECTORY_SEPARATOR .
                    $basePath . DIRECTORY_SEPARATOR;

                foreach ($classPaths as $path) {
                    $file = $location . $path;

                    if (!is_file($file)) {
                        continue;
                    }

                    require_once $file;

                    if (
                        $servicePath !== null
                        && !class_exists($class, false)
                    ) {
                        throw new RuntimeException(
                            sprintf(
                                'Service-Datei "%s" definiert die erwartete Klasse "%s" nicht.',
                                $path,
                                $class
                            )
                        );
                    }

                    return;
                }
            }

            // Eine nicht gefundene Klasse ist hier bewusst kein Fehler.
            // class_exists() darf den Autoloader auch nur probeweise aufrufen.
        });
    }

    /**
     * Initialisiert Vano und bereitet Request, Config, Session und Logging vor.
     */
    public static function initialize($configFile): void
    {
        define('ROOT', dirname(__DIR__));

        self::registerAutoloader();
        self::buildRequestContext();

        Config::load($configFile);

        $developmentOnly = filter_var(
            Config::get('app', 'developmentOnly') ?? false,
            FILTER_VALIDATE_BOOLEAN
        );

        if ($developmentOnly && !Config::isDevelopment()) {
            ErrorHandler::notFound(
                'Development-only App wurde außerhalb der Entwicklungsumgebung aufgerufen.'
            );
        }

        $sessionAutoStart = filter_var(
            Config::get('session', 'autoStart') ?? true,
            FILTER_VALIDATE_BOOLEAN,
            FILTER_NULL_ON_FAILURE
        );

        if ($sessionAutoStart !== false) {
            Session::boot();
        }

        Log::setReporting(
            Config::get('logging', 'phpErrorLevel'),
            Config::get('logging', 'serverLogLevel'),
            Config::get('logging', 'clientLogLevel')
        );

        Log::info('Backend:initializing - successful...');
    }
}