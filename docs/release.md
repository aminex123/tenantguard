# TenantGuard v0.1.1-rc.1

Experimental prerelease for evaluating tenant ownership checks. The Go CLI, library, local service and Laravel integration share one release identifier. The decision protocol remains v1.

## What's included

- Explicit checks for read, create, update, delete and export. Invalid or ambiguous policies prevent startup.
- Offline CLI evaluation and a local bearer-authenticated HTTP decision endpoint.
- Laravel 12 and 13 integration with a host-defined tenant resolver, ENFORCE and diagnostic MONITOR modes. Install from the source tree using a Composer path repository. No Packagist release is required.

## Evaluate the release

Download the source for the sample policy and adapter. Follow the [quick start](https://github.com/aminex123/tenantguard#quick-start) or place the matching executable at `bin/tenantguard` on Unix and give it execute permission. Verify the selected file against SHA256SUMS before use. These checksums detect changes but do not authenticate the publisher. No publisher signatures are provided.

The build produces Linux and macOS binaries for amd64 and arm64 plus a Windows amd64 executable. Native testing used macOS arm64 and Docker testing used Linux arm64. The other builds were cross-compiled. Windows service supervision and shutdown behavior have not been validated.

## Security and limits

An allow requires equal tenant identifiers and a configured operation. Authenticate users, verify memberships, scope database access and preserve application authorization. Call the guard before acting. A missed check or incorrect owner can expose data. MONITOR continues on violations. ENFORCE blocks service failures. Keep HTTP on trusted local networks. No TLS or automatic query interception is included.

See the [threat model](https://github.com/aminex123/tenantguard/blob/main/docs/threat-model.md) and [security policy](https://github.com/aminex123/tenantguard/blob/main/SECURITY.md). This prerelease has no independent security certification.

Created and maintained by [Amine Ait Bella](https://github.com/aminex123). MIT licensed.
