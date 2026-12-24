#!/bin/sh
set -eu
case "$(uname -s)-$(uname -m)" in
 Darwin-arm64) target=darwin-arm64; digest=fc3e42ad253316ca380b8c79650e5949a2070035240bcba14020400eef19d2b0 ;;
 Linux-x86_64) target=linux-amd64; digest=174b28eaedab04ef98bf14ee72d24122d14f66fcde618c76028b61d9f88fff91 ;;
 Linux-aarch64) target=linux-arm64; digest=6646f0fca41f88090aef3ebbfc2b93a80b33c329f16f8a140302809eea0ebbdb ;;
 *) exit 1 ;;
esac
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
curl -fsSL "https://go.dev/dl/go1.27.5.$target.tar.gz" -o "$tmp/go.tgz"
if command -v sha256sum >/dev/null; then
  echo "$digest  $tmp/go.tgz" | sha256sum -c -
else
  echo "$digest  $tmp/go.tgz" | shasum -a 256 -c -
fi
tar -C "$tmp" -xzf "$tmp/go.tgz"
mkdir -p "$HOME/.local/bin"
CGO_ENABLED=0 "$tmp/go/bin/go" build -trimpath -o "$HOME/.local/bin/tenantguard" ./cmd/tenantguard
"$HOME/.local/bin/tenantguard" version
