<?php

class View
{
    private const INCLUDE_PATTERN =
        '~\{%\s*include\s+[\'"]([^\'"]+)[\'"]\s*%\}~';

    public static array $views = [];
    public static array $values = [];
    public static array $data = [];

    /**
     * Lädt mehrere Views anhand von Name und Dateipfad.
     */
    public static function loadMultiple(array $views): void
    {
        foreach ($views as $name => $filePath) {
            self::load($name, $filePath);
        }
    }

    /**
     * Liefert einen zugewiesenen Platzhalterwert oder den angegebenen Fallback.
     */
    public static function value(string $key, $fallback = null)
    {
        $placeholder = '{{' . $key . '}}';

        return array_key_exists($placeholder, self::$values)
            ? self::$values[$placeholder]
            : $fallback;
    }

    /**
     * Hinterlegt fertigen View-Inhalt unter einem Namen.
     */
    public static function add(string $name, string $content): void
    {
        self::$views[$name] = $content;
    }

    /**
     * Weist einem Platzhalter einen skalaren Wert zu.
     *
     * Werte werden bewusst nicht automatisch als HTML escaped.
     */
    public static function assign(string $key, mixed $value): void
    {
        if (is_array($value) || is_object($value)) {
            throw new InvalidArgumentException(
                "View::assign('$key'): only scalar values allowed. " .
                'Use View::set() for arrays/objects.'
            );
        }

        self::$values['{{' . $key . '}}'] = (string)$value;
    }

    /**
     * Weist mehrere Platzhalterwerte auf einmal zu.
     */
    public static function assignMultiple(array $values): void
    {
        foreach ($values as $key => $value) {
            self::assign($key, $value);
        }
    }

    /**
     * Hinterlegt einen beliebigen Wert als View-Datum.
     */
    public static function set(string $key, mixed $value): void
    {
        self::$data[$key] = $value;
    }

    /**
     * Liefert ein View-Datum oder den angegebenen Fallback.
     */
    public static function get(string $key, mixed $fallback = null): mixed
    {
        return array_key_exists($key, self::$data)
            ? self::$data[$key]
            : $fallback;
    }

    /**
     * Führt eine PHP-View aus und liefert deren erzeugte Ausgabe zurück.
     */
    private static function executePhpTemplate(string $filePath): string
    {
        ob_start();

        $data = self::$data;
        extract(self::$data, EXTR_SKIP);

        include $filePath;

        return ob_get_clean();
    }

    /**
     * Lädt eine View und gibt sie anschließend direkt aus.
     */
    public static function deploy(string $name): void
    {
        self::load($name);
        self::render($name);
    }

    /**
     * Rendert eine bereits geladene View inklusive verschachtelter Includes und Platzhalter.
     */
    public static function render(string $name): void
    {
        echo self::renderToString($name);
    }

    /**
     * Rendert eine bereits geladene View und liefert die erzeugte Ausgabe zurück.
     */
    public static function renderToString(string $name): string
    {
        if (!isset(self::$views[$name])) {
            throw new Exception(
                "Template '$name' nicht geladen."
            );
        }

        $output = self::resolveIncludes($name);

        return str_replace(
            array_keys(self::$values),
            array_values(self::$values),
            $output
        );
    }

    /**
     * Löst View-Includes rekursiv auf und verhindert zirkuläre Abhängigkeiten.
     */
    private static function resolveIncludes(
        string $name,
        array $stack = []
    ): string {
        if (in_array($name, $stack, true)) {
            throw new Exception(
                'Zirkuläres View-Include erkannt: ' .
                implode(' -> ', [...$stack, $name])
            );
        }

        if (!isset(self::$views[$name])) {
            throw new Exception(
                "Template '$name' nicht geladen."
            );
        }

        $stack[] = $name;

        return preg_replace_callback(
            self::INCLUDE_PATTERN,
            function ($matches) use ($stack) {
                $includedView = $matches[1];

                if (!isset(self::$views[$includedView])) {
                    self::loadRecursive(
                        $includedView,
                        null,
                        $stack
                    );
                }

                return self::resolveIncludes(
                    $includedView,
                    $stack
                );
            },
            self::$views[$name]
        );
    }

    /**
     * Sucht und lädt eine View samt ihrer Teilviews entlang der Vano-Fallback-Pfade.
     */
    public static function load(string $name, ?string $fileName = null): void
    {
        self::loadRecursive(
            $name,
            $fileName,
            [],
            true
        );
    }

    /**
     * Lädt gezielt eine Page aus einem views-Verzeichnis.
     */
    public static function loadPage(string $name): void
    {
        self::loadTyped(
            $name,
            'views'
        );
    }

    /**
     * Lädt gezielt ein Layout aus einem layouts-Verzeichnis.
     */
    public static function loadLayout(string $name): void
    {
        self::loadTyped(
            $name,
            'layouts'
        );
    }

    /**
     * Lädt gezielt ein UI-Element aus einem ui-Verzeichnis.
     */
    public static function loadUi(string $name): void
    {
        self::loadTyped(
            $name,
            'ui'
        );
    }

    /**
     * Lädt und rendert gezielt eine Page.
     */
    public static function renderPageToString(string $name): string
    {
        return self::renderTypedToString(
            $name,
            'views'
        );
    }

    /**
     * Lädt und rendert gezielt ein Layout mit layout-lokalen Daten.
     */
    public static function renderLayoutToString(
        string $name,
        array $data = []
    ): string {
        return self::renderTypedToString(
            $name,
            'layouts',
            [
                'layout' => $data,
            ]
        );
    }

    /**
     * Rendert ein wiederverwendbares UI-Element mit lokalen Daten.
     */
    public static function ui(
        string $name,
        array $data = []
    ): string {
        return self::renderTypedToString(
            $name,
            'ui',
            [
                'ui' => $data,
            ]
        );
    }

    /**
     * Lädt und rendert einen semantischen View-Typ mit lokal begrenzten Daten.
     */
    private static function renderTypedToString(
        string $name,
        string $directory,
        array $data = []
    ): string {
        $previousData = self::$data;

        self::$data = array_replace(
            self::$data,
            $data
        );

        try {
            self::loadTyped(
                $name,
                $directory
            );

            return self::renderToString(
                self::typedKey(
                    $name,
                    $directory
                )
            );
        } finally {
            self::$data = $previousData;
        }
    }

    /**
     * Lädt eine View gezielt aus einem festgelegten semantischen Verzeichnis.
     */
    private static function loadTyped(
        string $name,
        string $directory
    ): void {
        [$type, $suffix] = match ($directory) {
            'views'   => ['Page', 'view'],
            'layouts' => ['Layout', 'layout'],
            'ui'      => ['UI-Element', 'ui'],
            default   => ['View', 'view'],
        };

        self::loadRecursive(
            $name,
            null,
            [],
            true,
            [
                $directory . DIRECTORY_SEPARATOR . $name . '.' . $suffix . '.php',
                $directory . DIRECTORY_SEPARATOR . $name . '.' . $suffix . '.html',
            ],
            $type,
            self::typedKey($name, $directory)
        );
    }

    /**
     * Erzeugt einen internen eindeutigen Namen für semantisch typisierte Views.
     */
    private static function typedKey(
        string $name,
        string $directory
    ): string {
        return $directory . ':' . $name;
    }

    /**
     * Lädt eine View samt ihrer Includes rekursiv und erkennt Kreise vor dem Speichern.
     */
    private static function loadRecursive(
        string $name,
        ?string $fileName,
        array $stack,
        bool $reload = false,
        ?array $fileVariants = null,
        ?string $viewType = null,
        ?string $storageName = null
    ): void {
        $viewName = $storageName ?? $name;

        if (in_array($viewName, $stack, true)) {
            throw new Exception(
                'Zirkuläres View-Include erkannt: ' .
                implode(' -> ', [...$stack, $viewName])
            );
        }

        if (!$reload && isset(self::$views[$viewName])) {
            return;
        }

        $stack[] = $viewName;

        $content = self::loadContent(
            $name,
            $fileName,
            $fileVariants,
            $viewType
        );

        preg_match_all(
            self::INCLUDE_PATTERN,
            $content,
            $matches
        );

        foreach ($matches[1] as $includedView) {
            self::loadRecursive(
                $includedView,
                null,
                $stack
            );
        }

        // Erst speichern, wenn sämtliche Includes erfolgreich geprüft wurden.
        self::$views[$viewName] = $content;
    }

    /**
     * Sucht eine View-Datei und liefert ihren geladenen Inhalt.
     */
    private static function loadContent(
        string $name,
        ?string $fileName = null,
        ?array $fileVariants = null,
        ?string $viewType = null
    ): string {
        $variants = $fileName !== null
            ? [$fileName]
            : (
                $fileVariants
                ?? [
                    'ui' . DIRECTORY_SEPARATOR . $name . '.view.php',
                    'ui' . DIRECTORY_SEPARATOR . $name . '.view.html',
                    'views' . DIRECTORY_SEPARATOR . $name . '.view.php',
                    'views' . DIRECTORY_SEPARATOR . $name . '.view.html',
                    $name . '.view.php',
                    $name . '.view.html',
                ]
            );

        foreach (Backend::basePaths() as $basePath) {
            foreach ($variants as $file) {
                $fullPath =
                    ROOT . DIRECTORY_SEPARATOR .
                    $basePath . DIRECTORY_SEPARATOR .
                    $file;

                if (file_exists($fullPath)) {
                    return str_ends_with($file, '.php')
                        ? self::executePhpTemplate($fullPath)
                        : file_get_contents($fullPath);
                }
            }
        }

        if ($viewType !== null) {
            throw new Exception(
                "$viewType '$name' konnte nicht gefunden werden. Erwartet: "
                . implode(' oder ', $variants)
                . '.'
            );
        }

        throw new Exception(
            $fileName !== null
                ? "View '$name' bzw. Datei '$fileName' konnte nicht gefunden werden."
                : "View '$name' konnte nicht gefunden werden."
        );
    }

}
