# Local deployment

## Native process

The native address defaults to `127.0.0.1:8787`. Only override `TENANTGUARD_ADDR` on an isolated network. Tokens require 32–128 ASCII letters, digits, hyphens or underscores. Generate 32 random bytes as hex. File input is capped at 130 bytes including optional trailing line endings. Rotate by coordinating client configuration and service restart.

Build from a source checkout with Go 1.27.5 and Make using `make build`. Alternatively review and run `sh scripts/install-native.sh` on Apple Silicon macOS or Linux x86-64/arm64. The script verifies a pinned Go archive, builds and replaces `$HOME/.local/bin/tenantguard`. The installer has been exercised on Apple Silicon.

Run the [quick start](../README.md#quick-start) for an ephemeral test. For a longer-running native process, set TENANTGUARD_TOKEN_FILE to a restricted file readable by the service user, or provide TENANTGUARD_TOKEN through the process environment. Supplying both nonempty values prevents startup. Provision the same token to Laravel through its protected environment. Avoid shell tracing. Restrict access to process inspection, crash dumps and cached configuration.

Validate the chosen JSON file with `bin/tenantguard validate --config examples/policies/policy.json`. Start the process with `bin/tenantguard serve --config examples/policies/policy.json`. Policy files are read once. Restart after validation to apply changes. Probe GET /healthz and /readyz locally. Both require a successful startup and neither tests application permissions. Send SIGTERM or interrupt on Unix for up to six seconds of graceful draining. Supervise restarts and limit open files, memory and log volume.

## Docker Compose

Use Compose v2 on a trusted host with the native listener stopped. Export a fresh random TENANTGUARD_TOKEN as in the quick start. Run `docker compose up --build -d` from the source root. Repeat the host curl checks in the README. Stop only this project with `docker compose down`.

Inside the container the listener uses 0.0.0.0:8787 so Docker can forward traffic. The published port binds to 127.0.0.1 on the host. The service runs as UID 65532 with no Linux capabilities, a read-only filesystem and a read-only policy mount. The example sets a 128 MiB memory limit, one CPU and a 64 PID limit. Ensure the policy file is readable by this user.

Keep untrusted containers off the network. Docker administrators can inspect environment credentials. A separate PHP container has its own loopback and cannot reach this service through the current adapter. Prefer native deployment on the same trusted host as PHP. Do not publish the API on the internet.

## Operations

Watch for client 503 responses, increasing timeout rates and missing audit output. Keep application errors generic. Avoid recording raw headers and bodies. Size deadlines against measured local traffic. Test membership changes, service loss and token rotation in staging. Refer to the [API](api-reference.md) and [threat model](threat-model.md) before changing network exposure.
