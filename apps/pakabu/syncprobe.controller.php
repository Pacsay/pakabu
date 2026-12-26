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
            foreach ([$dir . '/battery.json', $dir . '/connections.json', $dir . '/energy.json', $dir . '/energy.lock', $copy] as $file) {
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
        $t = intdiv(time(), 60) * 60 - 180;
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
        if ($case === 'batteryplan') {
            $message->source = 'symcon4';
            $message->widgets->battery = (object) [
                'soc' => 74, 'watts' => 1743, 'targetSoc' => 81, 'remainingMinutes' => 65,
            ];
            $sent = SymconSyncService::receive($message);
            $plan = SymconSyncService::hemsSnapshot()['widgets']['battery'];
            $message->timestamp++;
            $message->widgets->battery->targetSoc = 101;
            $invalid = SymconSyncService::receive($message);
            $message->widgets->battery->targetSoc = null;
            $message->widgets->battery->remainingMinutes = -1;
            $invalidMinutes = SymconSyncService::receive($message);
            $message->widgets->battery->remainingMinutes = 0;
            $night = SymconSyncService::receive($message);
            $nightPlan = SymconSyncService::hemsSnapshot()['widgets']['battery'];
            return $sent['updated'] === 1 && $plan->targetSoc === 81 && $plan->remainingMinutes === 65
                && $invalid['invalid'] === 1 && $invalidMinutes['invalid'] === 1 && $night['updated'] === 1
                && $nightPlan->targetSoc === null && $nightPlan->remainingMinutes === 0;
        }
        if ($case === 'battery') {
            $message->source = 'symcon4';
            $message->widgets->energy = (object) ($first + $second);
            $message->widgets->battery = (object) ['soc' => 80.5, 'watts' => -1800];
            $sent = SymconSyncService::receive($message);
            $message->timestamp++;
            $message->widgets->battery->soc = 101;
            $invalid = SymconSyncService::receive($message);
            unset($message->widgets->energy);
            $message->timestamp = $t - 1;
            $message->widgets->battery->soc = 0;
            $old = SymconSyncService::receive($message);
            $battery = SymconSyncService::hemsSnapshot()['widgets']['battery'];
            return $sent['updated'] === 6 && $invalid['invalid'] === 1 && $invalid['updated'] === 5
                && $old['ignored'] === 1 && $battery->soc === 80.5 && $battery->watts === -1800;
        }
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
            $delivery->widgets = (object) ['energy'=>(object) ($first + $second)];
            SymconSyncService::receive($delivery);
            SymconSyncService::receive($message);
            $old = $read();
            unset($old['ev']);
            file_put_contents($file, json_encode($old, JSON_THROW_ON_ERROR));
            $energy = file_get_contents($file);
            $sources = file_get_contents($connections);
            $json = json_encode(SymconSyncService::hemsSnapshot(), JSON_THROW_ON_ERROR);
            $snapshot = json_decode($json, true, 16, JSON_THROW_ON_ERROR);
            return $snapshot['widgets']['energy'] === []
                && count($snapshot['connections']) === 2
                && $snapshot['connections'] === json_decode($sources, true, 16, JSON_THROW_ON_ERROR)
                && file_get_contents($file) === $energy && file_get_contents($connections) === $sources;
        }
        if ($case === 'brokenread') {
            $send($first + $second);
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
            $send(['grid'=>$points] + $first + $second);
            $view = (array) SymconSyncService::hemsSnapshot()['widgets']['energy'];
            return $view['grid']['data'] === $points && $view['window']['start'] === $t - 900
                && $view['ev']['data'][14] === [$t-60, null] && $view['ev']['data'][15] === [$t,0];
        }
        $all = $first + $second;
        if ($send($all) !== ['updated'=>5, 'ignored'=>0, 'invalid'=>0] || file_exists($connections)) {
            return false;
        }
        $before = $read();
        if ($case === 'partial') {
            return $send($first, 15)['ignored'] === 3 && $send($second, 16)['ignored'] === 2
                && $read() === $before;
        }
        if ($case === 'invalid') {
            $result = $send(['solar'=>[[$t,-5.5]], 'grid'=>[], 'other'=>[]] + $all, 1);
            return $result === ['updated'=>0, 'ignored'=>5, 'invalid'=>1] && $read() === $before;
        }
        if ($case === 'stale') {
            $past = array_fill_keys(array_keys($all), [[$t-60,1]]);
            return $send($all)['ignored'] === 5 && $send($past, 1)['ignored'] === 5 && $read() === $before;
        }
        if ($case === 'offset') {
            $next = array_fill_keys(array_keys($all), [[$t+60,42]]);
            return $send($first + $next, 63)['ignored'] === 5 && $read() === $before
                && $send($next, 65)['updated'] === 5 && $read()['solar']['data'] === $next['solar'];
        }
        if ($case === 'minute') {
            $result = $send(['grid'=>[[$t+1, 8]]] + $all, 14);
            return $result['invalid'] === 1 && $read() === $before;
        }
        if ($case === 'correct') {
            return $send(['grid'=>[[$t, 0]]] + $all, 17)['updated'] === 5
                && $read()['grid']['data'] === [[$t,0]];
        }
        if ($case === 'damaged') {
            file_put_contents($file, '{');
            try {
                $send($all, 15);
            } catch (JsonException | RuntimeException) {
                return file_get_contents($file) === '{';
            }
        }
        return false;
    }
}
