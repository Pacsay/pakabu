<?php

// Der lokale Testschlüssel darf nur an den vereinbarten Entwicklungshost gehen.
if (strtolower($_SERVER["SERVER_NAME"] ?? "") !== "pakabu.local") {
    throw new RuntimeException("Bitte die Tests unter pakabu.local starten.");
}

// vano-test.php lädt die Definitionen außerhalb des Vano-Bootstraps.
$settings = parse_ini_file(__DIR__ . '/pakabu.ini', true);
$localSyncKey = $settings['symcon']['apiKey'] ?? '';
if (!is_string($localSyncKey) || !preg_match('/^[a-fA-F0-9]{64}$/D', $localSyncKey)) {
    throw new RuntimeException('Für den Test bitte 64 Hex-Zeichen als lokalen Symcon-Key eintragen.');
}

$path = '/symcon/sync';
$tests = [
    [
        'name' => 'GET abweisen',
        'path' => $path,
        'status' => 405,
        'response_headers' => ['Allow' => 'POST, OPTIONS'],
    ],
    [
        'name' => 'OPTIONS ohne Datenverarbeitung',
        'path' => $path,
        'method' => 'OPTIONS',
        'status' => 204,
        'response_headers' => ['Allow' => 'POST, OPTIONS'],
    ],
];

/** Erstellt die POST-Prüfungen mit einheitlichen Headern und erwarteter JSON-Antwort. */
$post = static function (
    string $name, string $body, int $status, array $expected,
    ?string $token, string $type = 'application/json'
) use ($path): array {
    $headers = ['Content-Type' => $type];
    if ($token !== null) {
        $headers['X-API-Key'] = $token;
    }
    return [
        'name' => $name,
        'path' => $path,
        'method' => 'POST',
        'headers' => $headers,
        'request_body' => $body,
        'status' => $status,
        'response_headers' => ['Content-Type' => 'application/json'],
        'body' => json_encode($expected, JSON_THROW_ON_ERROR),
    ];
};

/** Bildet die einheitliche Fehlerantwort ab. */
$error = static fn(string $reason): array => ['success' => false, 'error' => $reason];
$tests[] = $post('Schlüssel fehlt', '{}', 401, $error('unauthorized'), null);
$tests[] = $post('Schlüssel falsch', '{}', 401, $error('unauthorized'), 'wrong');
$tests[] = $post('Falscher Medientyp', '{}', 415, $error('json_required'), $localSyncKey, 'text/plain');
$tests[] = $post('Größenlimit', str_repeat(' ', 65537), 413, $error('payload_too_large'), $localSyncKey);
$tests[] = $post('Ungültiges JSON', '{', 400, $error('invalid_json'), $localSyncKey);

/** Baut die Hülle ohne schreibfähige Messwerte für den echten Endpunkt. */
$wrap = static fn(mixed $energy): string => json_encode([
    'version' => 1, 'timestamp' => time(), 'widgets' => ['energy' => $energy],
], JSON_THROW_ON_ERROR);

$tests[] = $post('Fehlende Hülle', '{}', 422, $error('invalid_payload'), $localSyncKey);
$tests[] = $post('Energy als Liste', $wrap([]), 422, $error('invalid_payload'), $localSyncKey);
$tests[] = $post('Drei unbekannte Reihen', $wrap(['a'=>[], 'b'=>[], 'c'=>[]]), 200,
    ['success'=>true, 'updated'=>0, 'ignored'=>3, 'invalid'=>0], $localSyncKey);
$tests[] = $post('Unbrauchbare Messwerte', $wrap([
    'solar'=>[], 'grid'=>[[3,0],[2,1]], 'ev'=>[[1,'0']], 'battery'=>[[1,0],[902,1]],
]), 200, ['success'=>true, 'updated'=>0, 'ignored'=>0, 'invalid'=>4], $localSyncKey);

foreach (['symcon5', null] as $source) {
    $body = json_encode([
        'version'=>1, 'timestamp'=>time(), 'source'=>$source, 'widgets'=>(object) [],
    ], JSON_THROW_ON_ERROR);
    $tests[] = $post('Ungültige Quelle ' . ($source ?? 'null'), $body, 422, $error('invalid_payload'), $localSyncKey);
}

foreach ([
    'heartbeat' => 'Symcon 9 meldet sich ohne Energiedaten',
    'sources' => 'Beide Empfangszeiten und fünf Messreihen bleiben unabhängig',
    'brokenconnections' => 'Beschädigter Verbindungsstatus bleibt erhalten',
    'partial' => 'Zwei Lieferanten ergänzen sich',
    'mixed' => 'Fünf bekannte und zwei fremde Reihen',
    'invalid' => 'Teilweise ungültige Übertragung',
    'stale' => 'Wiederholung und verspätete Daten',
    'window' => '16 Punkte über 15 Minuten',
    'damaged' => 'Beschädigter Bestand bleibt erhalten',
] as $case => $label) {
    $tests[] = [
        'name' => $label,
        'method' => 'POST',
        'path' => '/syncprobe/check/' . $case,
        'body' => 'OK',
    ];
}
return $tests;
