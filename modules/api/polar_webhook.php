<?php

require_once __DIR__ . '/_payment_gateway_helpers.php';

$billerId = (int) ($_GET['biller_id'] ?? 0);
$domainId = (int) ($_GET['domain_id'] ?? 0);
$payload = file_get_contents('php://input');
if ($payload === false || $billerId < 1 || $domainId < 1) {
    http_response_code(400);
    echo 'missing';
    exit;
}

$polar = si_biller_gateway_get($billerId, $domainId, 'polar');
$secret = (string) ($polar['webhook_secret'] ?? '');
if ($secret === '' || !si_polar_signature_ok($payload, $secret)) {
    http_response_code(403);
    echo 'invalid signature';
    exit;
}

$event = json_decode($payload, true);
if (!is_array($event)) {
    http_response_code(400);
    echo 'bad json';
    exit;
}

$type = (string) ($event['type'] ?? '');
if (!in_array($type, ['order.paid', 'checkout.updated'], true)) {
    http_response_code(202);
    echo 'ignored';
    exit;
}

$data = $event['data'] ?? [];
if ($type === 'checkout.updated' && ($data['status'] ?? '') !== 'succeeded') {
    http_response_code(202);
    echo 'ignored';
    exit;
}

$meta = $data['metadata'] ?? [];
$invoiceId = (int) ($meta['invoice_id'] ?? 0);
$amountCents = (int) ($data['total_amount'] ?? $data['amount'] ?? $data['net_amount'] ?? 0);
$amount = $amountCents > 0 ? $amountCents / 100 : 0;
$onlineId = (string) ($data['id'] ?? ($event['id'] ?? ''));
if ($invoiceId < 1 || $amount <= 0 || $onlineId === '') {
    http_response_code(202);
    echo 'nothing to record';
    exit;
}

gatewayRecordPayment($invoiceId, $amount, 'Polar ' . $type, $onlineId, $domainId, 'Polar');
http_response_code(202);
echo 'ok';

function si_polar_signature_ok(string $payload, string $secret): bool {
    $id = (string) ($_SERVER['HTTP_WEBHOOK_ID'] ?? '');
    $timestamp = (string) ($_SERVER['HTTP_WEBHOOK_TIMESTAMP'] ?? '');
    $signature = (string) ($_SERVER['HTTP_WEBHOOK_SIGNATURE'] ?? '');
    if ($id === '' || $timestamp === '' || $signature === '') {
        return false;
    }
    if (abs(time() - (int) $timestamp) > 300) {
        return false;
    }
    $key = $secret;
    if (str_starts_with($secret, 'whsec_')) {
        $decoded = base64_decode(substr($secret, 6), true);
        if ($decoded !== false) {
            $key = $decoded;
        }
    }
    $expected = base64_encode(hash_hmac('sha256', $id . '.' . $timestamp . '.' . $payload, $key, true));
    foreach (explode(' ', $signature) as $part) {
        $value = str_contains($part, ',') ? explode(',', $part, 2)[1] : $part;
        if (hash_equals($expected, $value)) {
            return true;
        }
    }
    return false;
}
