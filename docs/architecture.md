# Architecture and design references

The application is the policy enforcement point (PEP). It chooses a constant operation and loads an authoritative owner. The Go engine is the policy decision point (PDP). Its only state is an unexported map from (resource, action) to rule name. Compile checks the whole document before returning it. No request updates that map. The CLI reads bounded files, while the service reuses one engine until shutdown.

```mermaid
flowchart TD
 A{Application permits?} -->|no| D[Stop]
 A -->|yes| B{Trusted context valid?}
 B -->|no| D
 B -->|yes| C{Configured action and resource?}
 C -->|no| D
 C -->|yes| E{Same tenant?}
 E -->|no| D
 E -->|yes| F[Proceed within tenant scope]
 B -->|service failure in enforce| D
```

For an in-process caller, import `github.com/aminex123/tenantguard/engine`. Fail startup if `engine.Compile(policyBytes)` returns an error. A typical integration with an existing permission check is

```go
func canRead(e engine.Engine, permitted bool, tenant, owner string) bool {
    return permitted && e.Check(engine.Request{
        Tenant: tenant, Action: "read",
        Resource: engine.Resource{Type: "invoice", Tenant: owner},
    }).Allowed
}
```

## Request lifecycle and deployment

The service finishes compilation before opening its listener. Independent HTTP handlers check authentication, media type, size and JSON structure before calling the engine. They share the compiled map for concurrent reads. Request fields are local to each evaluation. The handler logs bounded decision metadata and returns the [v1 response](api-reference.md). The Go library and offline CLI avoid the HTTP hop.

The enforcement diagram assumes ENFORCE. A valid negative decision ends the operation. Invalid protocol input, timeout or an unavailable service also stops it. MONITOR logs adapter failures and continues after the application authorizes. The host must apply its own storage constraints at use time.

Keep the HTTP endpoint inside a trusted local boundary. See [deployment](deployment.md) for host and container networking and [limitations](limitations.md) for residual risks.

## Prior art

[OWASP API1:2023](https://owasp.org/API-Security/editions/2023/en/0xa1-broken-object-level-authorization/), the [Authorization Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html) and [Multi-Tenant Security Cheat Sheet](https://cheatsheetseries.owasp.org/cheatsheets/Multi_Tenant_Security_Cheat_Sheet.html) inform object-level checks, default denial and server-verified membership. Equality alone cannot represent every object permission.

[OPA](https://www.openpolicyagent.org/docs) can express this check in Rego and supports broader policy decisions. [Casbin](https://casbin.apache.org/docs/overview/) supports customizable models including domain-aware roles. Neither is a dependency. Prefer an existing engine if it already covers this invariant consistently.

[Laravel 13 policies](https://laravel.com/docs/13.x/authorization) can implement ownership directly with no local service. TenantGuard is useful when several runtimes need the same rule set. Its cost is an additional availability dependency for HTTP callers. [Laravel package discovery](https://laravel.com/docs/13.x/packages) registers a transient client. Explicit checks leave application permissions intact. [Go net/http](https://pkg.go.dev/net/http#Server) provides connection timeouts, body limits and shutdown. Transport settings are separate from the pure engine.
