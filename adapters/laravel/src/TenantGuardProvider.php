<?php

declare(strict_types=1);

namespace Dalguard\TenantGuard;

use Illuminate\Support\ServiceProvider;
use Psr\Log\LoggerInterface;

final class TenantGuardProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/tenantguard.php', 'tenantguard');
        $this->app->bind(TenantGuard::class, static function ($app): TenantGuard {
            $config = $app['config']->get('tenantguard');

            return new TenantGuard(
                $app->make(TenantResolver::class),
                $app->make(LoggerInterface::class),
                $config['token'],
                $config['mode'],
                $config['port'],
                $config['connect_ms'],
                $config['timeout_ms'],
            );
        });
    }
}
