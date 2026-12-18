<?php

final class TestRunner
{
    private array $cookieJars = [];

    public function __construct(
        private string $baseUrl
    ) {
        $this->baseUrl = rtrim($this->baseUrl, '/');
    }

    public function run(array $tests, string $suite): bool
    {
        echo PHP_EOL . $suite . PHP_EOL;
        echo str_repeat('-', strlen($suite)) . PHP_EOL;

        $passed = 0;

        foreach ($tests as $test) {
            $result = $this->request($test);

            $expectedStatus = $test['status'] ?? 200;
            $ok = $result['status'] === $expectedStatus;

            if (array_key_exists('body', $test)) {
                $ok = $ok
                    && trim($result['body']) === trim((string)$test['body']);
            }

            if (array_key_exists('contains', $test)) {
                $ok = $ok
                    && str_contains($result['body'], (string)$test['contains']);
            }

            if (array_key_exists('not_contains', $test)) {
                foreach ((array)$test['not_contains'] as $forbidden) {
                    $ok = $ok
                        && !str_contains($result['body'], (string)$forbidden);
                }
            }

            if (array_key_exists('response_headers', $test)) {
                foreach ($test['response_headers'] as $name => $expectedValue) {
                    $actualValue = $result['headers'][strtolower((string)$name)]
                        ?? null;

                    $ok = $ok
                        && $actualValue === (string)$expectedValue;
                }
            }

            if ($ok) {
                $passed++;
                echo "PASS  {$test['name']}  {$test['path']}" . PHP_EOL;
                if (!empty($test['description'])) {
                    echo "      {$test['description']}" . PHP_EOL;
                }
                continue;
            }

            echo "FAIL  {$test['name']}  {$test['path']}" . PHP_EOL;
            if (!empty($test['description'])) {
                echo "      {$test['description']}" . PHP_EOL;
            }
            echo "      Status: erwartet {$expectedStatus}, erhalten {$result['status']}" . PHP_EOL;

            if (array_key_exists('body', $test)) {
                echo "      Soll: " . trim((string)$test['body']) . PHP_EOL;
                echo "      Ist:  " . trim($result['body']) . PHP_EOL;
            }

            if (array_key_exists('contains', $test)) {
                echo "      Erwartet enthalten: " . $test['contains'] . PHP_EOL;
                echo "      Ist: " . trim($result['body']) . PHP_EOL;
            }

            if (array_key_exists('not_contains', $test)) {
                echo "      Darf nicht enthalten: "
                    . implode(', ', (array)$test['not_contains'])
                    . PHP_EOL;
            }

            if (array_key_exists('response_headers', $test)) {
                foreach ($test['response_headers'] as $name => $expectedValue) {
                    $actualValue = $result['headers'][strtolower((string)$name)]
                        ?? '(fehlt)';

                    echo "      Header $name: erwartet "
                        . $expectedValue
                        . ", erhalten "
                        . $actualValue
                        . PHP_EOL;
                }
            }

            if ($result['error'] !== null) {
                echo "      Fehler: {$result['error']}" . PHP_EOL;
            }
        }

        $total = count($tests);

        echo PHP_EOL . "{$passed}/{$total} Tests erfolgreich" . PHP_EOL;

        return $passed === $total;
    }

    /**
     * Führt einen HTTP-Request entsprechend der Testdefinition aus.
     */
    private function request(array $test): array
    {
        $path = (string)$test['path'];
        $url = $this->baseUrl . '/' . ltrim($path, '/');

        $method = strtoupper(
            trim((string)($test['method'] ?? 'GET'))
        );

        $headers = [];

        foreach (($test['headers'] ?? []) as $name => $value) {
            $headers[] = $name . ': ' . $value;
        }

        $cookieJar = trim(
            (string)($test['cookie_jar'] ?? '')
        );

        if (
            $cookieJar !== ''
            && !empty($this->cookieJars[$cookieJar])
        ) {
            $cookies = [];

            foreach ($this->cookieJars[$cookieJar] as $name => $value) {
                $cookies[] = $name . '=' . $value;
            }

            $headers[] = 'Cookie: ' . implode('; ', $cookies);
        }

        $http = [
            'ignore_errors'   => true,
            'timeout'         => 5,
            'method'          => $method,
            'follow_location' => 0,
            'max_redirects'   => 0,
        ];

        if ($headers !== []) {
            $http['header'] = implode(
                "\r\n",
                $headers
            );
        }

        if (array_key_exists('request_body', $test)) {
            $http['content'] = (string)$test['request_body'];
        }

        $context = stream_context_create([
            'http' => $http,
            'ssl' => [
                'verify_peer'      => false,
                'verify_peer_name' => false,
            ],
        ]);

        error_clear_last();

        $body = @file_get_contents(
            $url,
            false,
            $context
        );

        $error = $body === false
            ? (error_get_last()['message'] ?? 'Unbekannter Request-Fehler')
            : null;

        $status = 0;
        $responseHeaders = [];

        foreach ($http_response_header ?? [] as $header) {
            if (
                preg_match(
                    '/^HTTP\/\S+\s+(\d{3})/',
                    $header,
                    $match
                )
            ) {
                $status = (int)$match[1];

                // Bei mehreren HTTP-Antwortblöcken, z. B. Redirects,
                // interessieren nur die Header der letzten Antwort.
                $responseHeaders = [];

                continue;
            }

            if (
                $cookieJar !== ''
                && str_starts_with(
                    strtolower($header),
                    'set-cookie:'
                )
            ) {
                $cookie = trim(
                    substr($header, strlen('Set-Cookie:'))
                );

                $parts = array_map(
                    'trim',
                    explode(';', $cookie)
                );

                $pair = array_shift($parts);

                if (
                    is_string($pair)
                    && str_contains($pair, '=')
                ) {
                    [$name, $value] = explode('=', $pair, 2);

                    $name = trim($name);
                    $value = trim($value);

                    if ($name !== '') {
                        $delete = $value === '';

                        foreach ($parts as $attribute) {
                            if (
                                strtolower($attribute) === 'max-age=0'
                            ) {
                                $delete = true;
                                break;
                            }
                        }

                        if ($delete) {
                            unset(
                                $this->cookieJars[$cookieJar][$name]
                            );
                        } else {
                            $this->cookieJars[$cookieJar][$name] = $value;
                        }
                    }
                }
            }

            if (!str_contains($header, ':')) {
                continue;
            }

            [$name, $value] = explode(
                ':',
                $header,
                2
            );

            $responseHeaders[
                strtolower(trim($name))
            ] = trim($value);
        }

        return [
            'status'  => $status,
            'headers' => $responseHeaders,
            'body'    => $body === false ? '' : $body,
            'error'   => $error,
        ];
    }
}