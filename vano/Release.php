<?php

final class Release
{
    private const CORE_BLACKLIST = 'vano/release-blacklist.ini';

    private const PROTECTED_INSTALLATION = 'config/installation.ini';

    /**
     * Erstellt ein bereinigtes Prod-Abbild der aktuellen Entwicklungsinstallation.
     * Bestehende produktive Konfiguration wird erhalten und niemals aus Development überschrieben.
     *
     * @return array{target: string, copied: int, excluded: array, configWarnings: array, configComparison: array}
     */
    public static function build(
        string $sourceRoot,
        string $prodBaseRoot
    ): array {
        $sourceRoot = realpath($sourceRoot);

        if ($sourceRoot === false || !is_dir($sourceRoot)) {
            throw new RuntimeException(
                'Release: Quellverzeichnis konnte nicht aufgelöst werden.'
            );
        }

        $releaseName = basename($sourceRoot);

        if (
            $releaseName === ''
            || preg_match('/^[a-zA-Z0-9._-]+$/', $releaseName) !== 1
        ) {
            throw new RuntimeException(
                'Release: Ungültiger Name des Quellverzeichnisses.'
            );
        }

        self::createDirectory($prodBaseRoot);
        $prodBaseRoot = realpath($prodBaseRoot);

        if ($prodBaseRoot === false || !is_dir($prodBaseRoot)) {
            throw new RuntimeException(
                'Release: Prod-Verzeichnis konnte nicht aufgelöst werden.'
            );
        }

        if (self::isInsideRoot($sourceRoot, $prodBaseRoot)) {
            throw new RuntimeException(
                'Release: vano-prod darf nicht innerhalb der Quellinstallation liegen.'
            );
        }

        $targetRoot = $prodBaseRoot
            . DIRECTORY_SEPARATOR
            . $releaseName;

        $buildRoot = $prodBaseRoot
            . DIRECTORY_SEPARATOR
            . '.' . $releaseName . '-build-'
            . bin2hex(random_bytes(6));

        $backupRoot = $prodBaseRoot
            . DIRECTORY_SEPARATOR
            . '.' . $releaseName . '-backup';

        $protectedPaths = self::protectedPaths($sourceRoot);
        $blacklist = self::blacklistPaths($sourceRoot, $protectedPaths);
        $excluded = [];
        $copied = 0;

        try {
            self::createDirectory($buildRoot);

            [$copied, $excluded] = self::copySource(
                $sourceRoot,
                $buildRoot,
                $blacklist,
                $protectedPaths
            );

            self::restoreProtectedConfig(
                $targetRoot,
                $buildRoot,
                $protectedPaths
            );

            [$configWarnings, $configComparison] = self::compareConfig(
                $sourceRoot,
                $buildRoot,
                $protectedPaths
            );

            self::swapBuild(
                $buildRoot,
                $targetRoot,
                $backupRoot
            );

            sort($excluded, SORT_STRING);

            return [
                'target'           => $targetRoot,
                'copied'           => $copied,
                'excluded'         => $excluded,
                'configWarnings'   => $configWarnings,
                'configComparison' => $configComparison,
            ];
        } catch (Throwable $e) {
            self::removeDirectory($buildRoot);

            throw $e;
        }
    }

    /**
     * Ermittelt die feste Core-Blacklist plus eine optionale app-spezifische Ergänzung.
     */
    private static function blacklistPaths(
        string $sourceRoot,
        array $protectedPaths
    ): array {
        $files = [
            self::CORE_BLACKLIST,
        ];

        $appBlacklist = self::appBlacklistFile($sourceRoot);

        if ($appBlacklist !== null) {
            $files[] = $appBlacklist;
        }

        $paths = [];

        foreach ($files as $relativeFile) {
            $absoluteFile = self::absolutePath(
                $sourceRoot,
                $relativeFile
            );

            if (!is_file($absoluteFile)) {
                continue;
            }

            $ini = parse_ini_file(
                $absoluteFile,
                true,
                INI_SCANNER_RAW
            );

            if (!is_array($ini)) {
                throw new RuntimeException(
                    "Release: Blacklist konnte nicht gelesen werden: $relativeFile"
                );
            }

            $entries = $ini['blacklist']['paths'] ?? [];

            if (is_string($entries)) {
                $entries = [$entries];
            }

            if (!is_array($entries)) {
                throw new RuntimeException(
                    "Release: Ungültige Blacklist in $relativeFile."
                );
            }

            foreach ($entries as $entry) {
                if (!is_string($entry) || trim($entry) === '') {
                    throw new RuntimeException(
                        "Release: Blacklist-Pfade in $relativeFile müssen nichtleer sein."
                    );
                }

                $path = self::normalizeRelativePath($entry);

                foreach ($protectedPaths as $protectedPath) {
                    if (
                        $path === $protectedPath
                        || str_starts_with(
                            $protectedPath,
                            $path . '/'
                        )
                    ) {
                        throw new RuntimeException(
                            "Release: Geschützte Konfiguration darf nicht auf der Blacklist stehen: $path"
                        );
                    }
                }

                $paths[$path] = $path;
            }
        }

        // Die Blacklist-Dateien selbst sind Entwicklungsmetadaten.
        $paths[self::CORE_BLACKLIST] = self::CORE_BLACKLIST;

        if ($appBlacklist !== null) {
            $paths[$appBlacklist] = $appBlacklist;
        }

        ksort($paths, SORT_STRING);

        return array_values($paths);
    }

    /**
     * Geschützte Dateien werden nie aus Development kopiert, sondern nur aus einem bestehenden Prod-Abbild übernommen.
     */
    private static function protectedPaths(string $sourceRoot): array
    {
        $paths = [
            self::PROTECTED_INSTALLATION,
        ];

        $app = self::projectApp($sourceRoot);

        if ($app !== null) {
            $paths[] = 'apps/' . $app . '/' . $app . '.ini';
        }

        return $paths;
    }

    private static function projectApp(string $sourceRoot): ?string
    {
        $app = basename($sourceRoot);

        if (preg_match('/^[a-zA-Z0-9_-]+$/', $app) !== 1) {
            return null;
        }

        $relativePath = 'apps/' . $app . '/' . $app . '.ini';

        return is_file(self::absolutePath($sourceRoot, $relativePath))
            ? $app
            : null;
    }

    private static function appBlacklistFile(string $sourceRoot): ?string
    {
        $app = self::projectApp($sourceRoot);

        if ($app === null) {
            return null;
        }

        $relativePath =
            'apps/' . $app . '/' . $app . '-release-blacklist.ini';

        return is_file(self::absolutePath($sourceRoot, $relativePath))
            ? $relativePath
            : null;
    }

    /**
     * Kopiert alle nicht ausgeschlossenen Quelldateien in den temporären Build.
     * Ausgeschlossene Verzeichnisse werden gar nicht erst durchlaufen.
     *
     * @return array{0: int, 1: array}
     */
    private static function copySource(
        string $sourceRoot,
        string $buildRoot,
        array $blacklist,
        array $protectedPaths
    ): array {
        $copied = 0;
        $excluded = [];

        self::copyDirectory(
            $sourceRoot,
            $buildRoot,
            '',
            $blacklist,
            $protectedPaths,
            $copied,
            $excluded
        );

        return [
            $copied,
            array_values($excluded),
        ];
    }

    private static function copyDirectory(
        string $sourceRoot,
        string $buildRoot,
        string $relativeDirectory,
        array $blacklist,
        array $protectedPaths,
        int &$copied,
        array &$excluded
    ): void {
        $directory = $relativeDirectory === ''
            ? $sourceRoot
            : self::absolutePath($sourceRoot, $relativeDirectory);

        $items = scandir($directory);

        if (!is_array($items)) {
            throw new RuntimeException(
                "Release: Verzeichnis konnte nicht gelesen werden: $relativeDirectory"
            );
        }

        foreach ($items as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }

            $relativePath = $relativeDirectory === ''
                ? $name
                : $relativeDirectory . '/' . $name;

            if ($name === '.DS_Store') {
                $excluded[$relativePath] = $relativePath;
                continue;
            }

            if (
                self::matchesPath($relativePath, $protectedPaths)
                || self::matchesPath($relativePath, $blacklist)
            ) {
                $excluded[$relativePath] = $relativePath;
                continue;
            }

            $sourcePath = self::absolutePath(
                $sourceRoot,
                $relativePath
            );

            if (is_link($sourcePath)) {
                throw new RuntimeException(
                    "Release: Symbolischer Link ist nicht erlaubt: $relativePath"
                );
            }

            if (is_dir($sourcePath)) {
                self::copyDirectory(
                    $sourceRoot,
                    $buildRoot,
                    $relativePath,
                    $blacklist,
                    $protectedPaths,
                    $copied,
                    $excluded
                );
                continue;
            }

            if (!is_file($sourcePath)) {
                continue;
            }

            $targetFile = self::absolutePath(
                $buildRoot,
                $relativePath
            );

            self::createDirectory(dirname($targetFile));

            if (!copy($sourcePath, $targetFile)) {
                throw new RuntimeException(
                    "Release: Datei konnte nicht kopiert werden: $relativePath"
                );
            }

            $copied++;
        }
    }

    private static function matchesPath(
        string $relativePath,
        array $paths
    ): bool {
        foreach ($paths as $path) {
            if (
                $relativePath === $path
                || str_starts_with(
                    $relativePath,
                    $path . '/'
                )
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Übernimmt vorhandene produktive Konfiguration in den neuen Build.
     */
    private static function restoreProtectedConfig(
        string $targetRoot,
        string $buildRoot,
        array $protectedPaths
    ): void {
        if (!is_dir($targetRoot)) {
            return;
        }

        $resolvedTargetRoot = realpath($targetRoot);

        if ($resolvedTargetRoot === false) {
            throw new RuntimeException(
                'Release: Bestehendes Prod-Abbild konnte nicht sicher aufgelöst werden.'
            );
        }

        foreach ($protectedPaths as $relativePath) {
            $sourceFile = self::absolutePath(
                $resolvedTargetRoot,
                $relativePath
            );

            if (!file_exists($sourceFile)) {
                continue;
            }

            if (is_link($sourceFile) || !is_file($sourceFile)) {
                throw new RuntimeException(
                    "Release: Geschützte Prod-Konfiguration ist keine reguläre Datei: $relativePath"
                );
            }

            $resolvedFile = realpath($sourceFile);

            if (
                $resolvedFile === false
                || !self::isInsideRoot(
                    $resolvedTargetRoot,
                    $resolvedFile
                )
            ) {
                throw new RuntimeException(
                    "Release: Geschützte Prod-Konfiguration konnte nicht sicher aufgelöst werden: $relativePath"
                );
            }

            $targetFile = self::absolutePath(
                $buildRoot,
                $relativePath
            );

            self::createDirectory(dirname($targetFile));

            if (!copy($resolvedFile, $targetFile)) {
                throw new RuntimeException(
                    "Release: Geschützte Prod-Konfiguration konnte nicht übernommen werden: $relativePath"
                );
            }
        }
    }

    /**
     * Vergleicht geschützte INI-Dateien read-only; bisherige Warnungen bleiben kompatibel.
     */
    private static function compareConfig(
        string $sourceRoot,
        string $buildRoot,
        array $protectedPaths
    ): array {
        $warnings = [];
        $comparison = [];

        foreach ($protectedPaths as $relativePath) {
            $expectedFile = self::absolutePath(
                $sourceRoot,
                $relativePath
            );

            $report = [
                'path' => $relativePath,
                'status' => 'compared',
                'differences' => [],
            ];

            if (!is_file($expectedFile)) {
                $report['status'] = 'missing-dev';
                $comparison[] = $report;
                continue;
            }

            $actualFile = self::absolutePath(
                $buildRoot,
                $relativePath
            );

            $expected = self::parseConfig(
                $expectedFile,
                $relativePath,
                true
            );

            if (!is_file($actualFile)) {
                $requiredKeys = self::requiredConfigKeys(
                    $relativePath,
                    $expected
                );

                $message = "$relativePath fehlt vollständig.";

                if ($requiredKeys !== []) {
                    $message .= ' Benötigte Schlüssel: '
                        . implode(', ', $requiredKeys)
                        . '.';
                }

                $warnings[] = $message;
                $report['status'] = 'missing-prod';
                $report['differences'] = self::configDifferences(
                    $relativePath, $expected, []
                );
                $comparison[] = $report;
                continue;
            }

            $actual = self::parseConfig(
                $actualFile,
                $relativePath,
                false
            );

            if ($actual === null) {
                $warnings[] = "$relativePath konnte nicht gelesen werden.";
                $report['status'] = 'unreadable-prod';
                $actual = [];
            } else {
                $report['differences'] = self::configDifferences(
                    $relativePath, $expected, $actual
                );
            }

            $comparison[] = $report;

            foreach ($expected as $section => $values) {
                if (!is_array($values)) {
                    continue;
                }

                foreach ($values as $key => $_value) {
                    if (
                        self::ignoreConfigKey(
                            $relativePath,
                            (string)$section,
                            (string)$key
                        )
                    ) {
                        continue;
                    }

                    if (
                        !isset($actual[$section])
                        || !is_array($actual[$section])
                        || !array_key_exists($key, $actual[$section])
                    ) {
                        $warnings[] = sprintf(
                            '%s: [%s] %s fehlt.',
                            $relativePath,
                            $section,
                            $key
                        );
                    }
                }
            }
        }

        return [$warnings, $comparison];
    }

    /** Vergleicht die geparsten RAW-Werte, einschließlich vollständiger Arrays. */
    private static function configDifferences(string $path, array $dev, array $prod): array
    {
        $rows = [];

        foreach (array_keys($dev + $prod) as $section) {
            $devValue = $dev[$section] ?? null;
            $prodValue = $prod[$section] ?? null;
            $devSection = is_array($devValue);
            $prodSection = is_array($prodValue);

            // Auch einfache INI-Keys außerhalb einer Section werden verglichen.
            if ((!$devSection && $devValue !== null) || (!$prodSection && $prodValue !== null)) {
                self::appendConfigDifference(
                    $rows, $path, '', (string)$section,
                    $devSection ? null : $devValue, $prodSection ? null : $prodValue
                );
            }

            if (!$devSection && !$prodSection) {
                continue;
            }

            $devKeys = $devSection ? $devValue : [];
            $prodKeys = $prodSection ? $prodValue : [];

            // Leere Sections hätten sonst keine sichtbaren Keys.
            if ($devKeys === [] && $prodKeys === [] && $devSection !== $prodSection) {
                self::appendConfigDifference(
                    $rows, $path, (string)$section, null,
                    $devSection ? 'Vorhanden' : null, $prodSection ? 'Vorhanden' : null, true
                );
            }

            foreach (array_keys($devKeys + $prodKeys) as $key) {
                self::appendConfigDifference(
                    $rows, $path, (string)$section, (string)$key,
                    $devKeys[$key] ?? null, $prodKeys[$key] ?? null, $devSection !== $prodSection
                );
            }
        }

        return $rows;
    }

    /** Maskiert sensible Werte vor der Übergabe an VanoDev. null bedeutet: fehlt. */
    private static function appendConfigDifference(
        array &$rows, string $path, string $section, ?string $key, mixed $dev, mixed $prod,
        bool $sectionMissing = false
    ): void {
        if ($dev === $prod || self::ignoreConfigKey($path, $section, $key ?? '')) {
            return;
        }

        $format = static fn(mixed $value): ?string => match (true) {
            $value === null => null,
            is_array($value) => json_encode(
                $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
            ),
            $value === '' => '""',
            default => (string)$value,
        };
        $devText = $format($dev);
        $prodText = $format($prod);
        $sensitive = $key !== null && (
            preg_match('~password|passwd|passphrase|pwd|secret|token|credential|authorization|cookie|hash|salt|dsn|session.?id|(?:^|[ ._-])(?:pin|otp|cvid|login|username|signature)(?:$|[ ._-])|key(?:s|file|path)?(?:$|[ _.-])|api.?key|private.?key|access.?key~i', $section . ' ' . $key) === 1
            || preg_match(
                '~://[^\s]*[@?#]|\bBearer\s+|(?:password|passwd|pwd|secret|token|api.?key)["\']?\s*[=:]'
                . '|-----BEGIN [^-]*PRIVATE KEY-----~i',
                ($devText ?? '') . "\n" . ($prodText ?? '')
            ) === 1
        );

        $rows[] = [
            'section' => $section,
            'key' => $key,
            'dev' => $sensitive && $dev !== null ? '••••••••' : $devText,
            'prod' => $sensitive && $prod !== null ? '••••••••' : $prodText,
            'status' => $dev === null ? 'prod-only' : ($prod === null ? 'missing-prod' : 'changed'),
            'sectionMissing' => $sectionMissing,
        ];
    }

    /**
     * Liefert die für eine geschützte Prod-Konfiguration erwarteten Sections/Keys ohne Werte.
     */
    private static function requiredConfigKeys(
        string $relativePath,
        array $expected
    ): array {
        $keys = [];

        foreach ($expected as $section => $values) {
            if (!is_array($values)) {
                continue;
            }

            foreach ($values as $key => $_value) {
                if (
                    self::ignoreConfigKey(
                        $relativePath,
                        (string)$section,
                        (string)$key
                    )
                ) {
                    continue;
                }

                $keys[] = sprintf(
                    '[%s] %s',
                    $section,
                    $key
                );
            }
        }

        return $keys;
    }

    private static function parseConfig(
        string $file,
        string $relativePath,
        bool $required
    ): ?array {
        $config = @parse_ini_file(
            $file,
            true,
            INI_SCANNER_RAW
        );

        if (is_array($config)) {
            return $config;
        }

        if ($required) {
            throw new RuntimeException(
                "Release: Development-Konfiguration ist ungültig: $relativePath"
            );
        }

        return null;
    }

    private static function ignoreConfigKey(
        string $relativePath,
        string $section,
        string $key
    ): bool {
        if ($relativePath !== self::PROTECTED_INSTALLATION) {
            return false;
        }

        if ($section === 'update') {
            return true;
        }

        return $section === 'system'
            && $key === 'developmentHost';
    }

    /**
     * Tauscht erst nach vollständig erfolgreichem Build das bisherige Prod-Abbild aus.
     */
    private static function swapBuild(
        string $buildRoot,
        string $targetRoot,
        string $backupRoot
    ): void {
        self::removeDirectory($backupRoot);

        $hadTarget = file_exists($targetRoot);

        if ($hadTarget) {
            if (!is_dir($targetRoot)) {
                throw new RuntimeException(
                    'Release: Prod-Ziel existiert, ist aber kein Verzeichnis.'
                );
            }

            if (!rename($targetRoot, $backupRoot)) {
                throw new RuntimeException(
                    'Release: Bestehendes Prod-Abbild konnte nicht gesichert werden.'
                );
            }
        }

        if (!rename($buildRoot, $targetRoot)) {
            if ($hadTarget && is_dir($backupRoot)) {
                @rename($backupRoot, $targetRoot);
            }

            throw new RuntimeException(
                'Release: Neuer Build konnte nicht als Prod-Abbild aktiviert werden.'
            );
        }

        self::removeDirectory($backupRoot);
    }

    private static function normalizeRelativePath(string $path): string
    {
        $path = str_replace('\\', '/', trim($path));

        if (
            $path === ''
            || str_starts_with($path, '/')
            || str_contains($path, "\0")
            || preg_match('~(^|/)\.\.(/|$)~', $path)
            || preg_match('~^[a-zA-Z]:/~', $path)
        ) {
            throw new RuntimeException(
                "Release: Ungültiger Blacklist-Pfad '$path'."
            );
        }

        return trim($path, '/');
    }

    private static function absolutePath(
        string $root,
        string $relativePath
    ): string {
        return $root . DIRECTORY_SEPARATOR . str_replace(
            '/',
            DIRECTORY_SEPARATOR,
            $relativePath
        );
    }

    private static function createDirectory(string $directory): void
    {
        if (
            is_dir($directory)
            || mkdir($directory, 0777, true)
        ) {
            return;
        }

        throw new RuntimeException(
            "Release: Verzeichnis konnte nicht erstellt werden: $directory"
        );
    }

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
            if ($item->isLink()) {
                @unlink($item->getPathname());
                continue;
            }

            $item->isDir()
                ? @rmdir($item->getPathname())
                : @unlink($item->getPathname());
        }

        @rmdir($directory);
    }

    private static function isInsideRoot(
        string $root,
        string $path
    ): bool {
        return $path === $root
            || str_starts_with(
                $path,
                $root . DIRECTORY_SEPARATOR
            );
    }
}
