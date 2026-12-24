# Policy and decision protocol v1

A complete minimal configuration is

```json
{"version":1,"policies":[{"name":"invoice_isolation","resource":"invoice","actions":["read"],"require_tenant_match":true}]}
```

The maximum is 1 MiB. The version must be integer 1. The policies array and each actions array must be nonempty. Each name is unique. Resource names, policy names and request action names match `^[a-z][a-z0-9_]{0,63}$`. Only `read`, `create`, `update`, `delete` and `export` are configurable. Each resource/action pair appears once at most, including within one rule. Only boolean true is accepted for require_tenant_match. [This invalid policy](../examples/policies/invalid.json) disables the check and fails validation.

Both JSON schemas require exactly the shown fields and types. Unknown or repeated keys (including escaped equivalents), nulls, case variants and trailing data fail. Keys are case sensitive. Tenant IDs are opaque ASCII strings matching `^[A-Za-z0-9_.:-]{1,128}$`. No trimming, numeric conversion or case folding takes place. For example, `01` differs from `1`.

Resource types are application-defined names. There is no wildcard. A valid rule for invoice reads grants no permission to export or update an invoice. Each rule requires a name, resource, actions and require_tenant_match.

This example fails validation because it repeats the same action within one rule.

```json
{"version":1,"policies":[{"name":"invoice_isolation","resource":"invoice","actions":["read","read"],"require_tenant_match":true}]}
```

The [decision table](api-reference.md) lists every outcome. A malformed configuration aborts startup. The zero-value Go engine denies every operation.
