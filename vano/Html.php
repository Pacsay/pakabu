<?php

class Html
{
    private static ?string $title = null;

    private static array $stylesheets = [];
    private static array $scripts = [];
    private static array $javascript = [];

    /**
     * Erstellt eine vollständige HTML-Seite mit einem auswählbaren Layout.
     */
    public static function page(
        string $view,
        int $status = 200,
        string $layout = 'default'
    ): Response {
        // Page und Layout zuerst rendern, damit beide bereits vor dem
        // technischen Header CSS oder Javascript registrieren können.
        $content = View::renderPageToString($view);

        $content = View::renderLayoutToString(
            $layout,
            [
                'content' => $content,
            ]
        );

        $body =
            self::beforeContent()
            . $content
            . self::afterContent();

        return new Response(
            $body,
            $status,
            [
                'Content-Type' => 'text/html; charset=utf-8',
            ]
        );
    }

    /**
     * Erstellt den technischen Dokumentanfang über die passende Header-View.
     */
    public static function beforeContent(): string
    {
        $data = self::viewData();

        View::set('html', $data);

        // Auch einfache HTML-Overrides erhalten den Titel bereits escaped.
        View::assign(
            'HtmlTitle',
            self::escape($data['title'])
        );

        View::load('html.header');

        return View::renderToString('html.header');
    }

    /**
     * Erstellt den technischen Dokumentabschluss über die passende Footer-View.
     */
    public static function afterContent(): string
    {
        // Neu aufbauen, damit auch während der Content-Erzeugung
        // registriertes Javascript noch im Footer berücksichtigt wird.
        View::set(
            'html',
            self::viewData()
        );

        View::load('html.footer');

        return View::renderToString('html.footer');
    }

    /**
     * Setzt den Seitentitel für das aktuelle HTML-Dokument.
     */
    public static function title(string $title): void
    {
        self::$title = $title;
    }

    /**
     * Registriert ein Stylesheet einmalig für das aktuelle HTML-Dokument.
     */
    public static function css(string $path): void
    {
        $path = trim($path);

        if ($path === '') {
            throw new InvalidArgumentException(
                'Html::css(): Der Pfad darf nicht leer sein.'
            );
        }

        if (!in_array($path, self::$stylesheets, true)) {
            self::$stylesheets[] = $path;
        }
    }

    /**
     * Registriert eine Javascript-Datei einmalig für das aktuelle HTML-Dokument.
     */
    public static function script(string $path): void
    {
        $path = trim($path);

        if ($path === '') {
            throw new InvalidArgumentException(
                'Html::script(): Der Pfad darf nicht leer sein.'
            );
        }

        if (!in_array($path, self::$scripts, true)) {
            self::$scripts[] = $path;
        }
    }

    /**
     * Registriert Inline-Javascript einmalig für die Ausgabe am Dokumentende.
     *
     * Die Methode erwartet vertrauenswürdigen Entwicklercode und keine
     * ungeprüften Benutzereingaben.
     */
    public static function javascript(string $code): void
    {
        if (
            trim($code) !== ''
            && !in_array($code, self::$javascript, true)
        ) {
            self::$javascript[] = $code;
        }
    }

    /**
     * Escaped einen Wert sicher für die Ausgabe im HTML-Kontext.
     */
    public static function escape(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (
            !is_scalar($value)
            && !$value instanceof Stringable
        ) {
            throw new InvalidArgumentException(
                'Html::escape(): Nur skalare oder Stringable-Werte sind erlaubt.'
            );
        }

        return htmlspecialchars(
            (string)$value,
            ENT_QUOTES | ENT_SUBSTITUTE,
            'UTF-8'
        );
    }

    /**
     * Prüft, ob ein Asset innerhalb des Vano-Core-Assetpfads liegt.
     */
    private static function isCoreAsset(string $path): bool
    {
        if (
            preg_match(
                '~^(?:https?:)?//~i',
                $path
            ) === 1
        ) {
            return false;
        }

        $corePath = trim(
            (string)View::value(
                'coreAssetsPath',
                ''
            )
        );

        if ($corePath === '') {
            return false;
        }

        $corePath = '/' . trim(
            $corePath,
            '/'
        );

        $path = '/' . ltrim(
            trim($path),
            '/'
        );

        return str_starts_with(
            $path,
            $corePath . '/'
        );
    }

    /**
     * Baut die technischen Daten für Header und Footer auf.
     */
    private static function viewData(): array
    {
        $title =
            self::$title
            ?? View::value(
                'appName',
                View::value('coreName', 'Vano')
            );

        $includeCoreCss = filter_var(
            Config::get('assets', 'includeCoreCss') ?? true,
            FILTER_VALIDATE_BOOLEAN,
            FILTER_NULL_ON_FAILURE
        );

        $coreStylesheets = [];
        $additionalStylesheets = [];

        foreach (self::$stylesheets as $stylesheet) {
            if (self::isCoreAsset($stylesheet)) {
                $coreStylesheets[] = $stylesheet;
            } else {
                $additionalStylesheets[] = $stylesheet;
            }
        }

        $stylesheets = [];

        foreach (
            [
                // Globale Vano-Basis.
                $includeCoreCss !== false
                    ? View::value('coreAssetsCss')
                    : null,

                // Von verwendeten Vano-Bausteinen registrierte Stylesheets.
                ...$coreStylesheets,

                // Globale App-Stylesheets aus [assets] css / css[].
                ...View::get(
                    'assetStylesheets',
                    []
                ),

                // Von App/Page/Layout/UI registrierte Stylesheets.
                ...$additionalStylesheets,
            ] as $stylesheet
        ) {
            if (
                is_string($stylesheet)
                && $stylesheet !== ''
                && !in_array($stylesheet, $stylesheets, true)
            ) {
                $stylesheets[] = $stylesheet;
            }
        }

        $scripts = [];

        foreach (
            [
                // Globale App-Scripts aus [assets] js[].
                ...View::get(
                    'assetScripts',
                    []
                ),

                // Später von Page/Layout/UI registrierte Scripts.
                ...self::$scripts,
            ] as $script
        ) {
            if (
                is_string($script)
                && $script !== ''
                && !in_array($script, $scripts, true)
            ) {
                $scripts[] = $script;
            }
        }

        return [
            'title'          => $title,
            'appName'        => View::value(
                'appName',
                View::value('coreName', 'Vano')
            ),
            'favicon'        => View::value(
                'assetsFavicon',
                View::value('coreAssetsFavicon', '')
            ),
            'appleTouchIcon' => View::value(
                'assetsAppleTouchIcon',
                View::value('coreAssetsAppleTouchIcon', '')
            ),
            'stylesheets'    => $stylesheets,
            'scripts'        => $scripts,
            'javascript'     => self::$javascript,
        ];
    }
}