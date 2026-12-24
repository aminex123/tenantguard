<?php

header('Content-Type: application/json');
$action = json_decode(file_get_contents('php://input'), true)['action'];
$allow = '{"allowed":true,"reason":"tenant_match","policy":"invoice"}';
if ($action === 'timeout') {
    usleep(400000);
}
if ($action === 'error') {
    http_response_code(503);
}
echo match ($action) {
    'reordered' => '{"reason":"tenant_match","allowed":true,"policy":"invoice"}',
    'pretty' => json_encode(json_decode($allow), JSON_PRETTY_PRINT),
    'escaped' => str_replace('allowed', 'a\u006clowed', $allow),
    'deny' => ' { "policy":"invoice", "reason":"tenant_mismatch", "allowed":false } ',
    'duplicate_escape' => str_replace('{', '{"a\u006clowed":false,', $allow),
    'duplicate_reason' => str_replace('{', '{"reason":"tenant_mismatch",', $allow),
    'duplicate_policy' => str_replace('{', '{"policy":"invoice",', $allow),
    'extra' => str_replace('{', '{"extra":1,', $allow),
    'numeric' => str_replace('true', '1', $allow),
    'null' => str_replace('true', 'null', $allow),
    'missing_policy' => '{"allowed":true,"reason":"tenant_match"}',
    'missing_reason' => '{"allowed":true,"policy":"invoice"}',
    'missing' => '{"reason":"tenant_match","policy":"invoice"}',
    'type' => str_replace('true', '"true"', $allow),
    'duplicate' => str_replace('{', '{"allowed":false,', $allow),
    'conflict' => str_replace('tenant_match', 'tenant_mismatch', $allow),
    'large' => str_repeat(' ', 2000).$allow,
    'error', 'timeout' => $allow,
    default => '{',
};
