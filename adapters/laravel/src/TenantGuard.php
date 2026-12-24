<?php

declare(strict_types=1);

namespace Dalguard\TenantGuard;

use Illuminate\Auth\Access\AuthorizationException;
use Psr\Log\LoggerInterface;

final readonly class TenantGuard
{
    public function __construct(
        private TenantResolver $resolver,
        private LoggerInterface $logger,
        #[\SensitiveParameter] private string $token,
        private string $mode = 'ENFORCE',
        private int $port = 8787,
        private int $connectMs = 50,
        private int $timeoutMs = 200,
    ) {
        if (!preg_match('/^[A-Za-z0-9_-]{32,128}$/D', $token)
            || !in_array($mode, ['MONITOR', 'ENFORCE'], true)
            || $port < 1 || $port > 65535
            || $connectMs < 1 || $timeoutMs < $connectMs || $timeoutMs > 5000) {
            throw new \InvalidArgumentException('Invalid TenantGuard configuration');
        }
    }

    public function authorize(string $resource, mixed $ownerTenantId, string $action): void
    {
        $tenant = $this->resolver->current();
        try {
            if (!is_string($ownerTenantId) || $tenant === null
                || !preg_match('/^[A-Za-z0-9_.:-]{1,128}$/D', $tenant)
                || !preg_match('/^[A-Za-z0-9_.:-]{1,128}$/D', $ownerTenantId)
                || !preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $resource)
                || !preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $action)) {
                throw new AuthorizationException('invalid_context');
            }
            $this->check(json_encode([
                'tenant_id' => $tenant,
                'resource' => ['type' => $resource, 'tenant_id' => $ownerTenantId],
                'action' => $action,
            ], JSON_THROW_ON_ERROR));
        } catch (AuthorizationException|Unavailable $failure) {
            $this->logger->warning('TenantGuard check failed', [
                'mode' => $this->mode,
                'reason' => $failure->getMessage(),
            ]);
            if ($this->mode === 'ENFORCE') {
                throw $failure;
            }
        }
    }

    private function check(string $body): void
    {
        $curl = curl_init('http://127.0.0.1:'.$this->port.'/v1/check');
        $response = '';
        if (!$curl || !curl_setopt_array($curl, [
            CURLOPT_PROXY => '',
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT_MS => $this->connectMs,
            CURLOPT_TIMEOUT_MS => $this->timeoutMs,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer '.$this->token, 'Content-Type: application/json'],
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$response): int {
                if (strlen($response) + strlen($chunk) > 1024) {
                    return 0;
                }
                $response .= $chunk;

                return strlen($chunk);
            },
        ]) || curl_exec($curl) !== true || curl_getinfo($curl, CURLINFO_RESPONSE_CODE) !== 200
            || curl_getinfo($curl, CURLINFO_CONTENT_TYPE) !== 'application/json') {
            throw new Unavailable('transport_error');
        }

        // V1 is flat and none of its valid keys or values can contain a
        // colon. Every extra member adds a separator, even if json_decode
        // collapses duplicate keys written using Unicode escapes.
        $data = json_decode($response, true, 4);
        if (!is_array($data) || substr_count($response, ':') !== 3
            || !is_bool($data['allowed'] ?? null)
            || !is_string($data['policy'] ?? null)
            || !is_string($data['reason'] ?? null)) {
            throw new Unavailable('invalid_response');
        }
        $named = preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $data['policy']) === 1;
        if ($data['allowed'] === true && $data['reason'] === 'tenant_match' && $named) {
            return;
        }
        if ($data['allowed'] === false && (
            ($named && $data['reason'] === 'tenant_mismatch')
            || ($data['policy'] === '' && in_array($data['reason'], ['no_policy', 'unsupported_action'], true))
        )) {
            throw new AuthorizationException($data['reason']);
        }

        throw new Unavailable('invalid_response');
    }
}
