<?php

final class Navigation
{
    /**
     * Liefert die Core-Navigation ergänzt um Menüpunkte der aktiven App.
     */
    public static function items(): array
    {
        $items = self::load(
            ROOT . DIRECTORY_SEPARATOR .
            'vano' . DIRECTORY_SEPARATOR .
            'fallback' . DIRECTORY_SEPARATOR .
            'navigation.items.php'
        );

        $app = Backend::app();

        if ($app !== null) {
            $appItems = self::load(
                ROOT . DIRECTORY_SEPARATOR .
                'apps' . DIRECTORY_SEPARATOR .
                $app . DIRECTORY_SEPARATOR .
                'navigation.items.php'
            );

            // App-Menü direkt nach Home, vor den übrigen Core-Einträgen.
            array_splice($items, 1, 0, $appItems);
        }

        if (Config::isDevelopment()) {
            $devItems = self::load(
                ROOT . DIRECTORY_SEPARATOR .
                'vano' . DIRECTORY_SEPARATOR .
                'dev-navigation.items.php'
            );

            $items = array_merge(
                $items,
                $devItems
            );
        }

        return self::prepare(
            $items,
            self::currentPath()
        );
    }

    /**
     * Lädt eine Navigationsdatei, sofern sie vorhanden ist.
     */
    private static function load(string $file): array
    {
        if (!is_file($file)) {
            return [];
        }

        $items = require $file;

        return is_array($items)
            ? $items
            : [];
    }

    /**
     * Ergänzt rekursiv den aktiven und geöffneten Zustand.
     */
    private static function prepare(
        array $items,
        string $currentPath
    ): array {
        foreach ($items as &$item) {
            $children = $item['children'] ?? [];

            if ($children !== []) {
                $children = self::prepare(
                    $children,
                    $currentPath
                );

                $item['children'] = $children;
            }

            if (
                isset($item['href'])
                && str_starts_with($item['href'], '/')
            ) {
                if (($item['root'] ?? false) !== true) {
                    $item['href'] = Backend::path(
                        $item['href']
                    );
                }

                $item['active'] =
                    self::normalizePath($item['href']) === $currentPath;
            }

            $item['open'] = false;

            foreach ($children as $child) {
                if (
                    ($child['active'] ?? false)
                    || ($child['open'] ?? false)
                ) {
                    $item['open'] = true;
                    break;
                }
            }
        }

        unset($item);

        return $items;
    }

    /**
     * Liefert den aktuellen Request-Pfad ohne Query-String.
     */
    private static function currentPath(): string
    {
        return self::normalizePath(
            Request::uri()
        );
    }

    /**
     * Vereinheitlicht Pfade für einen stabilen Vergleich.
     */
    private static function normalizePath(string $uri): string
    {
        $path = parse_url(
            $uri,
            PHP_URL_PATH
        );

        if (!is_string($path) || $path === '') {
            return '/';
        }

        return '/' . trim($path, '/');
    }
}