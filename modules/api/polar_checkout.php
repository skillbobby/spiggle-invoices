<?php

require_once __DIR__ . '/_payment_gateway_helpers.php';
require_once __DIR__ . '/../../include/class/payment/gateway/AbstractGateway.php';
require_once __DIR__ . '/../../include/class/payment/gateway/PolarGateway.php';

$invoice_id = (int) ($_GET['invoice_id'] ?? 0);
$inv = gatewayValidateInvoice($invoice_id, $siUrl);
$biller = getBiller($inv['biller_id'], $inv['domain_id']);
$polar = si_biller_gateway_get((int) $biller['id'], (int) $inv['domain_id'], 'polar');

if (empty($polar['access_token']) || empty($polar['product_id'])) {
    header('Location: ' . $siUrl . '/index.php?module=payment&view=pay&id=' . $invoice_id . '&domain_id=' . (int) $inv['domain_id'] . '&payment_error=config');
    exit;
}

$customer = getCustomer($inv['customer_id'], $inv['domain_id']);
$pref = getPreference($inv['preference_id'], $inv['domain_id']);
$successUrl = $siUrl . '/index.php?module=payment&view=success&gateway=polar&invoice_id=' . $invoice_id;
$cancelUrl = $siUrl . '/index.php?module=payment&view=cancel&gateway=polar&invoice_id=' . $invoice_id;
$webhookUrl = $siUrl . '/index.php?module=api&view=polar_webhook&biller_id=' . (int) $biller['id'] . '&domain_id=' . (int) $inv['domain_id'];

try {
    $gateway = new PolarGateway([
        'access_token' => $polar['access_token'],
        'product_id' => $polar['product_id'],
        'environment' => $polar['environment'] ?? 'sandbox',
        'customer_email' => $customer['email'] ?? '',
    ]);
    $checkoutUrl = $gateway->createCheckoutSession(
        $invoice_id,
        (string) ($inv['index_id'] ?? $invoice_id),
        (float) $inv['owing'],
        (string) ($inv['currency_code'] ?? $pref['currency_code'] ?? 'USD'),
        $successUrl,
        $cancelUrl,
        $webhookUrl,
        (int) $inv['domain_id'],
        (int) $biller['id'],
        'Invoice ' . ($inv['index_name'] ?? $inv['index_id'] ?? $invoice_id)
    );
    header('Location: ' . $checkoutUrl);
    exit;
} catch (Exception $e) {
    $logger->log('Polar checkout error: ' . $e->getMessage(), LegacyLogger::ERROR);
    header('Location: ' . $siUrl . '/index.php?module=payment&view=cancel&gateway=polar&invoice_id=' . $invoice_id);
    exit;
}
