<?php

final class CoreSync
{
    private const MANIFEST = 'vano/core-sync.json';

    private const FORBIDDEN_PATHS = [
        'config/installation.ini',
    ];

    private const SOURCE_ONLY_PATHS = [
        // Nur als Legacy-Brücke für das einmalige Update älterer Apps auf CoreSync/VanoDev nötig.
        'vano/runtime.json',
    ];

    /**
     * Liefert alle Dateien, die vom Vano-Core in eine Entwicklungs-App synchronisiert werden.
     */
    public static function files(string $root): array
    {
        $root = realpath($root);

        if ($root === false || !is_dir($root)) {
            throw new RuntimeException(
                'CoreSync: Root-Verzeichnis konnte nicht aufgelöst werden.'
            );
        }

        $paths = self::manifestPaths($root);
        $files = [];

        foreach ($paths as $path) {
            $relativePath = self::normalizeRelativePath($path);

            $absolutePath = realpath(
                $root . DIRECTORY_SEPARATOR . str_replace(
                    '/',
                    DIRECTORY_SEPARATOR,
                    $relativePath
                )
            );

            if (
                $absolutePath === false
                || !self::isInsideRoot($root, $absolutePath)
            ) {
                throw new RuntimeException(
                    "CoreSync: Pfad konnte nicht sicher aufgelöst werden: $relativePath"
                );
            }

            if (is_file($absolutePath)) {
                self::addFile($root, $absolutePath, $files);
                continue;
            }

            if (!is_dir($absolutePath)) {
                throw new RuntimeException(
                    "CoreSync: Pfad ist weder Datei noch Verzeichnis: $relativePath"
                );
            }

            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator(
                    $absolutePath,
                    FilesystemIterator::SKIP_DOTS
                )
            );

            foreach ($iterator as $file) {
                if (!$file->isFile()) {
                    continue;
                }

                if (str_starts_with($file->getFilename(), '.')) {
                    continue;
                }

                $resolvedFile = realpath($file->getPathname());

                if (
                    $resolvedFile === false
                    || !self::isInsideRoot($root, $resolvedFile)
                ) {
                    throw new RuntimeException(
                        'CoreSync: Datei außerhalb des Core-Roots erkannt.'
                    );
                }

                self::addFile($root, $resolvedFile, $files);
            }
        }

        ksort($files, SORT_STRING);

        return array_values($files);
    }

    /**
     * Zeigt, welche Änderungen eine Synchronisierung durchführen würde,
     * ohne Dateien zu verändern.
     *
     * @return array{updated: array, removed: array}
     */
    public static function preview(
        string $sourceRoot,
        string $targetRoot
    ): array {
        return self::run(
            $sourceRoot,
            $targetRoot,
            false
        );
    }

    /**
     * Synchronisiert die zentral verwalteten Core-Dateien in eine Entwicklungs-App.
     * Veraltete Dateien innerhalb vollständig verwalteter Core-Verzeichnisse werden entfernt.
     *
     * @return array{updated: array, removed: array}
     */
    public static function sync(
        string $sourceRoot,
        string $targetRoot
    ): array {
        return self::run(
            $sourceRoot,
            $targetRoot,
            true
        );
    }

    /**
     * Gemeinsamer Ablauf für Preview und Synchronisierung.
     *
     * @return array{updated: array, removed: array}
     */
    private static function run(
        string $sourceRoot,
        string $targetRoot,
        bool $write
    ): array {
        $sourceRoot = realpath($sourceRoot);
        $targetRoot = realpath($targetRoot);

        if (
            $sourceRoot === false
            || $targetRoot === false
            || !is_dir($sourceRoot)
            || !is_dir($targetRoot)
        ) {
            throw new RuntimeException(
                'CoreSync: Quell- oder Zielverzeichnis konnte nicht aufgelöst werden.'
            );
        }

        if ($sourceRoot === $targetRoot) {
            throw new RuntimeException(
                'CoreSync: Quelle und Ziel dürfen nicht identisch sein.'
            );
        }

        $sourceFiles = self::files($sourceRoot);
        $sourceSet = array_fill_keys($sourceFiles, true);
        $updated = [];

        foreach ($sourceFiles as $relativePath) {
            $sourceFile = self::absolutePath(
                $sourceRoot,
                $relativePath
            );

            $targetFile = self::targetPath(
                $targetRoot,
                $relativePath
            );

            if (is_file($targetFile)) {
                $sameSize =
                    filesize($sourceFile)
                    === filesize($targetFile);

                $sameHash =
                    md5_file($sourceFile)
                    === md5_file($targetFile);

                if ($sameSize && $sameHash) {
                    continue;
                }
            }

            if ($write) {
                self::createDirectory(
                    dirname($targetFile)
                );

                if (!copy($sourceFile, $targetFile)) {
                    throw new RuntimeException(
                        "CoreSync: Kopieren fehlgeschlagen: $relativePath"
                    );
                }
            }

            $updated[] = $relativePath;
        }

        $removed = self::removeStaleFiles(
            $sourceRoot,
            $targetRoot,
            $sourceSet,
            $write
        );

        sort($updated, SORT_STRING);
        sort($removed, SORT_STRING);

        return [
            'updated' => $updated,
            'removed' => $removed,
        ];
    }

    private static function manifestPaths(string $root): array
    {
        $file = self::absolutePath($root, self::MANIFEST);
        $json = @file_get_contents($file);

        if ($json === false || trim($json) === '') {
            throw new RuntimeException(
                'CoreSync: Manifest konnte nicht gelesen werden.'
            );
        }

        try {
            $manifest = json_decode(
                $json,
                true,
                512,
                JSON_THROW_ON_ERROR
            );
        } catch (JsonException $e) {
            throw new RuntimeException(
                'CoreSync: Manifest enthält ungültiges JSON.',
                0,
                $e
            );
        }

        $paths = is_array($manifest)
            ? ($manifest['paths'] ?? null)
            : null;

        if (!is_array($paths) || $paths === []) {
            throw new RuntimeException(
                'CoreSync: Manifest enthält keine gültigen Pfade.'
            );
        }

        foreach ($paths as $path) {
            if (!is_string($path) || trim($path) === '') {
                throw new RuntimeException(
                    'CoreSync: Manifest-Pfade müssen nichtleere Strings sein.'
                );
            }
        }

        return $paths;
    }

    private static function managedDirectories(string $root): array
    {
        $directories = [];

        foreach (self::manifestPaths($root) as $path) {
            $relativePath = self::normalizeRelativePath($path);
            $absolutePath = realpath(self::absolutePath($root, $relativePath));

            if (
                $absolutePath !== false
                && self::isInsideRoot($root, $absolutePath)
                && is_dir($absolutePath)
            ) {
                $directories[$relativePath] = $relativePath;
            }
        }

        return array_values($directories);
    }

    private static function removeStaleFiles(
        string $sourceRoot,
        string $targetRoot,
        array $sourceSet,
        bool $write
    ): array {
        $removed = [];

        foreach (self::managedDirectories($sourceRoot) as $relativeDirectory) {
            $targetDirectory = self::targetPath(
                $targetRoot,
                $relativeDirectory
            );

            if (!is_dir($targetDirectory)) {
                continue;
            }

            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator(
                    $targetDirectory,
                    FilesystemIterator::SKIP_DOTS
                ),
                RecursiveIteratorIterator::CHILD_FIRST
            );

            foreach ($iterator as $item) {
                if ($item->isLink()) {
                    throw new RuntimeException(
                        'CoreSync: Symbolische Links in verwalteten Core-Verzeichnissen sind nicht erlaubt.'
                    );
                }

                $path = $item->getPathname();

                if ($item->isDir()) {
                    if (
                        $write
                        && self::directoryIsEmpty($path)
                        && !rmdir($path)
                    ) {
                        throw new RuntimeException(
                            "CoreSync: Leeres Verzeichnis konnte nicht entfernt werden: $path"
                        );
                    }

                    continue;
                }

                if (!$item->isFile()) {
                    continue;
                }

                $relativePath = str_replace(
                    DIRECTORY_SEPARATOR,
                    '/',
                    substr($path, strlen($targetRoot) + 1)
                );

                if (
                    isset($sourceSet[$relativePath])
                    || in_array($relativePath, self::FORBIDDEN_PATHS, true)
                ) {
                    continue;
                }

                if ($write && !unlink($path)) {
                    throw new RuntimeException(
                        "CoreSync: Veraltete Datei konnte nicht entfernt werden: $relativePath"
                    );
                }

                $removed[] = $relativePath;
            }
        }

        return $removed;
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
                "CoreSync: Ungültiger Pfad '$path'."
            );
        }

        return trim($path, '/');
    }

    private static function addFile(
        string $root,
        string $file,
        array &$files
    ): void {
        $relativePath = str_replace(
            DIRECTORY_SEPARATOR,
            '/',
            substr($file, strlen($root) + 1)
        );

        if (in_array($relativePath, self::SOURCE_ONLY_PATHS, true)) {
            return;
        }

        if (in_array($relativePath, self::FORBIDDEN_PATHS, true)) {
            throw new RuntimeException(
                "CoreSync: Geschützter Installationspfad darf nicht verteilt werden: $relativePath"
            );
        }

        $files[$relativePath] = $relativePath;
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

    private static function targetPath(
        string $root,
        string $relativePath
    ): string {
        $relativePath = self::normalizeRelativePath($relativePath);

        return self::absolutePath($root, $relativePath);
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
            "CoreSync: Verzeichnis konnte nicht erstellt werden: $directory"
        );
    }

    private static function directoryIsEmpty(string $directory): bool
    {
        $items = scandir($directory);

        return is_array($items)
            && count($items) === 2;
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
