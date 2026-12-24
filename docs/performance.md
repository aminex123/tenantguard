# Performance measurements

Development measurements on Apple M1 Pro, macOS 14.5 arm64, Go 1.27.5, default parallelism 10 and PHP CLI 8.4.8. The workstation had no CPU pinning or load isolation. These synthetic benchmarks preceded the release label and module path update. No authorization code changed in that update.

## Core and handler

Run `make benchmark` from the source root. Each row is the median of three runs without race instrumentation. Bytes refer to allocated Go heap memory per operation.

| Case | ns/op | B/op | allocations/op |
|---|---:|---:|---:|
| Allow | 310.7 | 0 | 0 |
| Mismatch | 311.9 | 0 | 0 |
| Unknown resource | 302.0 | 0 | 0 |
| Empty request | 7.015 | 0 | 0 |
| Parallel allow | 41.91 | 0 | 0 |
| Allow with 4096 rules | 315.7 | 0 | 0 |
| HTTP handler | 7923 | 8977 | 69 |

The small policy has two rules covering eight pairs. The large policy uses one action per resource and a repeated hot key. Compilation is excluded. Parallel time divides elapsed time by all completed operations across workers. The handler includes httptest request and recorder creation, bearer verification, decoding, evaluation, serialization and structured logging to a discard sink. It excludes sockets and disk writes.

## PHP loopback

After `make build`, run `BENCHMARK=1 sh adapters/laravel/tests/compatibility.sh 12` and repeat with `13`. Each invocation installs a disposable consumer. Three runs per configuration measured 1,000 sequential warm approvals per run with a fresh cURL handle per check. The table gives medians across runs of each nearest-rank percentile and measured checks per second.

| Dependencies | p50 µs | p95 µs | p99 µs | checks/s |
|---|---:|---:|---:|---:|
| Laravel 12.78.0 | 226.38 | 356.71 | 461.00 | 4163 |
| Laravel 13.49.0 | 220.21 | 337.50 | 405.08 | 4272 |

Laravel 13 p99 varied from 395.12 to 490.79 µs and throughput from 3,558 to 4,307 checks/s. Timing includes a synthetic resolver, PHP client, loopback transport and actual service with stderr discarded. It excludes Laravel routing, storage and durable logs. Do not infer a framework speed advantage. Concurrent API latency, saturation, memory under load and end-to-end application capacity remain unmeasured.
