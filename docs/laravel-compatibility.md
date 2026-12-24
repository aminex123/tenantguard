# Laravel adapter compatibility audit

## Review before widening the dependency constraints

The original package required Illuminate Auth and Support 13 exclusively. Laravel's framework package replaces these components at its own version, so a 12.x framework cannot satisfy either 13.x constraint. The development framework constraint also prevented testing 12.x in the adapter checkout. Consumer installations ignore the adapter's development requirements and lock file.

Review of the runtime, examples, Composer metadata and test harness identified no Laravel 13-only API in the adapter. This finding alone does not establish compatibility.

| Area | API and compatibility considerations |
|---|---|
| Discovery and registration | Composer extra.laravel.providers names TenantGuardProvider. The provider extends Illuminate Support ServiceProvider, implements register and merges package defaults via mergeConfigFrom. The original fixture manually registered the provider, leaving discovery untested. |
| Container and configuration | A transient bind closure reads the config repository at resolution and calls make for the application-defined TenantResolver and PSR LoggerInterface. The config file uses env. Cached config must be rebuilt after changes. |
| Identity and logging | TenantResolver is a package interface. The example consults Auth::user on every call. No user, request or tenant is stored on the guard. The application must reset authentication and avoid a resolver holding stale identity. PSR-3 warning logging uses bounded reason and mode fields. |
| Authorization and exceptions | Illuminate Auth Access AuthorizationException represents denial. Unavailable extends RuntimeException and the host maps it to 503. The example calls Gate::authorize first. MONITOR only catches the adapter's authorization and service failures. |
| Test harness | Foundation Application::configure, HTTP kernel bootstrap, withExceptions, GenericUser, facades, SQLite query builder and Filesystem are framework test dependencies. Reusing the kernel with explicit guard resets exercises sequential identity changes, without simulating a production worker manager. |
| Other dependencies | PHP ^8.3, ext-curl and psr/log ^3.0 are shared runtime requirements. PHPStan ^2.1 and ext-pdo_sqlite are development requirements. The cURL transport, strict JSON validation and v1 protocol use no framework HTTP APIs. |

Relevant Laravel 12 references include [package discovery and configuration](https://laravel.com/docs/12.x/packages), [container bindings](https://laravel.com/docs/12.x/container), [authorization](https://laravel.com/docs/12.x/authorization) and [exception rendering](https://laravel.com/docs/12.x/errors).

## Verification of v0.1.1-rc.1

Two fresh path consumers resolved the following versions on PHP 8.4.8 with Composer 2.8.9. The declared minimum remains PHP 8.3. No Composer platform checks were disabled.

| Framework | PSR Log | PHPStan | Result |
|---|---|---|---|
| Laravel 12.78.0 | 3.0.2 | 2.4.1 | Passed |
| Laravel 13.49.0 | 3.0.2 | 2.4.1 | Passed |

Each consumer had its own Composer manifest, lock and vendor tree. The application bootstrapped from installed package metadata without explicitly registering TenantGuardProvider. The suite verified registration, configuration defaults, a transient guard, application resolver binding and the actual loaded framework major. Platform checks, dependency audits and PHPStan level 6 passed.

Each version exercised the Go v0.1.1-rc.1 service over loopback. An isolated SQLite fixture covered matching and mismatched owners, absent tenant context, empty ownership, application Gate denial, ENFORCE and MONITOR, unavailable service, allowed and rejected mutations, and database integrity. Eight concurrent reads across two PHP server processes checked both status and the owner returned on success. Four requests reused one HTTP kernel. Direct client tests also covered null ownership, invalid types and warning logs. A controlled HTTP responder supplied malformed decisions and delayed responses for the negative transport tests.

These checks do not cover every patch, the PHP 8.3 runtime, an application with cached configuration, Octane or queue workers. See [contributor instructions](../CONTRIBUTING.md) for independent reproduction.
