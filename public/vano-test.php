<?php

// Die Seite benutzt für ihre Absicherung bewusst nicht Vano selbst.
// Wenn Backend, Router, Config oder Html kaputt sind,
// soll unser Diagnosewerkzeug trotzdem noch anlaufen können.

$installationFile = __DIR__ . '/../config/installation.ini';

$installation = is_file($installationFile)
    ? parse_ini_file($installationFile, true)
    : false;

$developmentHost = is_array($installation)
    ? strtolower(
        trim(
            (string)($installation['system']['developmentHost'] ?? '')
        )
    )
    : '';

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

$isDevelopment = $localRequest && $hostMatches;

if (!$isDevelopment) {
    http_response_code(404);
    exit;
}

$defaultApp = is_array($installation)
    ? strtolower(
        trim(
            (string)($installation['system']['defaultApp'] ?? '')
        )
    )
    : '';

if (
    $defaultApp === ''
    || !preg_match('/^[a-z0-9_-]+$/', $defaultApp)
) {
    http_response_code(500);
    exit('Vano Test: Keine gültige defaultApp konfiguriert.');
}

$appsRoot = realpath(
    __DIR__ . '/../apps'
);

$appRoot = $appsRoot !== false
    ? realpath(
        $appsRoot . DIRECTORY_SEPARATOR . $defaultApp
    )
    : false;

if (
    $appsRoot === false
    || $appRoot === false
    || !is_dir($appRoot)
    || !str_starts_with(
        $appRoot,
        $appsRoot . DIRECTORY_SEPARATOR
    )
) {
    http_response_code(500);
    exit("Vano Test: App '$defaultApp' konnte nicht sicher aufgelöst werden.");
}

$testFile =
    $appRoot . DIRECTORY_SEPARATOR . $defaultApp . '-tests.php';

if (!is_file($testFile)) {
    http_response_code(500);
    exit("Vano Test: Keine Testdefinition für '$defaultApp' gefunden.");
}

$appConfigFile =
    $appRoot . DIRECTORY_SEPARATOR . $defaultApp . '.ini';

$appConfig = is_file($appConfigFile)
    ? parse_ini_file($appConfigFile, true)
    : false;

$appName = is_array($appConfig)
    ? trim((string)($appConfig['app']['name'] ?? ''))
    : '';

$suiteName = $appName !== ''
    ? $appName
    : $defaultApp;

require __DIR__ . '/../vano/TestRunner.php';

$https =
    !empty($_SERVER['HTTPS'])
    && $_SERVER['HTTPS'] !== 'off';

$scheme = $https ? 'https' : 'http';

$port = (int)(
    $_SERVER['SERVER_PORT']
    ?? ($https ? 443 : 80)
);

$defaultPort = $https ? 443 : 80;

$host =
    $serverName
    . ($port !== $defaultPort ? ':' . $port : '');

$basePath = rtrim(
    dirname($_SERVER['SCRIPT_NAME']),
    '/'
);

$baseUrl = $scheme . '://' . $host . $basePath;

$testDefinitions = require $testFile;

if (!is_array($testDefinitions)) {
    http_response_code(500);
    exit("Vano Test: Testdefinition für '$defaultApp' ist ungültig.");
}

$runner = new TestRunner($baseUrl);

// TestRunner bewusst weiter als reine Testengine verwenden.
// Die Ausgabe wird nur für diese Browserdarstellung abgefangen.
ob_start();

$success = $runner->run(
    $testDefinitions,
    $suiteName
);

$plainOutput = trim((string)ob_get_clean());

$tests = [];
$currentTest = null;
$passed = 0;
$total = 0;

foreach (preg_split('/\R/', $plainOutput) as $line) {
    $line = rtrim($line);

    if (
        preg_match(
            '/^(PASS|FAIL)\s{2}(.+?)\s{2}(\/.*)$/u',
            $line,
            $match
        )
    ) {
        if ($currentTest !== null) {
            $tests[] = $currentTest;
        }

        $currentTest = [
            'status'      => $match[1],
            'name'        => trim($match[2]),
            'path'        => trim($match[3]),
            'description' => '',
            'details'     => [],
        ];

        continue;
    }

    if (
        preg_match(
            '/^(\d+)\/(\d+) Tests erfolgreich$/u',
            $line,
            $match
        )
    ) {
        $passed = (int)$match[1];
        $total = (int)$match[2];
        continue;
    }

    if ($currentTest === null || trim($line) === '') {
        continue;
    }

    $text = trim($line);

    if ($currentTest['description'] === '') {
        $currentTest['description'] = $text;
    } else {
        $currentTest['details'][] = $line;
    }
}

if ($currentTest !== null) {
    $tests[] = $currentTest;
}

function escapeTestOutput(string $value): string
{
    return htmlspecialchars(
        $value,
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    );
}

header('Content-Type: text/html; charset=utf-8');

?>
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta
        name="viewport"
        content="width=device-width, initial-scale=1"
    >

    <title>Tests – <?= escapeTestOutput($suiteName) ?></title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            margin: 0;
            background: #f5f5f5;
            color: #222;
            font-family:
                -apple-system,
                BlinkMacSystemFont,
                "Segoe UI",
                sans-serif;
        }

        main {
            width: min(1100px, calc(100% - 32px));
            margin: 40px auto;
        }

        h1 {
            margin: 0 0 6px;
            font-size: 2rem;
        }

        .summary {
            margin: 24px 0 32px;
            padding: 20px 24px;
            background: #fff;
            border-radius: 10px;
            border-left: 5px solid #188038;
        }

        .summary.failed {
            border-left-color: #c5221f;
        }

        .summary strong {
            display: block;
            margin-bottom: 4px;
            font-size: 1.3rem;
        }

        .tests {
            display: grid;
            gap: 12px;
        }

        .test {
            padding: 18px 20px;
            background: #fff;
            border-radius: 8px;
            border-left: 4px solid #188038;
        }

        .test.fail {
            border-left-color: #c5221f;
        }

        .test-header {
            display: flex;
            align-items: baseline;
            gap: 12px;
            flex-wrap: wrap;
        }

        .status {
            font-weight: 700;
            color: #188038;
        }

        .fail .status {
            color: #c5221f;
        }

        .test h2 {
            margin: 0;
            font-size: 1rem;
        }

        .path {
            margin-left: auto;
            color: #666;
            font-size: 0.85rem;
        }

        .description {
            margin: 10px 0 0;
            color: #555;
            line-height: 1.45;
        }

        .details {
            margin: 14px 0 0;
            padding: 12px;
            overflow-x: auto;
            background: #f7f7f7;
            border-radius: 6px;
            white-space: pre-wrap;
            font-size: 0.85rem;
        }

        details.raw {
            margin-top: 28px;
        }

        details.raw summary {
            cursor: pointer;
            color: #666;
        }

        details.raw pre {
            padding: 16px;
            overflow-x: auto;
            background: #222;
            color: #eee;
            border-radius: 8px;
            white-space: pre-wrap;
        }

        footer {
            margin: 28px 0;
            color: #777;
            font-size: 0.85rem;
        }

        @media (max-width: 700px) {
            main {
                margin-top: 20px;
            }

            .path {
                width: 100%;
                margin-left: 0;
            }
        }
    </style>
</head>

<body>
<main>
    <h1>Tests – <?= escapeTestOutput($suiteName) ?></h1>

    <div class="summary<?= $success ? '' : ' failed' ?>">
        <strong>
            <?= $success
                ? 'ALLES BESTENS ✓'
                : 'TESTS FEHLGESCHLAGEN ✗' ?>
        </strong>

        <?= $passed ?> / <?= $total ?> Tests erfolgreich
    </div>

    <section class="tests">
        <?php foreach ($tests as $test): ?>
            <?php $failed = $test['status'] === 'FAIL'; ?>

            <article class="test<?= $failed ? ' fail' : '' ?>">
                <div class="test-header">
                    <span class="status">
                        <?= escapeTestOutput($test['status']) ?>
                    </span>

                    <h2>
                        <?= escapeTestOutput($test['name']) ?>
                    </h2>

                    <code class="path">
                        <?= escapeTestOutput($test['path']) ?>
                    </code>
                </div>

                <?php if ($test['description'] !== ''): ?>
                    <p class="description">
                        <?= escapeTestOutput(
                            $test['description']
                        ) ?>
                    </p>
                <?php endif; ?>

                <?php if (!empty($test['details'])): ?>
                    <pre class="details"><?= escapeTestOutput(
                        implode(PHP_EOL, $test['details'])
                    ) ?></pre>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </section>

    <details class="raw">
        <summary>Rohausgabe anzeigen</summary>

        <pre><?= escapeTestOutput($plainOutput) ?></pre>
    </details>

    <footer>
        <?= $total ?> Regressionstests – <?= escapeTestOutput($suiteName) ?>
    </footer>
</main>
</body>
</html>
