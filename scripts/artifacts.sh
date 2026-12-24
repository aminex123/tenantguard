#!/bin/sh
set -eu
# Run from the repository root with the native CLI already built.
version=$(bin/tenantguard version)
set --
out=bin/release
mkdir -p "$out"
for target in linux-amd64 linux-arm64 darwin-amd64 darwin-arm64 windows-amd64; do
    os=${target%-*}
    arch=${target#*-}
    name=tenantguard-$version-$target
    if [ "$os" = windows ]; then name=$name.exe; fi
    GOOS=$os GOARCH=$arch CGO_ENABLED=0 go build -trimpath -o "$out/$name" ./cmd/tenantguard
    go version -m "$out/$name" | grep -q "GOOS=$os"
    go version -m "$out/$name" | grep -q "GOARCH=$arch"
    set -- "$@" "$name"
done
cd "$out"
if command -v sha256sum >/dev/null; then
    sha256sum "$@" > SHA256SUMS
    sha256sum -c SHA256SUMS
else
    shasum -a 256 "$@" > SHA256SUMS
    shasum -a 256 -c SHA256SUMS
fi
