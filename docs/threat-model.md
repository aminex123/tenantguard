# Threat model

Assets include protected records, mutation integrity, availability, service credentials and policy integrity. Trust application code, operators, the local runtime, the authentication provider and authoritative storage. Treat user-controlled IDs, bodies, headers, query parameters and network responses as untrusted.

```mermaid
flowchart LR
 U[Untrusted client] -->|Object selector| A
 subgraph Application
 A[Authentication and membership] --> P[Gate and adapter]
 S[(Tenant-scoped storage)] -->|Owner| P
 end
 subgraph Local service
 H[Bearer authentication] --> E[Engine]
 O[Operator policy] --> E
 end
 P -->|Trusted IDs and operation| H
 E -->|Decision| P
```

| Threat | Control and residual risk |
|---|---|
| Missing call, privileged path or export | Review every read and write path including jobs. Uninstrumented code bypasses the service. No implicit administrator exemption. |
| Forged tenant or owner | Resolve membership from authenticated state and owner from storage. The engine cannot detect a lying application. |
| Policy ambiguity or replacement | Strict schema, duplicate detection and startup compilation. Restrict policy writes and review deployment changes. A trusted operator can still select incorrect rules. |
| Replay and network exposure | Bearer authentication with constant-time comparison of fixed-size digests. Replaying a check yields another decision. No nonce, TLS or server authentication. A hostile local process could impersonate the service and capture tokens. Isolate host and port. |
| Resource exhaustion or outage | 8 KiB configured header budget plus Go parser overhead, 4 KiB body cap, 2 s header, 4 s read, 5 s write and 30 s idle deadlines. SIGTERM/interrupt allows 6 s to drain. No connection quota or rate limiter. Apply OS limits and restrict callers. ENFORCE sacrifices availability on failures. |
| Sensitive logging | JSON audit includes timestamp, allow flag, policy, reason and duration. Use generic policy names. No tenant IDs, raw bodies or token fields. Restrict log access, rotation and retention. Correlate only in the host using a fresh random internal ID, never an incoming header. Disable debug output and protect exception traces and cached configuration. |
| Worker contamination | Immutable rules and per-call resolver lookup. Reset host authentication between jobs. A stale host session can still supply the wrong ID. |
| Bulk leaks or ownership race | Scope queries before pagination, aggregation and export. Use transactions, locks or conditional writes. Decisions expire conceptually whenever membership or ownership changes. |

Monitor mode deliberately tolerates failed checks. Invalid client configuration, resolver exceptions and logger failures can still interrupt a request. No runtime telemetry or policy administration is present.

## Non-goals

A compromised host can invent equal IDs or skip checks entirely. TenantGuard cannot contain that compromise. It provides no user authentication, role management, database isolation, transaction coordination or automatic endpoint coverage.
