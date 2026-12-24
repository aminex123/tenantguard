.PHONY: build test race lint benchmark verify clean cross php
build:
	CGO_ENABLED=0 go build -trimpath -o bin/tenantguard ./cmd/tenantguard
test:
	go test ./...
race:
	go test -race ./...
lint:
	test -z "$$(gofmt -l cmd engine internal)"
	go vet ./...
	go mod verify
benchmark:
	go test -bench=. -benchmem -count=3 ./...
php: build
	cd adapters/laravel && composer validate --strict && composer analyse && composer test
verify: lint test race php
cross:
	@set -e; for os in linux darwin; do for arch in amd64 arm64; do \
	GOOS=$$os GOARCH=$$arch CGO_ENABLED=0 go build -trimpath -o bin/tenantguard-$$os-$$arch ./cmd/tenantguard; \
	done; done
clean:
	rm -f bin/tenantguard bin/tenantguard-linux-amd64 bin/tenantguard-linux-arm64 bin/tenantguard-darwin-amd64 bin/tenantguard-darwin-arm64
