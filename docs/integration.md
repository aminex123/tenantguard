# Laravel 12 and 13 integration

The v0.1.1 adapter candidate was tested with Laravel 12.78.0 and 13.49.0 on PHP 8.4.8. Both use the same provider, resolver, exceptions and v1 HTTP contract with the Go v0.1.1-rc.1 service. See the [compatibility audit](laravel-compatibility.md).

Use PHP ^8.3 with ext-curl and Composer 2. A Laravel 12 installation running PHP 8.2 does not meet the adapter minimum. Keep the application's Laravel major constraint in place. The adapter's development lock is not part of consumer resolution.

## Local installation

The candidate is unpublished. The path repository below uses the local source. From an existing Laravel app set TG_ROOT to the absolute path of this source tree and run

```sh
composer config repositories.tenantguard path "$TG_ROOT/adapters/laravel"
composer require 'dalguard/tenantguard:@dev'
mkdir -p app/Security
cp "$TG_ROOT/examples/laravel/OrganizationResolver.php" app/Security/
cp "$TG_ROOT/examples/laravel/InvoiceController.php" app/Http/Controllers/
```

Use a disposable application for the example. Check for file conflicts before copying. Package discovery registers TenantGuardProvider. When discovery is disabled add `Dalguard\TenantGuard\TenantGuardProvider::class` to bootstrap/providers.php. In AppServiceProvider::register bind the interface

```php
$this->app->bind(
    \Dalguard\TenantGuard\TenantResolver::class,
    \App\Security\OrganizationResolver::class,
);
```

The example assumes authenticated members belonging to one organization, an Invoice model with string organization_id and total_cents, and an existing view policy. For a minimal demonstration in AppServiceProvider::boot, when no view policy already exists, define

```php
\Illuminate\Support\Facades\Gate::define('view',
    static function (\App\Models\User $member, \App\Models\Invoice $invoice): bool {
        return $member->can_view_invoices === true
            && is_string($member->organization_id)
            && $member->organization_id === $invoice->organization_id;
    }
);
```

Cast can_view_invoices to boolean. Register this route in routes/web.php

```php
\Illuminate\Support\Facades\Route::get(
    '/invoices/{invoice}',
    [\App\Http\Controllers\InvoiceController::class, 'show']
)->middleware('auth');
```

A permitted member of org_100 may see invoice A owned by org_100. Invoice B belonging to org_200 fails the Gate first. With the same Gate permission, removing the invoice read rule also denies A in ENFORCE. The controller returns only selected fields. Scope model binding itself to avoid revealing object existence. Multi-organization applications must verify current membership for the selected organization on each request.

## Operation

Start the native or Compose service as in the README. Configure the app process with the same TENANTGUARD_TOKEN. Keep it outside source control. Reload cached Laravel configuration and restart workers after changes.

| Environment | Default | Meaning |
|---|---|---|
| TENANTGUARD_MODE | ENFORCE | Exact ENFORCE or MONITOR |
| TENANTGUARD_PORT | 8787 | IPv4 loopback only |
| TENANTGUARD_CONNECT_MS | 50 | Connection deadline, at least 1 |
| TENANTGUARD_TIMEOUT_MS | 200 | Total deadline, between connect deadline and 5000 |

No redirects, proxy or retries. PHP must share host loopback with the native listener or published Docker port. A separate application container has its own loopback and is unsupported.

ENFORCE throws Illuminate AuthorizationException (normally 403) for denial or missing context. Unavailable represents transport, non-200 or invalid reply. Map it to a generic 503, as in the example. MONITOR warns and continues on either outcome. It cannot prevent unauthorized access. Never catch these exceptions and return protected data in enforcement mode. Keep resolvers stateless. Do not capture a request or user in a long-lived service.

## Applying the invariant

- For reads, authorize before serialization, eager relationship exposure or cache return. Tenant-scope cache keys.
- For create, select the intended organization from verified membership, authorize create and persist that exact ID. Exclude ownership from mass assignment.
- For update and delete, load the current owner and check the specific action. Include that owner in the write predicate and verify affected rows. Prevent changes to ownership through ordinary updates.
- For collections, counts and exports, apply tenant predicates to every joined source before querying. Recheck export authority when a job executes and before download. A single matching row proves nothing about the rest.
- Keep cross-tenant administration and transfers outside this protocol. Use separately reviewed authorization and audit procedures.

These query and transaction controls belong to the host. The adapter does not intercept Eloquent.
