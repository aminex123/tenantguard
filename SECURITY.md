# Security policy

TenantGuard is experimental. The current prerelease and main branch are the focus of fixes. No backport schedule, support window or response deadline is guaranteed.

## Private disclosure

Use [Report a vulnerability](https://github.com/aminex123/tenantguard/security/advisories/new) if GitHub offers it on the repository Security tab. If unavailable, ask for a private channel in a public issue without giving technical details. Wait for the maintainer to confirm a private channel before sending the report.

Include the affected revision, runtime versions, a minimal synthetic reproducer, expected outcome and impact. Remove all credentials, customer data, real tenant identifiers and private infrastructure details. Coordinate disclosure with the maintainer. Avoid public issues, discussions and pull requests for sensitive details.

## Scope

Report false approvals, policy parsing ambiguity, identity leaks, credential exposure and adapter failures that bypass enforcement. The engine trusts the calling application. It cannot authenticate users, verify the source of ownership fields or enforce checks on uninstrumented paths. MONITOR continues on policy violations. See the [threat model](docs/threat-model.md) for operating assumptions.
