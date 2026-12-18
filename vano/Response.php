<?php

final class Response
{
    private int $status;
    private array $headers = [];
    private string $body;

    /**
     * Erstellt eine HTTP-Response mit Body, Status und optionalen Headern.
     */
    public function __construct(
        string $body = '',
        int $status = 200,
        array $headers = []
    ) {
        $this->status($status);
        $this->body($body);

        foreach ($headers as $name => $value) {
            $this->header(
                (string)$name,
                (string)$value
            );
        }
    }

    /**
     * Setzt den HTTP-Status der Response.
     */
    public function status(int $status): self
    {
        if ($status < 100 || $status > 599) {
            throw new InvalidArgumentException(
                'Response::status(): Ungültiger HTTP-Status.'
            );
        }

        $this->status = $status;

        return $this;
    }

    /**
     * Liefert den HTTP-Status der Response.
     */
    public function getStatus(): int
    {
        return $this->status;
    }

    /**
     * Setzt oder ersetzt einen HTTP-Header.
     */
    public function header(string $name, string $value): self
    {
        $name = trim($name);

        if (
            $name === ''
            || preg_match(
                "/^[!#$%&'*+.^_`|~0-9A-Za-z-]+$/",
                $name
            ) !== 1
        ) {
            throw new InvalidArgumentException(
                'Response::header(): Ungültiger Headername.'
            );
        }

        if (
            str_contains($value, "\r")
            || str_contains($value, "\n")
        ) {
            throw new InvalidArgumentException(
                'Response::header(): Headerwerte dürfen keine Zeilenumbrüche enthalten.'
            );
        }

        // Headernamen sind case-insensitive. Intern verwenden wir
        // Kleinschreibung, behalten aber den zuletzt gesetzten Namen für die Ausgabe.
        $key = strtolower($name);

        $this->headers[$key] = [
            'name'  => $name,
            'value' => $value,
        ];

        return $this;
    }

    /**
     * Liefert einen Headerwert unabhängig von der Schreibweise des Namens.
     */
    public function getHeader(
        string $name,
        mixed $default = null
    ): mixed {
        $key = strtolower(trim($name));

        return $this->headers[$key]['value']
            ?? $default;
    }

    /**
     * Liefert alle Header als Name-Wert-Paare.
     */
    public function getHeaders(): array
    {
        $headers = [];

        foreach ($this->headers as $header) {
            $headers[$header['name']] = $header['value'];
        }

        return $headers;
    }

    /**
     * Setzt den Response-Body.
     */
    public function body(string $body): self
    {
        $this->body = $body;

        return $this;
    }

    /**
     * Liefert den Response-Body.
     */
    public function getBody(): string
    {
        return $this->body;
    }

    /**
     * Erstellt eine Text-Response mit passendem Content-Type.
     */
    public static function text(
        string $text,
        int $status = 200
    ): self {
        return new self(
            $text,
            $status,
            [
                'Content-Type' => 'text/plain; charset=utf-8',
            ]
        );
    }

    /**
     * Erstellt eine JSON-Response und bricht bei nicht kodierbaren Daten kontrolliert ab.
     */
    public static function json(
        mixed $data,
        int $status = 200
    ): self {
        $body = json_encode(
            $data,
            JSON_THROW_ON_ERROR
            | JSON_UNESCAPED_SLASHES
            | JSON_UNESCAPED_UNICODE
        );

        return new self(
            $body,
            $status,
            [
                'Content-Type' => 'application/json',
            ]
        );
    }

    /**
     * Erstellt eine Redirect-Response für einen unterstützten Redirect-Status.
     */
    public static function redirect(
        string $location,
        int $status = 302
    ): self {
        $location = trim($location);

        if ($location === '') {
            throw new InvalidArgumentException(
                'Response::redirect(): Ziel darf nicht leer sein.'
            );
        }

        if (
            !in_array(
                $status,
                [301, 302, 303, 307, 308],
                true
            )
        ) {
            throw new InvalidArgumentException(
                'Response::redirect(): Ungültiger Redirect-Status.'
            );
        }

        return new self(
            '',
            $status,
            [
                'Location' => $location,
            ]
        );
    }

    /**
     * Sendet Status, Header und bei normalen Requests den Response-Body an den Client.
     */
    public function send(): void
    {
        http_response_code($this->status);

        foreach ($this->headers as $header) {
            header(
                $header['name'] . ': ' . $header['value']
            );
        }

        // HEAD liefert dieselben Status- und Headerinformationen wie GET,
        // aber gemäß HTTP keinen Response-Body.
        if (Request::method() !== 'HEAD') {
            echo $this->body;
        }
    }
}