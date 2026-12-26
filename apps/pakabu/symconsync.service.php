<?php

final class SymconSyncService
{
    private const SOURCES = ['symcon4', 'symcon9'];
    private const SERIES = ['solar', 'consumption', 'grid', 'battery', 'ev'];
    private const DIRECTORY = __DIR__ . '/states';

    /** Prüft die gemeinsame Hülle und übernimmt das Energie-Widget nur als Einheit. */
    public static function receive(mixed $payload): array
    {
        $now = time();
        $timestamp = $payload->timestamp ?? null;
        $widgets = $payload->widgets ?? null;
        if (($payload->version ?? null) !== 1 || !is_int($timestamp)
            || $timestamp <= 0 || $timestamp > $now + 60
            || !($widgets instanceof stdClass)) {
            throw new InvalidArgumentException();
        }

        // Bestehende v1-Anfragen ohne Quelle aktualisieren nur Messwerte.
        $source = $payload->source ?? null;
        if (property_exists($payload, 'source') && !in_array($source, self::SOURCES, true)) {
            throw new InvalidArgumentException();
        }

        $counts = ['updated' => 0, 'ignored' => 0, 'invalid' => 0];
        $updates = [];
        $battery = null;
        foreach ($widgets as $widget => $series) {
            if ($widget === 'battery') {
                if (self::validBattery($series)) {
                    $battery = [
                        'timestamp' => $timestamp,
                        'soc' => $series->soc,
                        'watts' => $series->watts,
                        'targetSoc' => $series->targetSoc ?? null,
                        'remainingMinutes' => $series->remainingMinutes ?? null,
                    ];
                } else {
                    $counts['invalid']++;
                }
                continue;
            }
            if ($widget !== 'energy') {
                $counts['ignored']++;
                continue;
            }
            if (!($series instanceof stdClass)) {
                throw new InvalidArgumentException();
            }
            foreach ($series as $name => $data) {
                if (!in_array($name, self::SERIES, true)) {
                    $counts['ignored']++;
                } elseif (!self::validSeries($data, $timestamp, true)) {
                    $counts['invalid']++;
                } else {
                    $updates[$name] = $data;
                }
            }
        }

        // Alle fünf Reihen müssen aus derselben Lieferung kommen.
        $ends = array_map(static fn(array $points): int => $points[array_key_last($points)][0], $updates);
        if (count($updates) !== count(self::SERIES) || count(array_unique($ends)) !== 1) {
            $counts['ignored'] += count($updates);
            $updates = [];
        }

        $pending = count($updates) + (int) ($battery !== null);
        if ($pending || $source !== null) {
            $counts['updated'] = self::persist($updates, $timestamp, $source, $battery);
            $counts['ignored'] += $pending - $counts['updated'];
        }
        return $counts;
    }

    /** Liest den letzten gemeinsamen Stand ohne Schreibzugriff. */
    public static function hemsSnapshot(): array
    {
        $path = self::DIRECTORY . '/energy.lock';
        $lock = is_file($path) ? @fopen($path, 'r') : null;
        if ($lock === false) {
            throw new RuntimeException();
        }

        try {
            if ($lock !== null && !@flock($lock, LOCK_SH)) {
                throw new RuntimeException();
            }
            $energy = self::readEnergy(self::DIRECTORY . '/energy.json');
            $connections = self::readConnections(self::DIRECTORY . '/connections.json');

            $widgets = ['energy' => (object) self::energyWindow($energy)];
            $battery = self::readBattery();
            if ($battery !== null) {
                $widgets['battery'] = $battery;
            }

            $sources = [];
            foreach ($connections as $name => $entry) {
                $sources[$name] = ['received' => $entry->received];
            }

            return [
                'timestamp' => time(),
                'connections' => (object) $sources,
                'widgets' => $widgets,
            ];
        } finally {
            if ($lock !== null) {
                fclose($lock);
            }
        }
    }

    /** Auch ältere, versetzte Bestände nur bis zur letzten gemeinsamen Minute anzeigen. */
    private static function energyWindow(array $energy): array
    {
        $values = [];
        $common = null;
        foreach (self::SERIES as $name) {
            $values[$name] = array_column($energy[$name]->data ?? [], 1, 0);
            $common = $common === null ? $values[$name] : array_intersect_key($common, $values[$name]);
        }
        $times = array_filter(array_keys($common), static fn(int $t): bool => $t % 60 === 0);
        if (!$times) {
            return [];
        }
        $end = max($times);
        $start = $end - 900;
        $result = ['window' => ['start' => $start, 'end' => $end]];
        foreach ($values as $name => $points) {
            $data = [];
            for ($t = $start; $t <= $end; $t += 60) {
                $data[] = [$t, $points[$t] ?? null];
            }
            $result[$name] = [
                'timestamp' => $energy[$name]->timestamp,
                'received' => $energy[$name]->received,
                'data' => $data,
            ];
        }
        return $result;
    }

    /** Akzeptiert aufsteigende Zeit-Wert-Paare, auch bei fehlenden Minuten. */
    private static function validSeries(mixed $data, int $timestamp, bool $incoming = false): bool
    {
        if (!is_array($data) || $data === [] || count($data) > 16) {
            return false;
        }
        $previous = 0;
        foreach ($data as $point) {
            if (!is_array($point) || count($point) !== 2) {
                return false;
            }
            [$time, $value] = $point;
            if (!is_int($time) || $time <= $previous || $time > $timestamp
                || ($incoming && $time % 60 !== 0)
                || (!is_int($value) && !is_float($value)) || !is_finite($value)) {
                return false;
            }
            $previous = $time;
        }
        return $previous - $data[0][0] <= 900;
    }

    /** Istwerte sind Pflicht, die Ladeplanung darf zeitweise fehlen. */
    private static function validBattery(mixed $value): bool
    {
        $soc = $value->soc ?? null;
        $target = $value->targetSoc ?? null;
        $minutes = $value->remainingMinutes ?? null;
        return (is_int($soc) || is_float($soc)) && $soc >= 0 && $soc <= 100
            && is_int($value->watts ?? null)
            && ($target === null || (is_int($target) && $target >= 0 && $target <= 100))
            && ($minutes === null || (is_int($minutes) && $minutes >= 0));
    }

    /** Eine unlesbare Batteriedatei soll den Energieverlauf nicht unterbrechen. */
    private static function readBattery(): ?object
    {
        try {
            $value = (object) self::readState(self::DIRECTORY . '/battery.json');
        } catch (RuntimeException | JsonException) {
            return null;
        }
        return is_int($value->timestamp ?? null) && self::validBattery($value) ? $value : null;
    }

    /** Sperrt den gesamten Lese-/Änderungszyklus für beide Symcon-Installationen. */
    private static function persist(array $updates, int $timestamp, ?string $source, ?array $battery): int
    {
        $dir = self::DIRECTORY;
        if (!is_dir($dir) && !@mkdir($dir, 0750) && !is_dir($dir)) {
            throw new RuntimeException();
        }
        $lock = @fopen($dir . '/energy.lock', 'c');
        if ($lock === false) {
            throw new RuntimeException();
        }
        try {
            if (!@flock($lock, LOCK_EX)) {
                throw new RuntimeException();
            }
            $file = $dir . '/connections.json';
            $connections = $source === null ? [] : self::readConnections($file);
            $received = time();
            $updated = $updates === [] ? 0 : self::replaceEnergy($updates, $timestamp, $received);
            if ($battery !== null && $timestamp > (self::readBattery()?->timestamp ?? 0)) {
                self::save(self::DIRECTORY . '/battery.json', $battery);
                $updated++;
            }
            if ($source !== null) {
                $connections[$source] = ['received' => $received];
                self::save($file, $connections);
            }
            return $updated;
        } finally {
            fclose($lock);
        }
    }

    /** Bei verspäteter Lieferung bleibt das gesamte bisherige Widget erhalten. */
    private static function replaceEnergy(array $updates, int $timestamp, int $received): int
    {
        $file = self::DIRECTORY . '/energy.json';
        $old = self::readEnergy($file);
        $state = [];
        foreach ($updates as $name => $data) {
            $entry = $old[$name] ?? null;
            if ($entry !== null && ($timestamp <= $entry->timestamp
                || $data[array_key_last($data)][0] < $entry->data[array_key_last($entry->data)][0])) {
                return 0;
            }
            $state[$name] = ['timestamp' => $timestamp, 'received' => $received, 'data' => $data];
        }
        self::save($file, $state);
        return count($state);
    }

    /** Verhindert, dass eine beschädigte Datei als leerer Erstbestand überschrieben wird. */
    private static function readState(string $file): array
    {
        if (!file_exists($file)) {
            return [];
        }
        $json = @file_get_contents($file);
        if ($json === false) {
            throw new RuntimeException();
        }
        $state = json_decode($json, false, 16, JSON_THROW_ON_ERROR);
        if (!($state instanceof stdClass)) {
            throw new RuntimeException();
        }
        return (array) $state;
    }

    /** Prüft die gespeicherten Empfangszeiten vor dem Ergänzen einer Quelle. */
    private static function readConnections(string $file): array
    {
        $state = self::readState($file);
        foreach ($state as $name => $entry) {
            if (!in_array($name, self::SOURCES, true)
                || !is_int($entry->received ?? null) || $entry->received <= 0) {
                throw new RuntimeException();
            }
        }
        return $state;
    }

    /** Prüft alle bereits gespeicherten Messreihen. */
    private static function readEnergy(string $file): array
    {
        $state = self::readState($file);
        foreach ($state as $name => $entry) {
            if (!in_array($name, self::SERIES, true)
                || !is_int($entry->timestamp ?? null) || !is_int($entry->received ?? null)
                || !self::validSeries($entry->data ?? null, $entry->timestamp)) {
                throw new RuntimeException();
            }
        }
        return $state;
    }

    /** Ersetzt die Datei erst nach vollständigem Schreiben im selben Verzeichnis. */
    private static function save(string $file, array $state): void
    {
        $json = json_encode($state, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
        $temp = @tempnam(self::DIRECTORY, 'sync-');
        if ($temp === false) {
            throw new RuntimeException();
        }
        try {
            if (realpath(dirname($temp)) !== realpath(self::DIRECTORY)
                || @file_put_contents($temp, $json) !== strlen($json)
                || !@rename($temp, $file)) {
                throw new RuntimeException();
            }
        } finally {
            if (is_file($temp)) {
                @unlink($temp);
            }
        }
    }
}
