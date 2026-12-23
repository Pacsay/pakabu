<?php

final class syncprobe
{
    public const HTTP_METHODS = ['check' => ['POST']];

    /** Testet den unveränderten Service mit eigenem __DIR__ und isolierten Dateien. */
    public function check(string $case): Response
    {
        if (!Config::isDevelopment()) {
            return Response::text('', 404);
        }
        $root = sys_get_temp_dir() . '/pakabu-' . bin2hex(random_bytes(12));
        if (class_exists(SymconSyncService::class, false) || !mkdir($root, 0700)) {
            return Response::text('Keine Testisolation', 500);
        }
        $copy = $root . '/symconsync.service.php';
        $dir = $root . '/states';
        try {
            if (!copy(__DIR__ . '/symconsync.service.php', $copy)) {
                return Response::text('Testkopie fehlgeschlagen', 500);
            }
            require $copy;
            $ok = self::verify($case, $dir . '/energy.json');
            return Response::text($ok ? 'OK' : 'Abweichung: ' . $case, $ok ? 200 : 500);
        } finally {
            foreach ([$dir . '/connections.json', $dir . '/energy.json', $dir . '/energy.lock', $copy] as $file) {
                if (is_file($file)) {
                    unlink($file);
                }
            }
            if (is_dir($dir)) {
                rmdir($dir);
            }
            rmdir($root);
        }
    }

    /** Vergleicht die Rückmeldung und den gespeicherten Zustand je Szenario. */
    private static function verify(string $case, string $file): bool
    {
        $t = time() - 120;
        $first = ['solar'=>[[$t,-2100.5]], 'consumption'=>[[$t,1500]], 'grid'=>[[$t,600.5]]];
        $second = ['battery'=>[[$t,0]], 'ev'=>[[$t,0]]];

        /** Simuliert eine Lieferung mit relativem Erstellungszeitpunkt. */
        $send = static function (array $series, int $offset = 0) use ($t): array {
            return SymconSyncService::receive((object) [
                'version' => 1,
                'timestamp' => $t + $offset,
                'widgets' => (object) ['energy' => (object) $series],
            ]);
        };
        /** Liest den tatsächlich geschriebenen Bestand. */
        $read = static fn(): array => json_decode(file_get_contents($file), true, 16, JSON_THROW_ON_ERROR);

        $connections = dirname($file) . '/connections.json';
        $message = (object) ['version'=>1, 'timestamp'=>$t, 'source'=>'symcon9', 'widgets'=>(object) []];
        $start = time();
        if ($case === 'emptyread') {
            $snapshot = SymconSyncService::hemsSnapshot();
            return $snapshot['timestamp'] >= $start && $snapshot['timestamp'] <= time()
                && json_encode($snapshot['connections'], JSON_THROW_ON_ERROR) === '{}'
                && json_encode($snapshot['widgets']['energy'], JSON_THROW_ON_ERROR) === '{}'
                && !file_exists(dirname($file));
        }
        if ($case === 'partialread') {
            $delivery = clone $message;
            $delivery->source = 'symcon4';
            $delivery->widgets = (object) ['energy'=>(object) $first];
            SymconSyncService::receive($delivery);
            SymconSyncService::receive($message);
            $energy = file_get_contents($file);
            $sources = file_get_contents($connections);
            $json = json_encode(SymconSyncService::hemsSnapshot(), JSON_THROW_ON_ERROR);
            $snapshot = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
            return count($snapshot['widgets']['energy']) === 3
                && count($snapshot['connections']) === 2
                && $snapshot['widgets']['energy'] === json_decode($energy, true, 16, JSON_THROW_ON_ERROR)
                && $snapshot['connections'] === json_decode($sources, true, 16, JSON_THROW_ON_ERROR)
                && file_get_contents($file) === $energy && file_get_contents($connections) === $sources;
        }
        if ($case === 'brokenread') {
            $send($first);
            file_put_contents($file, '{');
            try {
                SymconSyncService::hemsSnapshot();
            } catch (JsonException | RuntimeException) {
                return file_get_contents($file) === '{';
            }
            return false;
        }
        if ($case === 'heartbeat') {
            $result = SymconSyncService::receive($message);
            $state = json_decode(file_get_contents($connections), true, 16, JSON_THROW_ON_ERROR);
            return $result === ['updated'=>0, 'ignored'=>0, 'invalid'=>0]
                && !file_exists($file) && array_keys($state) === ['symcon9']
                && $state['symcon9']['received'] >= $start && $state['symcon9']['received'] <= time();
        }
        if ($case === 'sources') {
            $delivery = clone $message;
            $delivery->source = 'symcon4';
            $delivery->widgets = (object) ['energy'=>(object) ($first + $second)];
            if (SymconSyncService::receive($delivery)['updated'] !== 5) {
                return false;
            }
            $before = file_get_contents($file);
            $state = json_decode(file_get_contents($connections), true, 16, JSON_THROW_ON_ERROR);
            if (array_keys($state) !== ['symcon4'] || $state['symcon4']['received'] < $start) {
                return false;
            }
            $state['symcon4']['received'] = $t;
            file_put_contents($connections, json_encode($state, JSON_THROW_ON_ERROR));
            SymconSyncService::receive($message);
            $after = json_decode(file_get_contents($connections), true, 16, JSON_THROW_ON_ERROR);
            return $before === file_get_contents($file) && $after['symcon4'] === $state['symcon4']
                && $after['symcon9']['received'] >= $start;
        }
        if ($case === 'brokenconnections') {
            SymconSyncService::receive($message);
            $broken = '{"symcon4":{"received":false}}';
            file_put_contents($connections, $broken);
            try {
                SymconSyncService::receive($message);
            } catch (RuntimeException) {
                return file_get_contents($connections) === $broken;
            }
            return false;
        }
        if ($case === 'mixed') {
            $result = $send($first + $second + ['foo'=>[], 'bar'=>[]]);
            return $result === ['updated'=>5, 'ignored'=>2, 'invalid'=>0]
                && array_keys($read()) === array_keys($first + $second);
        }
        if ($case === 'window') {
            $points = [];
            for ($i = 15; $i >= 0; $i--) {
                $points[] = [$t - 60 * $i, $i];
            }
            return $send(['grid'=>$points])['updated'] === 1 && $read()['grid']['data'] === $points;
        }
        if ($send($first) !== ['updated'=>3, 'ignored'=>0, 'invalid'=>0] || file_exists($connections)) {
            return false;
        }
        $before = $read();
        if ($case === 'partial') {
            $result = $send($second, 15);
            $after = $read();
            return $result['updated'] === 2 && count($after) === 5
                && array_intersect_key($after, $first) === $before
                && $after['battery']['timestamp'] === $t + 15
                && $after['ev']['data'] === $second['ev'];
        }
        if ($case === 'invalid') {
            $result = $send(['solar'=>[[$t,-5.5]], 'grid'=>[], 'other'=>[]], 1);
            $after = $read();
            return $result === ['updated'=>1, 'ignored'=>1, 'invalid'=>1]
                && $after['solar']['data'] === [[$t,-5.5]]
                && $after['grid'] === $before['grid'] && count($after) === 3;
        }
        if ($case === 'stale') {
            return $send($first)['ignored'] === 3
                && $send(['grid'=>[[$t-60,1]]], -1)['ignored'] === 1
                && $send(['grid'=>[[$t-60,2]]], 1)['ignored'] === 1
                && $read() === $before;
        }
        if ($case === 'damaged') {
            file_put_contents($file, '{');
            try {
                $send($second, 15);
            } catch (JsonException | RuntimeException) {
                return file_get_contents($file) === '{';
            }
        }
        return false;
    }
}
