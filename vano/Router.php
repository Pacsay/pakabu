<?php

class Router
{
    public static function handleRequest(): void
    {
        $segments = Backend::routeSegments();

        $controllerName = strtolower(
            pathinfo($segments[0] ?? 'home', PATHINFO_FILENAME)
        );

        $methodName = !empty($segments[1])
            ? $segments[1]
            : 'index';

        $params = array_slice($segments, 2);

        // Controller und Methode dürfen nur Buchstaben/Zahlen enthalten.
        if (
            !preg_match('/^[a-zA-Z0-9]+$/', $controllerName)
            || !preg_match('/^[a-zA-Z0-9]+$/', $methodName)
        ) {
            self::notFound('Route nicht gefunden: ungültige Zeichen in Controller oder Methode.');
        }

        $routeError = self::dispatch(
            $controllerName,
            $methodName,
            $params
        );

        if ($routeError === null) {
            return;
        }

        /*
         * Optionaler Fallback für Apps, die ein einzelnes URL-Segment
         * als Parameter behandeln.
         *
         * Beispiel:
         * /wallbe/ABC123
         * → home::index('ABC123')
         */
        $singleSegmentFallback = Config::get(
            'routing',
            'single_segment_fallback'
        );

        if (
            count($segments) === 1
            && is_string($singleSegmentFallback)
            && preg_match(
                '#^([a-zA-Z0-9]+)/([a-zA-Z0-9]+)$#',
                $singleSegmentFallback,
                $fallbackRoute
            )
        ) {
            $fallbackError = self::dispatch(
                strtolower($fallbackRoute[1]),
                $fallbackRoute[2],
                [(string)$segments[0]]
            );

            if ($fallbackError === null) {
                return;
            }

            if (Config::isDevelopment()) {
                Log::warning(
                    'Routing: single-segment fallback failed - ' . $fallbackError
                );
            }
        }

        self::notFound($routeError);
    }

    private static function dispatch(
        string $controllerName,
        string $methodName,
        array $params
    ): ?string {
        $basePaths = Backend::basePaths();

        $suffixes = Config::get('system', 'controllerSuffixes');

        if (!is_array($suffixes) || $suffixes === []) {
            $suffixes = ['.controller.php'];
        }

        $fileCandidates = [];

        foreach ($suffixes as $suffix) {
            $suffix = (string)$suffix;

            // Nur kontrollierte PHP-Suffixe zulassen.
            if (!preg_match('/^\.[a-zA-Z0-9_-]+\.php$/', $suffix)) {
                continue;
            }

            $fileCandidates[] = $controllerName . $suffix;
        }

        if ($fileCandidates === []) {
            $fileCandidates[] = $controllerName . '.controller.php';
        }

        foreach ($basePaths as $basePath) {
            foreach ($fileCandidates as $fileName) {
                $controllerFile =
                    ROOT . DIRECTORY_SEPARATOR .
                    $basePath . DIRECTORY_SEPARATOR .
                    $fileName;

                if (!file_exists($controllerFile)) {
                    continue;
                }

                require_once $controllerFile;

                if (!class_exists($controllerName, false)) {
                    return "Klasse $controllerName fehlt in der Controller-Datei";
                }

                if (!method_exists($controllerName, $methodName)) {
                    return "Methode $methodName() fehlt im Controller $controllerName";
                }

                $method = new ReflectionMethod($controllerName, $methodName);

                if (!$method->isPublic()) {
                    return "Methode $methodName() ist im Controller $controllerName nicht öffentlich";
                }

                // PHP behandelt Methodennamen case-insensitive. Für nachfolgende
                // Regeln immer den tatsächlich deklarierten Methodennamen verwenden.
                $methodName = $method->getName();

                Log::info(
                    "Route: dispatching successful - " .
                    "$controllerName::$methodName() in $controllerFile"
                );

                $parameterError = self::validateRouteParameters(
                    $method,
                    $params
                );

                if ($parameterError !== null) {
                    return $parameterError;
                }

                $allowedMethods = self::effectiveHttpMethods(
                    self::allowedHttpMethods(
                        $controllerName,
                        $methodName
                    )
                );

                $requestMethod = Request::method();

                if ($requestMethod === 'OPTIONS') {
                    (new Response(
                        '',
                        204,
                        [
                            'Allow' => implode(', ', $allowedMethods),
                        ]
                    ))->send();

                    return null;
                }

                if (
                    !in_array(
                        $requestMethod,
                        $allowedMethods,
                        true
                    )
                ) {
                    (new Response(
                        'Method Not Allowed',
                        405,
                        [
                            'Content-Type' => 'text/plain; charset=utf-8',
                            'Allow' => implode(', ', $allowedMethods),
                        ]
                    ))->send();

                    return null;
                }

                $result = call_user_func_array(
                    [new $controllerName, $methodName],
                    $params
                );

                if ($result instanceof Response) {
                    $result->send();
                }

                return null;
            }
        }

        return "Controller $controllerName nicht gefunden";
    }

    /**
     * Prüft, ob die URL genau zur Parameter-Signatur der Controller-Methode passt.
     */
    private static function validateRouteParameters(
        ReflectionMethod $method,
        array $params
    ): ?string {
        $count = count($params);
        $required = $method->getNumberOfRequiredParameters();

        if ($count < $required) {
            return sprintf(
                'Zu wenige Parameter für %s::%s()',
                $method->getDeclaringClass()->getName(),
                $method->getName()
            );
        }

        if (
            !$method->isVariadic()
            && $count > $method->getNumberOfParameters()
        ) {
            return sprintf(
                'Zu viele Parameter für %s::%s()',
                $method->getDeclaringClass()->getName(),
                $method->getName()
            );
        }

        return null;
    }

    private static function notFound(string $message): void
    {
        ErrorHandler::notFound($message);
    }

    /**
     * Ergänzt die impliziten HTTP-Methoden HEAD und OPTIONS.
     */
    private static function effectiveHttpMethods(array $methods): array
    {
        $effective = [];

        foreach ($methods as $method) {
            $effective[$method] = $method;

            if ($method === 'GET') {
                $effective['HEAD'] = 'HEAD';
            }
        }

        $effective['OPTIONS'] = 'OPTIONS';

        return array_values($effective);
    }

    /**
     * Liefert die für eine Controller-Methode erlaubten HTTP-Methoden.
     * Ohne explizite Regel gilt GET als sicherer Standard.
     */
    private static function allowedHttpMethods(
        string $controllerName,
        string $methodName
    ): array {
        $constant = $controllerName . '::HTTP_METHODS';

        if (!defined($constant)) {
            return ['GET'];
        }

        $rules = constant($constant);

        if (!is_array($rules)) {
            throw new Exception(
                "$constant muss ein Array sein."
            );
        }

        if (!array_key_exists($methodName, $rules)) {
            return ['GET'];
        }

        $methods = $rules[$methodName];

        if (!is_array($methods) || $methods === []) {
            throw new Exception(
                "$constant enthält für '$methodName' keine gültigen HTTP-Methoden."
            );
        }

        $supported = [
            'GET',
            'POST',
            'PUT',
            'PATCH',
            'DELETE',
            'HEAD',
            'OPTIONS',
        ];

        $allowed = [];

        foreach ($methods as $method) {
            if (!is_string($method)) {
                throw new Exception(
                    "$constant enthält für '$methodName' eine ungültige HTTP-Methode."
                );
            }

            $method = strtoupper(trim($method));

            if (!in_array($method, $supported, true)) {
                throw new Exception(
                    "$constant enthält für '$methodName' die nicht unterstützte HTTP-Methode '$method'."
                );
            }

            $allowed[$method] = $method;
        }

        return array_values($allowed);
    }
}