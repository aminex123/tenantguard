# TenantGuard for Laravel 12 and 13

Experimental adapter v0.1.1-rc.1. Requires PHP ^8.3, ext-curl, Composer 2
and the local TenantGuard v0.1.1-rc.1 service. Tested with Laravel 12.78.0 and
13.49.0 on PHP 8.4.8. Bind TenantResolver to a server-side identity resolver.
Inject TenantGuard into the controller and call authorize after Gate::authorize
and before using the protected object. ENFORCE throws AuthorizationException
on denial and Unavailable for protocol or transport failures. MONITOR logs
these failures and continues, so it provides no isolation enforcement.

See docs/integration.md in the TenantGuard source distribution for setup,
example code, timeouts and worker guidance. MIT licensed.

Created and maintained by [Amine Ait Bella](https://github.com/aminex123).
