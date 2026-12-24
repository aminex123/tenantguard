# Contributing

Use Go 1.27.5, Make, a C compiler for race detection, PHP 8.3+ with curl, mbstring and pdo_sqlite, and Composer 2. The PHP integration suite requires proc_open and temporary IPv4 loopback sockets. It creates an isolated Laravel application with a temporary SQLite database, tests actual HTTP requests and reuses a kernel across identities. It does not exercise Octane or queue workers. The full Laravel framework and SQLite extension are development dependencies only.

```sh
composer install -d adapters/laravel --no-plugins --no-scripts
make verify
make cross
go test ./engine -fuzz=FuzzRequest -fuzztime=10s
go test ./engine -fuzz=FuzzPolicy -fuzztime=10s
make benchmark
composer audit -d adapters/laravel
go run golang.org/x/vuln/cmd/govulncheck@v1.1.4 ./...
```

Use gofmt and typed, PSR-4 PHP. Run `make test`, `make race`, `make lint` or `make php` separately for focused work. PHPStan level 6 checks the package source. Composer's lock file reproduces the development dependency set. The Go module uses only standard packages and therefore has no go.sum.

## Laravel compatibility matrix

From the repository root, run each consumer independently after building the Go service.

```sh
make build
sh adapters/laravel/tests/compatibility.sh 12
sh adapters/laravel/tests/compatibility.sh 13
```

Each command creates a fresh Composer project, resolves the requested major and the path package, checks platform requirements, audits dependencies, runs PHPStan and tests provider discovery through Laravel. It deletes the temporary project on exit. The consumer suite needs network access for Composer and uses no adapter development lock. Patch versions may advance within each major. Set BENCHMARK=1 for 1,000 PHP loopback measurements per run.

GitHub Actions uses independent Ubuntu 24.04 jobs with PHP 8.4.29, Composer 2.11.4 and the Go toolchain from go.mod. Both jobs exercise consumers. The Laravel 13 job also runs the locked adapter suite, syntax checks, Go tests, vet, race detection, cross-builds, vulnerability checks and Docker build. A local run of make verify alone covers only the locked development framework.

Keep pull requests focused. Include the failure case, expected behavior, negative tests, compatibility impact and documentation changes. Request security review for decision semantics, new trust boundaries, logging, token handling and fallback paths. Use synthetic data. Follow SECURITY.md for suspected vulnerabilities.

## Pull requests and releases

Branch from main and include a concise explanation of the threat or behavior under test. Follow the [code of conduct](CODE_OF_CONDUCT.md). For suspected vulnerabilities use [private reporting](SECURITY.md) before opening a public change.

CI scans Git history with Gitleaks. To reproduce the artifact checks from a clean revision, run `make build` and `sh scripts/artifacts.sh`. Review the five binaries and SHA256SUMS under bin/release. Test each target before claiming runtime support. Check that the binary version matches the release notes and tag. No workflow publishes packages or binaries.
