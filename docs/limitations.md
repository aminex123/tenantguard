# Limits of v0.1.1-rc.1

A positive decision means a configured operation had equal, syntactically valid tenant strings at check time. It says nothing about user authentication, role, consent, field access, active membership or the truth of either ID. Even same-tenant object access may violate application permissions.

There is no query rewriting, automatic coverage, ownership discovery, cross-tenant sharing, batch evaluation, decision caching, policy reload or synchronization. A check does not lock a row. Enforce tenant predicates in storage and revalidate changes inside transactions.

The HTTP deployment assumes trusted local processes. Bearer credentials authenticate callers only. The adapter requires the v1 decision schema and host loopback. It does not support proxies or remote transport. Monitor mode is diagnostic only. Experimental interfaces may change. No independent security assessment has been completed.

HTTP adds a synchronous dependency to each explicit check. Application availability in ENFORCE depends on the local service. Neither synthetic microbenchmarks nor short loopback tests establish capacity under concurrent production traffic.
