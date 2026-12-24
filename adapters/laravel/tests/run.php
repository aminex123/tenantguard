<?php

declare(strict_types=1);

use Dalguard\TenantGuard\{TenantGuard, TenantResolver, Unavailable};
use Illuminate\Auth\Access\AuthorizationException;
use Psr\Log\AbstractLogger;

require (getenv('COMPOSER_VENDOR_DIR') ?: __DIR__.'/../vendor').'/autoload.php';

$framework = Illuminate\Foundation\Application::VERSION;
$major = getenv('TG_TEST_MAJOR');
if ($major && (!str_starts_with($framework, $major.'.')
    || !Composer\InstalledVersions::isInstalled('dalguard/tenantguard'))) {
    throw new RuntimeException("Unexpected consumer installation for Laravel $major");
}
echo "Testing Laravel $framework on PHP ".PHP_VERSION."\n";

function expectFailure(string $class, Closure $call, ?string $reason = null): void
{
    try {
        $call();
    } catch (Throwable $e) {
        if ($e instanceof $class && ($reason === null || $reason === $e->getMessage())) {
            return;
        }
        throw $e;
    }
    throw new RuntimeException("Expected $class");
}

function freePort(): int
{
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    return (int) explode(':', stream_socket_get_name($socket, false))[1];
}

function launch(array $command, int $port, string $token, array $env = []): mixed
{
    if (getenv('TG_TEST_MAJOR')) {
        $env['TG_TEST_MAJOR'] = getenv('TG_TEST_MAJOR');
        $env['COMPOSER_VENDOR_DIR'] = getenv('COMPOSER_VENDOR_DIR');
    }
    $process = proc_open($command, [2 => ['file', '/dev/null', 'a']], $pipes, null, $env + [
        'TENANTGUARD_TOKEN' => $token,
        'TENANTGUARD_ADDR' => "127.0.0.1:$port",
    ]);
    for ($i = 0; $i < 200; ++$i) {
        usleep(10000);
        if (!proc_get_status($process)['running']) {
            break;
        }
        if (@fsockopen('127.0.0.1', $port)) {
            return $process;
        }
    }
    proc_terminate($process);
    proc_close($process);
    throw new RuntimeException('Local test server failed to start');
}

$resolver = new class implements TenantResolver {
    public ?string $id = 'org_100';
    public function current(): ?string { return $this->id; }
};
$log = new class extends AbstractLogger {
    public int $warnings = 0;
    public function log($level, Stringable|string $message, array $context = []): void
    {
        ++$this->warnings;
    }
};
$token = bin2hex(random_bytes(32));
$port = freePort();
$guard = new TenantGuard($resolver, $log, $token, port: $port);
$monitor = new TenantGuard($resolver, $log, $token, 'MONITOR', $port);
expectFailure(InvalidArgumentException::class, fn () => new TenantGuard($resolver, $log, $token, 'off'));
expectFailure(Unavailable::class, fn () => $guard->authorize('invoice', 'org_100', 'read'));
$root = dirname(__DIR__, 3);
$servers = [];
try {
    $servers[] = launch(["$root/bin/tenantguard", 'serve', '--config', "$root/examples/policies/policy.json"], $port, $token);
    $read = fn () => $guard->authorize('invoice', 'org_100', 'read');
    $read();
    $resolver->id = 'org_200';
    expectFailure(AuthorizationException::class, $read);
    $before = $log->warnings;
    $monitor->authorize('invoice', 'org_100', 'read');
    if ($log->warnings !== $before + 1) {
        throw new RuntimeException('Missing monitor warning');
    }
    $resolver->id = null;
    expectFailure(AuthorizationException::class, $read);
    $resolver->id = 'org_100';
    foreach ([null, '', 1] as $owner) {
        expectFailure(AuthorizationException::class, fn () => $guard->authorize('invoice', $owner, 'read'));
    }
    $read();
    if (getenv('BENCHMARK')) {
        $samples = [];
        for ($i = 0; $i < 1000; ++$i) {
            $start = hrtime(true);
            $read();
            $samples[] = (hrtime(true) - $start) / 1000;
        }
        sort($samples);
        printf("PHP loopback us p50 %.2f p95 %.2f p99 %.2f checks/s %.0f\n",
            $samples[499], $samples[949], $samples[989], 1e9 / array_sum($samples));
    }
    $mock = freePort();
    $servers[] = launch([PHP_BINARY, '-S', "127.0.0.1:$mock", __DIR__.'/router.php'], $mock, $token);
    $client = new TenantGuard($resolver, $log, $token, 'ENFORCE', $mock, 50, 100);
    foreach (['reordered', 'pretty', 'escaped'] as $action) {
        $client->authorize('invoice', 'org_100', $action);
    }
    expectFailure(AuthorizationException::class, fn () => $client->authorize('invoice', 'org_100', 'deny'));
    foreach ([
        'malformed', 'missing', 'missing_policy', 'missing_reason', 'type', 'numeric', 'null',
        'duplicate', 'duplicate_escape', 'duplicate_reason', 'duplicate_policy',
        'extra', 'conflict', 'large', 'error', 'timeout',
    ] as $action) {
        $reason = in_array($action, ['large', 'error', 'timeout'], true) ? 'transport_error' : 'invalid_response';
        expectFailure(Unavailable::class, fn () => $client->authorize('invoice', 'org_100', $action), $reason);
    }
    require __DIR__.'/lifecycle.php';
    lifecycle($token, $port);
    echo "Adapter and Go integration passed\n";
} finally {
    foreach ($servers as $process) {
        proc_terminate($process);
        proc_close($process);
    }
}
