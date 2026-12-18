<?php

final class Markup
{
    private const ESCAPED_TAG_OPEN = "\u{E000}";
    private const ESCAPED_TAG_CLOSE = "\u{E001}";

    private const BLOCK_PATTERN =
        '~\[(kicker|h1|h2|h3|lead|p|code|list(?:=1)?)\]~';

    private const NESTED_BLOCK_PATTERN =
        '~\[(?:/?)(?:kicker|h1|h2|h3|lead|p|code|list(?:=1)?)\]~';

    private const INLINE_PATTERN =
        '~\[(\/?)(b|i|!|br|url)(?:=([^\]\r\n]+))?\]~';

    /**
     * Rendert eine .content-Datei als sicheres HTML.
     */
    public static function renderFile(string $path): string
    {
        if (strtolower(pathinfo($path, PATHINFO_EXTENSION)) !== 'content') {
            throw new InvalidArgumentException(
                "Markup::renderFile(): Erwartet eine .content-Datei, erhalten: '$path'."
            );
        }

        if (!is_file($path)) {
            throw new RuntimeException(
                "Markup: Inhaltsdatei '$path' wurde nicht gefunden."
            );
        }

        $source = file_get_contents($path);

        if ($source === false) {
            throw new RuntimeException(
                "Markup: Inhaltsdatei '$path' konnte nicht gelesen werden."
            );
        }

        return self::render($source, $path);
    }

    /**
     * Rendert Vano-Content-Markup aus einem String als sicheres HTML.
     */
    public static function render(
        string $source,
        ?string $sourceFile = null
    ): string {
        $source = str_replace(
            ["\r\n", "\r"],
            "\n",
            $source
        );

        $source = self::protectEscapedTags($source);

        $offset = 0;
        $html = '';

        while (
            preg_match(
                self::BLOCK_PATTERN,
                $source,
                $match,
                PREG_OFFSET_CAPTURE,
                $offset
            )
        ) {
            $openingTag = $match[0][0];
            $openingPos = $match[0][1];
            $rawTag = $match[1][0];

            $tag = $rawTag === 'list=1'
                ? 'list'
                : $rawTag;

            $ordered = $rawTag === 'list=1';

            $before = substr(
                $source,
                $offset,
                $openingPos - $offset
            );

            $html .= self::renderLooseText($before);

            $contentStart =
                $openingPos
                + strlen($openingTag);

            $closingTag = '[/' . $tag . ']';

            $closingPos = strpos(
                $source,
                $closingTag,
                $contentStart
            );

            if ($closingPos === false) {
                self::fail(
                    "Fehlendes $closingTag",
                    $source,
                    $openingPos,
                    $sourceFile
                );
            }

            $content = substr(
                $source,
                $contentStart,
                $closingPos - $contentStart
            );

            if (
                $tag !== 'code'
                && preg_match(
                    self::NESTED_BLOCK_PATTERN,
                    $content,
                    $nested,
                    PREG_OFFSET_CAPTURE
                )
            ) {
                self::fail(
                    'Block-Tags dürfen nicht verschachtelt werden',
                    $source,
                    $contentStart + $nested[0][1],
                    $sourceFile
                );
            }

            $html .= self::renderBlock(
                $tag,
                $content,
                $ordered,
                $source,
                $contentStart,
                $sourceFile
            );

            $offset =
                $closingPos
                + strlen($closingTag);
        }

        $html .= self::renderLooseText(
            substr($source, $offset)
        );

        return self::restoreEscapedTags($html);
    }

    /**
     * Schützt bewusst escaped geschriebene bekannte Markup-Tags vor dem Parser.
     */
    private static function protectEscapedTags(string $source): string
    {
        $pattern = '~'
            . '\[\[(?:'
            . '\/?(?:kicker|h1|h2|h3|lead|p|code|b|i|!|br|list)'
            . '|list=1'
            . '|url(?:=[^\]\r\n]+)?'
            . '|\/url'
            . '|\*'
            . ')\]\]'
            . '~';

        return preg_replace_callback(
            $pattern,
            static function (array $match): string {
                return
                    self::ESCAPED_TAG_OPEN
                    . substr($match[0], 2, -2)
                    . self::ESCAPED_TAG_CLOSE;
            },
            $source
        );
    }

    private static function restoreEscapedTags(string $content): string
    {
        return str_replace(
            [
                self::ESCAPED_TAG_OPEN,
                self::ESCAPED_TAG_CLOSE,
            ],
            [
                '[',
                ']',
            ],
            $content
        );
    }


    private static function renderBlock(
        string $tag,
        string $content,
        bool $ordered,
        string $source,
        int $contentStart,
        ?string $sourceFile
    ): string {
        if ($tag === 'code') {
            $content = preg_replace(
                '/^\n|\n$/',
                '',
                $content
            );

            Html::css('/assets/vano/markup/markup.css');
            Html::script('/assets/vano/markup/markup.js');

            return
                '<div class="uk-position-relative va-markup-code" data-va-code-block>'
                . '<pre class="uk-margin-remove-top"><code>'
                . Html::escape($content)
                . '</code></pre>'
                . '<button type="button" '
                . 'class="uk-button uk-button-primary uk-button-small uk-position-top-right" '
                . 'uk-icon="icon: copy" '
                . 'data-va-copy-code '
                . 'aria-label="Code kopieren" '
                . 'title="Code kopieren"></button>'
                . '</div>';
        }

        if ($tag === 'list') {
            return self::renderList(
                $content,
                $ordered,
                $source,
                $contentStart,
                $sourceFile
            );
        }

        $trimmed = trim($content);
        $trimOffset = self::leadingTrimLength($content);

        $content = self::renderInline(
            $trimmed,
            $source,
            $contentStart + $trimOffset,
            $sourceFile
        );

        return match ($tag) {
            'kicker' =>
                '<p class="va-kicker">'
                . $content
                . '</p>',

            'h1' =>
                '<h1 class="uk-article-title">'
                . $content
                . '</h1>',

            'h2' =>
                '<h2 class="uk-margin-small-bottom">'
                . $content
                . '</h2>',

            'h3' =>
                '<h3 class="uk-margin-small-bottom uk-margin-small-top">'
                . $content
                . '</h3>',

            'lead' =>
                '<p class="uk-text-lead">'
                . $content
                . '</p>',

            'p' =>
                '<p class="uk-margin-remove-top uk-margin-small-bottom">'
                . $content
                . '</p>',

            default =>
                throw new LogicException(
                    "Markup: Unbekannter interner Block-Typ '$tag'."
                ),
        };
    }

    private static function renderList(
        string $content,
        bool $ordered,
        string $source,
        int $contentStart,
        ?string $sourceFile
    ): string {
        $trimOffset = self::leadingTrimLength($content);
        $content = trim($content);
        $listStart = $contentStart + $trimOffset;

        if ($content === '') {
            self::fail(
                'Eine Liste darf nicht leer sein',
                $source,
                $listStart,
                $sourceFile
            );
        }

        if (!str_starts_with($content, '[*]')) {
            self::fail(
                'Eine Liste muss mit [*] beginnen',
                $source,
                $listStart,
                $sourceFile
            );
        }

        preg_match_all(
            '~\[\*\]~',
            $content,
            $matches,
            PREG_OFFSET_CAPTURE
        );

        $html = $ordered
            ? '<ol class="uk-list uk-list-decimal">'
            : '<ul class="uk-list uk-list-circle uk-list-collapse">';

        foreach ($matches[0] as $index => $marker) {
            $itemStart = $marker[1] + strlen($marker[0]);
            $itemEnd = isset($matches[0][$index + 1])
                ? $matches[0][$index + 1][1]
                : strlen($content);

            $rawItem = substr(
                $content,
                $itemStart,
                $itemEnd - $itemStart
            );

            $itemTrimOffset = self::leadingTrimLength($rawItem);
            $item = trim($rawItem);

            if ($item === '') {
                self::fail(
                    'Ein Listeneintrag darf nicht leer sein',
                    $source,
                    $listStart + $itemStart,
                    $sourceFile
                );
            }

            $html .=
                '<li>'
                . self::renderInline(
                    $item,
                    $source,
                    $listStart + $itemStart + $itemTrimOffset,
                    $sourceFile
                )
                . '</li>';
        }

        $html .= $ordered
            ? '</ol>'
            : '</ul>';

        return $html;
    }

    private static function renderInline(
        string $inlineSource,
        string $fullSource,
        int $basePosition,
        ?string $sourceFile
    ): string {
        $offset = 0;

        [$html] = self::renderInlineSegment(
            $inlineSource,
            $offset,
            $fullSource,
            $basePosition,
            $sourceFile
        );

        return $html;
    }

    private static function renderInlineSegment(
        string $inlineSource,
        int &$offset,
        string $fullSource,
        int $basePosition,
        ?string $sourceFile,
        ?string $until = null,
        bool $insideUrl = false
    ): array {
        $html = '';
        $plain = '';
        $length = strlen($inlineSource);

        while ($offset < $length) {
            if (
                !preg_match(
                    self::INLINE_PATTERN,
                    $inlineSource,
                    $match,
                    PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL,
                    $offset
                )
            ) {
                $text = substr($inlineSource, $offset);

                $html .= Html::escape($text);
                $plain .= $text;
                $offset = $length;

                break;
            }

            $tagText = $match[0][0];
            $tagPos = $match[0][1];

            $text = substr(
                $inlineSource,
                $offset,
                $tagPos - $offset
            );

            $html .= Html::escape($text);
            $plain .= $text;

            $offset =
                $tagPos
                + strlen($tagText);

            $closing = $match[1][0] === '/';
            $tag = $match[2][0];
            $argument = $match[3][1] >= 0
                ? $match[3][0]
                : null;

            if ($closing) {
                if ($argument !== null) {
                    self::fail(
                        "Ungültiges schließendes [/$tag]-Tag",
                        $fullSource,
                        $basePosition + $tagPos,
                        $sourceFile
                    );
                }

                if ($tag !== $until) {
                    self::fail(
                        "Unerwartetes [/$tag]",
                        $fullSource,
                        $basePosition + $tagPos,
                        $sourceFile
                    );
                }

                return [$html, $plain];
            }

            if ($tag !== 'url' && $argument !== null) {
                self::fail(
                    "[$tag] erlaubt kein Argument",
                    $fullSource,
                    $basePosition + $tagPos,
                    $sourceFile
                );
            }

            if ($tag === 'br') {
                $html .= '<br>';
                $plain .= "\n";

                continue;
            }

            if ($tag === 'url' && $insideUrl) {
                self::fail(
                    '[url] darf nicht in [url] verschachtelt werden',
                    $fullSource,
                    $basePosition + $tagPos,
                    $sourceFile
                );
            }

            [$innerHtml, $innerPlain] =
                self::renderInlineSegment(
                    $inlineSource,
                    $offset,
                    $fullSource,
                    $basePosition,
                    $sourceFile,
                    $tag,
                    $insideUrl || $tag === 'url'
                );

            $plain .= $innerPlain;

            if ($tag === 'b') {
                $html .=
                    '<strong>'
                    . $innerHtml
                    . '</strong>';

                continue;
            }

            if ($tag === '!') {
                $html .=
                    '<em>'
                    . $innerHtml
                    . '</em>';

                continue;
            }

            if ($tag === 'i') {
                $html .=
                    '<span class="uk-text-secondary uk-text-italic">'
                    . $innerHtml
                    . '</span>';

                continue;
            }

            $href = trim(
                $argument ?? $innerPlain
            );

            if (!self::isSafeUrl($href)) {
                self::fail(
                    "Unzulässige URL '$href'",
                    $fullSource,
                    $basePosition + $tagPos,
                    $sourceFile
                );
            }

            $html .=
                '<a href="'
                . Html::escape($href)
                . '">'
                . $innerHtml
                . '</a>';
        }

        if ($until !== null) {
            self::fail(
                "Fehlendes [/$until]",
                $fullSource,
                $basePosition + $length,
                $sourceFile
            );
        }

        return [$html, $plain];
    }

    private static function isSafeUrl(string $url): bool
    {
        if (
            str_starts_with($url, '/')
            && !str_starts_with($url, '//')
        ) {
            return true;
        }

        if (
            filter_var(
                $url,
                FILTER_VALIDATE_URL
            ) === false
        ) {
            return false;
        }

        return in_array(
            strtolower(
                (string)parse_url(
                    $url,
                    PHP_URL_SCHEME
                )
            ),
            ['http', 'https'],
            true
        );
    }

    private static function renderLooseText(string $content): string
    {
        $content = trim($content);

        if ($content === '') {
            return '';
        }

        return
            '<p>'
            . nl2br(
                Html::escape($content),
                false
            )
            . '</p>';
    }

    private static function leadingTrimLength(string $content): int
    {
        preg_match('/^\s*/', $content, $match);

        return strlen($match[0] ?? '');
    }

    private static function fail(
        string $message,
        string $source,
        int $position,
        ?string $sourceFile
    ): never {
        $location = $sourceFile !== null
            ? " in '" . basename($sourceFile) . "'"
            : '';

        throw new RuntimeException(
            sprintf(
                'Markup: %s%s bei Zeile %d.',
                rtrim($message, '.'),
                $location,
                self::lineNumber($source, $position)
            )
        );
    }

    private static function lineNumber(
        string $source,
        int $position
    ): int {
        return
            substr_count(
                substr($source, 0, max(0, $position)),
                "\n"
            )
            + 1;
    }
}
