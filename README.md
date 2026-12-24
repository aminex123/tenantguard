# TenantGuard

TenantGuard checks that the authenticated tenant owns a resource before an application reads or changes it. Run the Go engine in process, from the CLI or behind a local HTTP endpoint. **v0.1.1-rc.1 is an experimental prerelease** with an explicit Laravel 12 and 13 adapter.

## The problem

A member of `org_100` has permission to view invoices. They change an invoice ID in a URL and the application loads an invoice owned by `org_200`. A role check alone could expose it. This is a form of broken object level authorization (BOLA), often encountered through an insecure direct object reference (IDOR).

Scope the lookup to the caller's organization first. As defense in depth, check the owner from storage against the tenant from the authenticated session. With the [sample policy](examples/policies/policy.json), TenantGuard returns this decision before the application serializes the invoice.

```json
{"allowed":false,"reason":"tenant_mismatch","policy":"invoice_isolation"}
```

## Architecture

The application is the policy enforcement point (PEP). It invokes the adapter explicitly. The engine is the policy decision point (PDP). It evaluates only the supplied context.

```mermaid
flowchart TD
    Client --> Auth[Host application authenticates user]
    Auth --> Gate{Application permits action?}
    Gate -->|No| Stop[Deny operation]
    Gate -->|Yes| Owner[Resolve trusted tenant and resource owner]
    Owner --> Adapter[TenantGuard adapter in ENFORCE]
    Adapter --> Engine[Go authorization engine]
    Policy[Validated JSON policy] --> Engine
    Engine --> Decision{Valid allow decision?}
    Decision -->|Yes| Use[Perform tenant-scoped operation]
    Decision -->|Denial or failure| Stop
```

Native Laravel policies are usually simpler when one application controls every access path. A common decision protocol can help several languages or services apply the same ownership rule. HTTP adds latency and an availability dependency. See [architecture and alternatives](docs/architecture.md).

## Quick start

Use a POSIX shell in the source root with Go 1.27.5, Make, OpenSSL and curl. The sample rules cover invoices and documents. The default port must be free.

```sh
make build
bin/tenantguard version
policy=examples/policies/policy.json
bin/tenantguard validate --config "$policy"
bin/tenantguard check --config "$policy" --input examples/requests/allow.json
```

The offline check exits 0 for allow, 1 for deny and 2 for invalid input or execution failure. Machine-readable decisions go to stdout. Start the service in the same shell.

```sh
export TENANTGUARD_TOKEN="$(openssl rand -hex 32)"
bin/tenantguard serve --config "$policy" &
pid=$!
url=http://127.0.0.1:8787
curl -fsS --retry 5 --retry-connrefused "$url/healthz"
curl -fsS "$url/readyz"
```

Send both requests. The header goes through stdin to avoid placing the token in curl's arguments.

```sh
for result in allow deny; do
  printf 'Authorization: Bearer %s\n' "$TENANTGUARD_TOKEN" |
    curl -fsS -H @- -H 'Content-Type: application/json' \
      --data-binary "@examples/requests/$result.json" "$url/v1/check"
done
kill -TERM "$pid"
wait "$pid"
unset TENANTGUARD_TOKEN
```

For persistent use, see [native and Docker deployment](docs/deployment.md).

## Reading the response

Both checks return HTTP 200. Inspect the validated decision before proceeding.

**Same tenant**

```json
{"tenant_id":"org_100","resource":{"type":"invoice","tenant_id":"org_100"},"action":"read"}
```
```json
{"allowed":true,"reason":"tenant_match","policy":"invoice_isolation"}
```

**Different tenant**

```json
{"tenant_id":"org_100","resource":{"type":"invoice","tenant_id":"org_200"},"action":"read"}
```
```json
{"allowed":false,"reason":"tenant_mismatch","policy":"invoice_isolation"}
```

| Change to the first request | Outcome |
|---|---|
| Omit the top-level `tenant_id` | HTTP 400 · `{"error":"invalid_request"}` |
| Set `action` to `share` | HTTP 200 · `{"allowed":false,"reason":"unsupported_action","policy":""}` |
| Set resource type to `project` | HTTP 200 · `{"allowed":false,"reason":"no_policy","policy":""}` |
| Stop the service before calling | No decision. ENFORCE raises `Unavailable`. The example controller returns 503. |

Only `read`, `create`, `update`, `delete` and `export` can be configured. The [policy reference](docs/policy-reference.md) covers validation and the [HTTP reference](docs/api-reference.md) lists errors and limits.

## Laravel 12 and 13

The adapter requires PHP ^8.3, ext-curl and Composer 2. It is unpublished on Packagist. From a disposable Laravel app, set `TG_ROOT` to the absolute source directory and install the local package. The existing Composer identifier and PHP namespace are retained for compatibility.

```sh
composer config repositories.tenantguard path "$TG_ROOT/adapters/laravel"
composer require 'dalguard/tenantguard:@dev'
```

Copy the [resolver](examples/laravel/OrganizationResolver.php) to `app/Security/OrganizationResolver.php`. It reads the authenticated member's server-managed organization. Bind it in `AppServiceProvider::register`.

```php
$this->app->bind(
    \Dalguard\TenantGuard\TenantResolver::class,
    \App\Security\OrganizationResolver::class,
);
```

Start the local service and configure the application with the same `TENANTGUARD_TOKEN`. In an authenticated route, inject the guard into the controller. Use the persisted owner, never a submitted field.

```php
use App\Models\Invoice;
use Dalguard\TenantGuard\{TenantGuard, Unavailable};
use Illuminate\Support\Facades\Gate;

public function show(Invoice $invoice, TenantGuard $guard)
{
    Gate::authorize('view', $invoice);
    try {
        $guard->authorize('invoice', $invoice->organization_id, 'read');
    } catch (Unavailable) {
        abort(503, 'Authorization unavailable');
    }

    return response()->json($invoice->only(['id', 'total_cents']));
}
```

`TENANTGUARD_MODE=ENFORCE` is the default. Policy denials raise Laravel's authorization exception, normally a 403. Transport errors and malformed decisions block access. **MONITOR logs violations and continues. It provides no tenant enforcement.** A prior Gate denial always stops this example.

See the [complete controller](examples/laravel/InvoiceController.php), [route, Gate and write guidance](docs/integration.md) and [compatibility results](docs/laravel-compatibility.md).

## Security model

- Authenticate the user, verify current membership, scope database queries and apply RBAC and business permissions in the host. A match cannot establish any of these facts.
- The engine denies unconfigured operations and rejects invalid policies at startup. A missed check, forged ownership context or ownership change after evaluation can still expose data.
- Keep the bearer-authenticated service on trusted loopback. Local HTTP has no server authentication or encryption. Protect the listener, credentials, policy and logs.
- Decision logs contain a timestamp, outcome, reason, policy name and evaluation time. Use generic policy names. Request bodies, tokens and tenant IDs are excluded.

There is no automatic query interception or comprehensive BOLA detection. Review the [threat model](docs/threat-model.md) and [limitations](docs/limitations.md) before use.

## Performance

On an Apple M1 Pro with macOS 14.5 and Go 1.27.5, three benchmark runs gave median times of 310.7 ns for an in-memory allow and 7.923 µs for an HTTP handler invocation without network I/O. The parallel engine benchmark measured 41.91 ns per operation in aggregate. This is not individual request latency.

With PHP 8.4.8 and Laravel 13.49.0 dependencies, three sequential runs of 1,000 loopback checks had a median run p50 of 220.21 µs and p99 of 405.08 µs. The PHP test uses a synthetic resolver and excludes routing and storage. Full application capacity and sustained concurrent HTTP latency have not been measured. See [methodology, ranges and reproduction](docs/performance.md).

## Project status and roadmap

TenantGuard is pre-1.0. APIs may change and no independent security assessment has been completed. Planned work includes measuring latency under concurrent load, testing worker managers and cached configuration, and improving outage handling. Additional adapters or policies will need concrete use cases and a security review.

## Contributing

Read the [contribution guide](CONTRIBUTING.md) and [code of conduct](CODE_OF_CONDUCT.md). Report suspected vulnerabilities through [SECURITY.md](SECURITY.md). See the [changelog](CHANGELOG.md) for release scope.

## Author

**Created and maintained by Amine Ait Bella**

[GitHub](https://github.com/aminex123) · [LinkedIn](https://www.linkedin.com/in/amine-ait-bella-a5183b300/)

## License

[MIT](LICENSE) · Copyright © 2026 Amine Ait Bella
