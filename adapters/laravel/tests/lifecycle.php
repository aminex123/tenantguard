<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Filesystem\Filesystem;

require_once __DIR__.'/application.php';

function lifecycle(string $token, int $port): void
{
    $base = sys_get_temp_dir().'/tenantguard-'.bin2hex(random_bytes(12));
    mkdir($base, 0700);
    mkdir($base.'/bootstrap/cache', 0700, true);
    $servers = [];
    try {
        $db = new PDO('sqlite:'.$base.'/fixture.sqlite');
        $db->exec("CREATE TABLE organizations(id TEXT PRIMARY KEY);
            CREATE TABLE users(id INTEGER PRIMARY KEY, organization_id TEXT, permitted INTEGER, credential TEXT);
            CREATE TABLE invoices(id INTEGER PRIMARY KEY, organization_id TEXT, amount INTEGER);
            INSERT INTO organizations VALUES ('org_a'), ('org_b');
            INSERT INTO invoices VALUES (1,'org_a',10),(2,'org_b',20),(3,'',30)");
        $insert = $db->prepare('INSERT INTO users(organization_id, permitted, credential) VALUES (?, ?, ?)');
        $credentials = [];
        foreach (['a' => 'org_a', 'b' => 'org_b', 'blocked' => 'org_a', 'missing' => null] as $who => $org) {
            $credentials[$who] = bin2hex(random_bytes(24));
            $insert->execute([$org, (int) ($who !== 'blocked'), $credentials[$who]]);
        }
        $start = function (string $mode, int $engine) use (&$servers, $base, $token): int {
            $http = freePort();
            $servers[] = launch([PHP_BINARY, '-S', "127.0.0.1:$http", __DIR__.'/application.php'],
                $http, $token, ['FIXTURE_ROOT' => $base, 'ENGINE_PORT' => $engine, 'FIXTURE_MODE' => $mode]);

            return $http;
        };
        $snapshot = fn () => $db->query('SELECT * FROM invoices ORDER BY id')->fetchAll(PDO::FETCH_ASSOC);
        $check = function (int $http, string $who, string $method, string $id, int $expected)
            use ($snapshot, $credentials): void {
            $before = $snapshot();
            $curl = curl_init("http://127.0.0.1:$http/invoices/$id");
            curl_setopt_array($curl, [
                CURLOPT_PROXY => '', CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 5, CURLOPT_HTTPHEADER => ['Accept: application/json',
                    'Authorization: Bearer '.$credentials[$who]],
            ]);
            $body = curl_exec($curl);
            $actual = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
            if ($actual !== $expected || ($actual === 200 && !isset(json_decode($body, true)['owner']))) {
                throw new RuntimeException("$who $method $id expected $expected, got $actual");
            }
            if ($actual >= 400 && (str_contains($body, 'org_a') || str_contains($body, 'org_b')
                || str_contains($body, '"amount"') || str_contains($body, '"owner"'))) {
                throw new RuntimeException('Rejected operation exposed invoice data');
            }
            if ($method !== 'GET' && ($snapshot() === $before) !== ($expected !== 200)) {
                throw new RuntimeException("Unexpected database state after $method");
            }
        };

        $http = $start('ENFORCE', $port);
        $check($http, 'a', 'GET', '1', 200);
        $check($http, 'b', 'GET', '1', 403);
        $check($http, 'b', 'GET', '2', 200);
        $check($http, 'blocked', 'GET', '1', 403);
        $check($http, 'missing', 'GET', '1', 403);
        $check($http, 'a', 'GET', '3', 403);
        concurrentReads($http, $start('ENFORCE', $port), $credentials);
        foreach (['POST' => 'org_b', 'PATCH' => '2', 'DELETE' => '2'] as $method => $id) {
            $check($http, 'a', $method, $id, 403);
            $check($http, 'b', $method, $id, 200);
        }
        $monitor = $start('MONITOR', $port);
        $check($monitor, 'b', 'GET', '1', 200);
        $check($monitor, 'blocked', 'GET', '1', 403);
        $check($monitor, 'blocked', 'PATCH', '1', 403);
        $check($start('MONITOR', freePort()), 'a', 'GET', '1', 200);
        $offline = $start('ENFORCE', freePort());
        $check($offline, 'a', 'PATCH', '1', 503);

        $kernel = testKernel($base, $token, $port, 'ENFORCE');
        foreach (['a', 'b', 'missing', 'a'] as $who) {
            $request = Request::create('/invoices/1', 'GET', server: [
                'HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$credentials[$who],
            ]);
            $response = $kernel->handle($request);
            $kernel->terminate($request, $response);
            if ($response->getStatusCode() !== ($who === 'a' ? 200 : 403)) {
                throw new RuntimeException("Reused kernel failed for $who");
            }
        }
        echo "Laravel HTTP, SQLite mutation checks and reused kernel passed\n";
    } finally {
        foreach ($servers as $process) {
            proc_terminate($process);
            proc_close($process);
        }
        (new Filesystem())->deleteDirectory($base);
    }
}

// Separate PHP servers avoid serializing the requests in one CLI server.
function concurrentReads(int $first, int $second, array $credentials): void
{
    $multi = curl_multi_init();
    $requests = [];
    foreach ([$first, $second] as $port) {
        foreach (['a', 'b'] as $who) {
            foreach ([1, 2] as $id) {
                $curl = curl_init("http://127.0.0.1:$port/invoices/$id");
                curl_setopt_array($curl, [
                    CURLOPT_PROXY => '', CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5,
                    CURLOPT_HTTPHEADER => ['Accept: application/json', 'Authorization: Bearer '.$credentials[$who]],
                ]);
                curl_multi_add_handle($multi, $curl);
                $requests[] = [$curl, $who, $id];
            }
        }
    }
    do {
        if (curl_multi_exec($multi, $running) !== CURLM_OK) {
            throw new RuntimeException('Concurrent HTTP transport failed');
        }
        if ($running) {
            curl_multi_select($multi);
        }
    } while ($running);

    foreach ($requests as [$curl, $who, $id]) {
        $expected = ($who === 'a' ? 1 : 2) === $id ? 200 : 403;
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $body = json_decode(curl_multi_getcontent($curl), true);
        if ($status !== $expected || ($status === 200 && ($body['owner'] ?? null) !== 'org_'.$who)) {
            throw new RuntimeException("Concurrent authorization failed for $who on $id ($status)");
        }
        curl_multi_remove_handle($multi, $curl);
    }
    echo "Concurrent Laravel requests passed\n";
}
