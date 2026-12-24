# HTTP API v1

[Deployment](deployment.md) covers credentials and listener configuration. See [policy validation](policy-reference.md) for identifier syntax and supported actions.

## POST /v1/check

Send exactly one `Content-Type: application/json` and `Authorization: Bearer <service-token>` header. Use an uncompressed body up to 4096 bytes.

```json
{"tenant_id":"org_100","resource":{"type":"invoice","tenant_id":"org_200"},"action":"read"}
```

The CLI uses this same schema. For create, resource.tenant_id is the intended owner selected by trusted application logic. The Go library also accepts typed input. In precedence order its decisions are

| Condition | Reason | Policy |
|---|---|---|
| Empty caller ID | missing_tenant | empty |
| Empty owner ID | missing_owner | empty |
| Invalid ID or resource syntax | invalid_context | empty |
| Unsupported action | unsupported_action | empty |
| Unknown resource or unconfigured action | no_policy | empty |
| Rule found, owners differ | tenant_mismatch | matching rule name |
| Rule found, owners identical | tenant_match | matching rule name |

Only the final row allows. Wire validation rejects the first three conditions and malformed action names before evaluation. HTTP 200 carries a flat application/json object with exactly three unique fields. The PHP client accepts any field order, JSON whitespace and equivalent string escapes within 1024 bytes. It requires a boolean allowed, a string reason and a string policy consistent with the decision table. A missing, repeated, unexpected or contradictory field is a protocol failure.

```json
{"allowed":false,"reason":"tenant_mismatch","policy":"invoice_isolation"}
```

Handler errors use `{"error":"invalid_request"}` or another fixed code. Status codes include 400 invalid_request, 401 unauthorized, 404 not_found, 405 wrong_method, 413 too_large, 415 unsupported_media and 500 internal_error. Lower-level HTTP parsing, header limits and socket timeouts can return plain errors or close the connection. Treat all as failures.

GET /healthz and GET /readyz return `{"ok":true}` without authentication. Both reflect a running listener with startup validation complete. Neither checks caller credentials or subsequent file changes.
