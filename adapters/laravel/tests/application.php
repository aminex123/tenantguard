<?php

declare(strict_types=1);

use Dalguard\TenantGuard\{TenantGuard, TenantGuardProvider, TenantResolver, Unavailable};
use Illuminate\Auth\GenericUser;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, DB, Gate, Route};

require_once (getenv('COMPOSER_VENDOR_DIR') ?: __DIR__.'/../vendor').'/autoload.php';
require_once __DIR__.'/../../../examples/laravel/OrganizationResolver.php';

function testKernel(string $base, string $token, int $port, string $mode): Kernel
{
    $app = Application::configure(basePath: $base)
        // Root-package tests need manual registration. Consumer tests must discover it.
        ->withProviders(getenv('TG_TEST_MAJOR') ? [] : [TenantGuardProvider::class])
        ->withExceptions(function ($exceptions) {
            $exceptions->render(fn (Unavailable $e) => response('Unavailable', 503));
        })->create();
    $app->instance('request', Request::create('/'));
    $kernel = $app->make(Kernel::class);
    $kernel->bootstrap();
    if (!$app->getProvider(TenantGuardProvider::class) || !$app->bound(TenantGuard::class)
        || config('tenantguard.mode') !== 'ENFORCE' || config('tenantguard.connect_ms') !== 50
        || config('tenantguard.timeout_ms') !== 200) {
        throw new RuntimeException('Provider or configuration defaults missing');
    }
    config([
        'app.key' => 'base64:'.base64_encode(random_bytes(32)),
        'database.default' => 'fixture',
        'database.connections.fixture' => ['driver' => 'sqlite', 'database' => $base.'/fixture.sqlite'],
        'session.driver' => 'array',
        'cache.default' => 'array',
        'tenantguard.token' => $token,
        'tenantguard.port' => $port,
        'tenantguard.mode' => $mode,
    ]);
    $app->bind(TenantResolver::class, App\Security\OrganizationResolver::class);
    if (!$app->make(TenantResolver::class) instanceof App\Security\OrganizationResolver
        || $app->make(TenantGuard::class) === $app->make(TenantGuard::class)) {
        throw new RuntimeException('Unexpected resolver or shared guard');
    }
    Gate::define('invoice', fn (GenericUser $user) => $user->permitted === 1);

    Route::match(['GET', 'POST', 'PATCH', 'DELETE'], '/invoices/{id}',
        function (Request $request, TenantGuard $guard, string $id) {
            // Authenticate against the fixture on every request, including reused kernels.
            Auth::forgetGuards();
            $user = DB::table('users')->where('credential', $request->bearerToken())->first();
            abort_unless($user, 401);
            Auth::setUser(new GenericUser((array) $user));
            Gate::authorize('invoice');

            $action = match ($request->method()) {
                'GET' => 'read', 'POST' => 'create', 'PATCH' => 'update', 'DELETE' => 'delete',
            };
            $invoices = DB::table('invoices')->where('id', $id);
            // POST targets an existing organization. Resolve it from storage.
            $owner = $action === 'create'
                ? DB::table('organizations')->where('id', $id)->value('id')
                : $invoices->value('organization_id');
            abort_if($owner === null, 404);
            $guard->authorize('invoice', $owner, $action);

            match ($action) {
                'create' => DB::table('invoices')->insert(['organization_id' => $owner, 'amount' => 100]),
                'update' => $invoices->update(['amount' => 200]),
                'delete' => $invoices->delete(),
                'read' => null,
            };

            return response()->json(['owner' => $owner]);
        });

    return $kernel;
}

if (PHP_SAPI === 'cli-server') {
    $kernel = testKernel(getenv('FIXTURE_ROOT'), getenv('TENANTGUARD_TOKEN'),
        (int) getenv('ENGINE_PORT'), getenv('FIXTURE_MODE'));
    $request = Request::capture();
    $response = $kernel->handle($request);
    $response->send();
    $kernel->terminate($request, $response);
}
