<?php

final class Auth
{
    private const SESSION_KEY = '__vano_auth';
    private const INTENDED_KEY = '__vano_auth_intended';

    /**
     * Meldet eine Identität für die aktuelle App an und erneuert anschließend die Session-ID.
     */
    public static function login(
        string|int $id,
        string $displayName,
        array $roles = [],
        array $abilities = [],
        bool $superuser = false
    ): void {
        self::ensureSession();

        $identity = [
            'id'          => self::normalizeId($id),
            'displayName' => self::normalizeDisplayName($displayName),
            'roles'       => self::normalizeList($roles, 'roles'),
            'abilities'   => self::normalizeList($abilities, 'abilities'),
            'superuser'   => $superuser,
            'lastActivityAt' => time(),
        ];

        $auth = self::authState();
        $auth[self::appKey()] = $identity;

        Session::set(self::SESSION_KEY, $auth);
        Session::regenerate();
    }

    /**
     * Meldet nur die Identität der aktuellen App ab und lässt andere Session-Daten unberührt.
     */
    public static function logout(): void
    {
        self::ensureSession();

        $auth = self::authState();
        $app = self::appKey();

        self::forgetIntendedUrl($app);

        if (!array_key_exists($app, $auth)) {
            return;
        }

        unset($auth[$app]);

        if ($auth === []) {
            Session::remove(self::SESSION_KEY);
        } else {
            Session::set(self::SESSION_KEY, $auth);
        }

        Session::regenerate();
    }

    /**
     * Merkt ein internes Rücksprungziel für die aktuelle App.
     */
    public static function rememberIntendedUrl(string $url): void
    {
        self::ensureSession();

        $url = self::normalizeIntendedUrl($url);

        $intended = self::intendedState();
        $intended[self::appKey()] = $url;

        Session::set(self::INTENDED_KEY, $intended);
    }

    /**
     * Liefert das gemerkte Rücksprungziel einmalig und entfernt es sofort.
     */
    public static function pullIntendedUrl(): ?string
    {
        self::ensureSession();

        $intended = self::intendedState();
        $app = self::appKey();

        $url = $intended[$app] ?? null;

        if (!is_string($url)) {
            return null;
        }

        unset($intended[$app]);

        if ($intended === []) {
            Session::remove(self::INTENDED_KEY);
        } else {
            Session::set(self::INTENDED_KEY, $intended);
        }

        try {
            return self::normalizeIntendedUrl($url);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /**
     * Merkt das aktuelle Ziel und leitet zur internen Login-Seite weiter.
     */
    public static function redirectToLogin(string $loginUrl): Response
    {
        $loginUrl = self::normalizeIntendedUrl($loginUrl);

        self::rememberIntendedUrl(
            Request::uri()
        );

        return Response::redirect(
            $loginUrl,
            303
        );
    }

    /**
     * Leitet nach erfolgreichem Login einmalig zum gemerkten Ziel
     * oder ersatzweise zum angegebenen Fallback weiter.
     */
    public static function redirectAfterLogin(
        string $fallback = '/'
    ): Response {
        $fallback = self::normalizeIntendedUrl($fallback);

        $target = self::pullIntendedUrl()
            ?? $fallback;

        return Response::redirect(
            $target,
            303
        );
    }

    /**
     * Gibt zurück, ob für die aktuelle App eine gültige Auth-Identität vorliegt.
     */
    public static function check(): bool
    {
        return self::identity() !== null;
    }

    /**
     * Liefert die vollständige Auth-Identität der aktuellen App oder null.
     */
    public static function identity(): ?array
    {
        self::ensureSession();

        $identity = self::authState()[self::appKey()] ?? null;

        if (!is_array($identity)) {
            return null;
        }

        if (
            !array_key_exists('id', $identity)
            || !is_string($identity['id']) && !is_int($identity['id'])
            || !is_string($identity['displayName'] ?? null)
            || !is_array($identity['roles'] ?? null)
            || !is_array($identity['abilities'] ?? null)
            || !is_bool($identity['superuser'] ?? null)
        ) {
            return null;
        }

        $now = time();
        $lastActivityAt = $identity['lastActivityAt'] ?? null;

        // Alte Sessions ohne Zeitstempel gelten nicht stillschweigend unbegrenzt.
        if (
            !is_int($lastActivityAt)
            || $lastActivityAt <= 0
            || $lastActivityAt > $now
            || $now - $lastActivityAt >= self::idleTimeout()
        ) {
            // Nur die betroffene App abmelden; andere App-Logins bleiben erhalten.
            self::logout();
            return null;
        }

        // Sliding Timeout: nur bei tatsächlichem Auth-Zugriff aktualisieren.
        // Keine Session-ID-Regeneration bei jedem Lesen.
        if ($lastActivityAt !== $now) {
            $identity['lastActivityAt'] = $now;
            $auth = self::authState();
            $auth[self::appKey()] = $identity;
            Session::set(self::SESSION_KEY, $auth);
        }

        return $identity;
    }

    /**
     * Liefert die ID der aktuellen Auth-Identität oder null.
     */
    public static function id(): string|int|null
    {
        return self::identity()['id'] ?? null;
    }

    /**
     * Liefert den für die Oberfläche bestimmten Namen der aktuellen Auth-Identität.
     */
    public static function displayName(): ?string
    {
        return self::identity()['displayName'] ?? null;
    }

    /**
     * Liefert die Rollen der aktuellen Auth-Identität.
     */
    public static function roles(): array
    {
        return self::identity()['roles'] ?? [];
    }

    /**
     * Prüft, ob die aktuelle Auth-Identität eine bestimmte Rolle trägt.
     */
    public static function hasRole(string $role): bool
    {
        $role = trim($role);

        if ($role === '') {
            throw new InvalidArgumentException(
                'Auth::hasRole(): Rolle darf nicht leer sein.'
            );
        }

        return in_array(
            $role,
            self::roles(),
            true
        );
    }

    /**
    * Ersetzt die Rollen der aktuellen Auth-Identität vollständig.
    */
    public static function setRoles(array $roles): void
    {
        $identity = self::requireIdentity('Auth::setRoles()');
        $roles = self::normalizeList($roles, 'roles');

        if ($identity['roles'] === $roles) {
            return;
        }

        $identity['roles'] = $roles;
        self::storeIdentity($identity);
    }

    /**
     * Fügt der aktuellen Auth-Identität eine Rolle hinzu.
     */
    public static function addRole(string $role): void
    {
        $identity = self::requireIdentity('Auth::addRole()');
        $role = self::normalizeList([$role], 'roles')[0];

        if (in_array($role, $identity['roles'], true)) {
            return;
        }

        $identity['roles'][] = $role;
        self::storeIdentity($identity);
    }

    /**
     * Entfernt eine Rolle von der aktuellen Auth-Identität.
     */
    public static function removeRole(string $role): void
    {
        $identity = self::requireIdentity('Auth::removeRole()');
        $role = self::normalizeList([$role], 'roles')[0];

        if (!in_array($role, $identity['roles'], true)) {
            return;
        }

        $identity['roles'] = array_values(
            array_filter(
                $identity['roles'],
                static fn(string $current): bool => $current !== $role
            )
        );

        self::storeIdentity($identity);
    }

    /**
     * Liefert die effektiven Fähigkeiten der aktuellen Auth-Identität.
     */
    public static function abilities(): array
    {
        $identity = self::identity();

        if ($identity === null) {
            return [];
        }

        $abilities = $identity['abilities'];

        foreach ($identity['roles'] as $role) {
            $definition = self::roleDefinitions()[$role] ?? null;

            if (!is_array($definition)) {
                continue;
            }

            foreach ($definition['abilities'] ?? [] as $ability) {
                if (!in_array($ability, $abilities, true)) {
                    $abilities[] = $ability;
                }
            }
        }

        return $abilities;
    }

    /**
     * Ersetzt die individuellen Abilities der aktuellen Auth-Identität vollständig.
     */
    public static function setAbilities(array $abilities): void
    {
        $identity = self::requireIdentity('Auth::setAbilities()');
        $abilities = self::normalizeList($abilities, 'abilities');

        if ($identity['abilities'] === $abilities) {
            return;
        }

        $identity['abilities'] = $abilities;
        self::storeIdentity($identity);
    }

    /**
     * Fügt der aktuellen Auth-Identität eine individuelle Ability hinzu.
     */
    public static function grant(string $ability): void
    {
        $identity = self::requireIdentity('Auth::grant()');
        $ability = self::normalizeList([$ability], 'abilities')[0];

        if (in_array($ability, $identity['abilities'], true)) {
            return;
        }

        $identity['abilities'][] = $ability;
        self::storeIdentity($identity);
    }

    /**
     * Entfernt eine individuelle Ability der aktuellen Auth-Identität.
     *
     * Rollenbasierte Abilities bleiben davon unberührt.
     */
    public static function revoke(string $ability): void
    {
        $identity = self::requireIdentity('Auth::revoke()');
        $ability = self::normalizeList([$ability], 'abilities')[0];

        if (!in_array($ability, $identity['abilities'], true)) {
            return;
        }

        $identity['abilities'] = array_values(
            array_filter(
                $identity['abilities'],
                static fn(string $current): bool => $current !== $ability
            )
        );

        self::storeIdentity($identity);
}

    /**
     * Gibt zurück, ob die aktuelle Auth-Identität als Superuser markiert ist.
     */
    public static function isSuperuser(): bool
    {
        $identity = self::identity();

        if ($identity === null) {
            return false;
        }

        if ($identity['superuser']) {
            return true;
        }

        $definitions = self::roleDefinitions();

        foreach ($identity['roles'] as $role) {
            if (($definitions[$role]['superuser'] ?? false) === true) {
                return true;
            }
        }

        return false;
    }

    /**
     * Prüft eine konkrete Fähigkeit; Superuser besitzen bewusst jede Fähigkeit.
     */
    public static function can(string $ability): bool
    {
        $ability = trim($ability);

        if ($ability === '') {
            throw new InvalidArgumentException(
                'Auth::can(): Fähigkeit darf nicht leer sein.'
            );
        }

        if (!self::check()) {
            return false;
        }

        if (self::isSuperuser()) {
            return true;
        }

        return in_array(
            $ability,
            self::abilities(),
            true
        );
    }

    /**
 * Lädt die Rollendefinitionen ausschließlich aus der aktuell wirksamen App.
    */
    private static function roleDefinitions(): array
    {
        static $cache = [];

        $app = self::appKey();

        if (array_key_exists($app, $cache)) {
            return $cache[$app];
        }

        $file =
            ROOT . DIRECTORY_SEPARATOR .
            'apps' . DIRECTORY_SEPARATOR .
            $app . DIRECTORY_SEPARATOR .
            $app . '-roles.ini';

        if (!file_exists($file)) {
            return $cache[$app] = [];
        }

        $definitions = parse_ini_file(
            $file,
            true,
            INI_SCANNER_TYPED
        );

        if (!is_array($definitions)) {
            throw new RuntimeException(
                "Auth: Rollen-Datei konnte nicht gelesen werden: $file"
            );
        }

        foreach ($definitions as $role => &$definition) {
            if (!is_array($definition)) {
                throw new RuntimeException(
                    "Auth: Ungültige Definition der Rolle '$role'."
                );
            }

            $definition['abilities'] = self::normalizeList(
                $definition['abilities'] ?? [],
                "Rolle '$role': abilities"
            );

            $definition['superuser'] =
                ($definition['superuser'] ?? false) === true;
        }

        unset($definition);

        return $cache[$app] = $definitions;
    }

    /**
     * Liest die zentrale, pro App überschreibbare Inaktivitätsfrist in Sekunden.
     * Ungültige Konfiguration führt bewusst zu einem Fehler statt zu unbegrenzten Logins.
     */
    private static function idleTimeout(): int
    {
        $timeout = filter_var(
            Config::get('auth', 'idleTimeout'),
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );

        if ($timeout === false) {
            throw new RuntimeException(
                'Auth: [auth] idleTimeout muss eine positive Ganzzahl sein.'
            );
        }

        return $timeout;
    }

    /**
     * Startet bei tatsächlicher Auth-Nutzung bei Bedarf eine Session, auch wenn der App-Autostart deaktiviert ist.
     */
    private static function ensureSession(): void
    {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            Session::boot();
        }
    }

    /**
     * Liefert den app-isolierten Auth-Container aus der Session robust als Array.
     */
    private static function authState(): array
    {
        $auth = Session::get(self::SESSION_KEY, []);

        return is_array($auth)
            ? $auth
            : [];
    }

    /**
     * Liefert die app-isolierten Rücksprungziele robust als Array.
     */
    private static function intendedState(): array
    {
        $intended = Session::get(self::INTENDED_KEY, []);

        return is_array($intended)
            ? $intended
            : [];
    }

    /**
     * Entfernt ein noch gemerktes Rücksprungziel der angegebenen App.
     */
    private static function forgetIntendedUrl(string $app): void
    {
        $intended = self::intendedState();

        if (!array_key_exists($app, $intended)) {
            return;
        }

        unset($intended[$app]);

        if ($intended === []) {
            Session::remove(self::INTENDED_KEY);
        } else {
            Session::set(self::INTENDED_KEY, $intended);
        }
    }

    /**
     * Liefert die aktuelle Identität oder weist Änderungen ohne Login zurück.
     */
    private static function requireIdentity(string $method): array
    {
        $identity = self::identity();

        if ($identity === null) {
            throw new LogicException(
                "$method: Keine authentifizierte Identität vorhanden."
            );
        }

        return $identity;
    }

    /**
     * Speichert eine veränderte Identität der aktuellen App und erneuert die Session-ID.
     */
    private static function storeIdentity(array $identity): void
    {
        $auth = self::authState();
        $auth[self::appKey()] = $identity;

        Session::set(self::SESSION_KEY, $auth);
        Session::regenerate();
    }

    /**
     * Liefert den Schlüssel der aktuell wirksamen App für die Auth-Isolation.
     */
    private static function appKey(): string
    {
        $app = Backend::app();

        if ($app === null || $app === '') {
            throw new LogicException(
                'Auth kann nur innerhalb einer wirksamen App verwendet werden.'
            );
        }

        return $app;
    }

    /**
     * Prüft ein Rücksprungziel auf einen sicheren internen Pfad.
     */
    private static function normalizeIntendedUrl(string $url): string
    {
        $url = trim($url);

        if (
            $url === ''
            || !str_starts_with($url, '/')
            || str_starts_with($url, '//')
            || str_contains($url, '\\')
            || preg_match('/[\x00-\x1F\x7F]/', $url) === 1
        ) {
            throw new InvalidArgumentException(
                'Auth: Rücksprungziel muss ein gültiger interner Pfad sein.'
            );
        }

        $parts = parse_url($url);

        if (
            $parts === false
            || isset($parts['scheme'])
            || isset($parts['host'])
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['port'])
        ) {
            throw new InvalidArgumentException(
                'Auth: Rücksprungziel darf keine externe URL sein.'
            );
        }

        return $url;
    }

    /**
     * Normalisiert eine skalare User-ID und weist leere String-IDs zurück.
     */
    private static function normalizeId(string|int $id): string|int
    {
        if (is_int($id)) {
            return $id;
        }

        $id = trim($id);

        if ($id === '') {
            throw new InvalidArgumentException(
                'Auth::login(): ID darf nicht leer sein.'
            );
        }

        return $id;
    }

    /**
     * Normalisiert den sichtbaren Namen und weist leere Anzeigenamen zurück.
     */
    private static function normalizeDisplayName(string $displayName): string
    {
        $displayName = trim($displayName);

        if ($displayName === '') {
            throw new InvalidArgumentException(
                'Auth::login(): displayName darf nicht leer sein.'
            );
        }

        return $displayName;
    }

    /**
     * Normalisiert Rollen und Fähigkeiten zu eindeutigen, nicht leeren String-Listen.
     */
    private static function normalizeList(array $values, string $field): array
    {
        $normalized = [];

        foreach ($values as $value) {
            if (!is_string($value)) {
                throw new InvalidArgumentException(
                    "Auth: $field darf nur Strings enthalten."
                );
            }

            $value = trim($value);

            if ($value === '') {
                throw new InvalidArgumentException(
                    "Auth: $field darf keine leeren Werte enthalten."
                );
            }

            if (!in_array($value, $normalized, true)) {
                $normalized[] = $value;
            }
        }

        return $normalized;
    }
}
