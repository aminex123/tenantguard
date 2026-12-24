# Changelog

## v0.1.1-rc.1 — Experimental release candidate

### Added

- Go library, offline CLI and authenticated loopback service for explicit tenant ownership checks.
- Strict version 1 policy compilation, immutable lookup and bounded decision logs.
- Laravel adapter with application-defined identity resolution, ENFORCE and MONITOR.
- Native build targets, Docker deployment example and SQLite-backed integration tests.

### Changed during prerelease development

- Extended Laravel compatibility from 13 to 12 and 13 while keeping PHP ^8.3.
- Accepted reordered and formatted decision JSON while rejecting ambiguous, mistyped or conflicting fields.
- Unified the earlier local engine and adapter version labels under v0.1.1-rc.1. The HTTP contract remains v1.
- Aligned the Go module with github.com/aminex123/tenantguard. Existing Laravel package and namespace identifiers remain unchanged.
