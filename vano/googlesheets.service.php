<?php

final class GoogleSheetsService
{
    private const API_BASE =
        'https://sheets.googleapis.com/v4/spreadsheets/';

    /**
     * Liest mehrere Bereiche eines Google Sheets mit genau einem batchGet-Request.
     * Das optionale Ausgabeformat ist standardmäßig UNFORMATTED_VALUE,
     * damit bestehende Aufrufer wie Danceflow unverändert funktionieren.
     *
     * Rückgabeformat:
     * [
     *     'Sheet1!A:C' => [...],
     *     'Sheet2!A:D' => [...],
     * ]
     */
    public static function readRanges(
        string $spreadsheetId,
        array $ranges,
        string $apiKey,
        string $valueRenderOption = 'UNFORMATTED_VALUE'
    ): array {
        $spreadsheetId = trim($spreadsheetId);
        $apiKey = trim($apiKey);

        if ($spreadsheetId === '' || $apiKey === '') {
            throw new InvalidArgumentException(
                'Google Sheets: Spreadsheet-ID und API-Key werden benötigt.'
            );
        }

        $ranges = self::normalizeRanges($ranges);

        if (!in_array(
            $valueRenderOption,
            ['FORMATTED_VALUE', 'UNFORMATTED_VALUE'],
            true
        )) {
            throw new InvalidArgumentException(
                'Google Sheets: Ungültige valueRenderOption.'
            );
        }

        $query = [];

        foreach ($ranges as $range) {
            $query[] = 'ranges=' . rawurlencode($range);
        }

        $query[] = 'majorDimension=ROWS';
        $query[] = 'valueRenderOption=' . $valueRenderOption;

        $url =
            self::API_BASE
            . rawurlencode($spreadsheetId)
            . '/values:batchGet?'
            . implode('&', $query);

        if (!function_exists('curl_init')) {
            throw new RuntimeException(
                'Google Sheets: Die PHP-cURL-Erweiterung wird benötigt.'
            );
        }

        $curl = curl_init($url);

        if ($curl === false) {
            throw new RuntimeException(
                'Google Sheets: Request konnte nicht initialisiert werden.'
            );
        }

        curl_setopt_array(
            $curl,
            [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT => 8,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_HTTPHEADER => [
                    'Accept: application/json',
                    'X-Goog-Api-Key: ' . $apiKey,
                ],
            ]
        );

        $response = curl_exec($curl);
        $curlError = curl_errno($curl);
        $httpStatus = (int)curl_getinfo(
            $curl,
            CURLINFO_HTTP_CODE
        );

        curl_close($curl);

        if ($response === false) {
            throw new RuntimeException(
                "Google Sheets ist nicht erreichbar (cURL $curlError)."
            );
        }

        if ($httpStatus !== 200) {
            throw new RuntimeException(
                "Google Sheets antwortet mit HTTP $httpStatus."
            );
        }

        return self::parseResponse($response, $ranges);
    }

    private static function parseResponse(string $response, array $ranges): array
    {
        try {
            // JSON-Objekte und JSON-Arrays müssen unterscheidbar bleiben.
            $data = json_decode(
                $response,
                false,
                512,
                JSON_THROW_ON_ERROR
            );
        } catch (JsonException $exception) {
            throw new RuntimeException(
                'Google Sheets liefert ungültiges JSON.',
                0,
                $exception
            );
        }

        $valueRanges = $data->valueRanges ?? null;

        if (
            !is_array($valueRanges)
            || count($valueRanges) !== count($ranges)
        ) {
            throw new RuntimeException(
                'Google Sheets liefert nicht alle angeforderten Bereiche.'
            );
        }

        $result = [];

        foreach ($ranges as $index => $range) {
            $valueRange = $valueRanges[$index];

            if (
                !$valueRange instanceof stdClass
                || !is_string($valueRange->range ?? null)
                || trim($valueRange->range) === ''
            ) {
                throw new RuntimeException(
                    "Google Sheets liefert für '$range' ungültige Daten."
                );
            }

            // Bei einem leeren Bereich darf Google das values-Feld weglassen.
            $rows = property_exists($valueRange, 'values')
                ? $valueRange->values
                : [];

            if (!is_array($rows)) {
                throw new RuntimeException(
                    "Google Sheets liefert für '$range' ungültige Daten."
                );
            }

            foreach ($rows as $row) {
                if (!is_array($row)) {
                    throw new RuntimeException(
                        "Google Sheets liefert für '$range' ungültige Daten."
                    );
                }

                foreach ($row as $cell) {
                    if ($cell !== null && !is_scalar($cell)) {
                        throw new RuntimeException(
                            "Google Sheets liefert für '$range' ungültige Daten."
                        );
                    }
                }
            }

            $result[$range] = $rows;
        }

        return $result;
    }

    private static function normalizeRanges(array $ranges): array
    {
        $normalized = [];

        foreach ($ranges as $range) {
            if (!is_string($range) || trim($range) === '') {
                throw new InvalidArgumentException(
                    'Google Sheets: Jeder Bereich muss ein nicht-leerer String sein.'
                );
            }

            $normalized[] = trim($range);
        }

        if ($normalized === []) {
            throw new InvalidArgumentException(
                'Google Sheets: Mindestens ein Bereich wird benötigt.'
            );
        }

        if (count(array_unique($normalized)) !== count($normalized)) {
            throw new InvalidArgumentException(
                'Google Sheets: Bereiche dürfen nicht doppelt angefordert werden.'
            );
        }

        return $normalized;
    }
}
