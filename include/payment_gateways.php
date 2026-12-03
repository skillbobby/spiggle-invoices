<?php

/**
 * One list of online payment backends.
 *
 * To add a backend:
 * 1. Create a class that extends AbstractGateway.
 * 2. Add a row here (id, label, checkout view, optional biller fields).
 * 3. Add modules/api/{checkout_view}.php that calls si_gateway_checkout('your_id').
 *    Webhooks call gatewayRecordPayment() after the provider says the invoice is paid.
 * Existing Stripe, PayPal, Mollie, and the other column-backed gateways are
 * already in this list. New ones store credentials in si_biller_gateway.
 */

function si_payment_gateways(): array {
    return [
        'stripe' => [
            'label' => 'Stripe',
            'checkout_view' => 'stripe_checkout',
            'icon' => 'stripe',
        ],
        'paypal_commerce' => [
            'label' => 'PayPal',
            'checkout_view' => 'paypal_checkout',
            'icon' => 'paypal',
        ],
        'mollie' => [
            'label' => 'Mollie',
            'checkout_view' => 'mollie_checkout',
            'icon' => 'ideal',
        ],
        'authorizenet' => [
            'label' => 'Authorize.net',
            'checkout_view' => 'authorizenet_checkout',
            'icon' => 'authorize',
        ],
        'eway_rapid' => [
            'label' => 'eWay',
            'checkout_view' => 'eway_checkout',
            'icon' => 'eway',
        ],
        'paymentsgateway_modern' => [
            'label' => 'Pay Online',
            'checkout_view' => 'paymentsgateway_checkout',
            'icon' => 'sage',
        ],
        'kofi' => [
            'label' => 'Ko-fi',
            'checkout_view' => 'kofi_checkout',
            'icon' => 'cash-app',
        ],
        'coinbase' => [
            'label' => 'Crypto',
            'checkout_view' => 'coinbase_checkout',
            'icon' => 'bitcoin',
        ],
        'adyen' => [
            'label' => 'Adyen',
            'checkout_view' => 'adyen_checkout',
            'icon' => 'adyen',
        ],
        'polar' => [
            'label' => 'Polar',
            'checkout_view' => 'polar_checkout',
            'icon' => 'credit-card',
            'storage' => 'biller_gateway',
            'fields' => [
                ['name' => 'access_token', 'label' => 'Access token', 'type' => 'password', 'hint' => 'Polar organization token with checkouts:write. Sandbox and production tokens are different.'],
                ['name' => 'webhook_secret', 'label' => 'Webhook secret', 'type' => 'password', 'hint' => 'Signing secret from the Polar webhook endpoint.'],
                ['name' => 'product_id', 'label' => 'Product ID', 'type' => 'text', 'hint' => 'A product whose price can be set per checkout, so the customer pays this invoice total.'],
                ['name' => 'environment', 'label' => 'Environment', 'type' => 'select', 'options' => ['sandbox' => 'Sandbox', 'production' => 'Production']],
            ],
        ],
    ];
}

function si_payment_gateway(string $id): ?array {
    $all = si_payment_gateways();
    return $all[$id] ?? null;
}

function si_biller_gateway_get(int $billerId, int $domainId, string $gateway): array {
    if (!function_exists('checkTableExists') || !checkTableExists(TB_PREFIX . 'biller_gateway')) {
        return [];
    }
    $sth = dbQuery(
        'SELECT config_json FROM ' . TB_PREFIX . 'biller_gateway WHERE biller_id = :biller AND domain_id = :domain AND gateway = :gateway LIMIT 1',
        ':biller', $billerId,
        ':domain', $domainId,
        ':gateway', $gateway
    );
    $row = $sth ? $sth->fetch(PDO::FETCH_ASSOC) : false;
    if (!$row) {
        return [];
    }
    $decoded = json_decode((string) ($row['config_json'] ?? ''), true);
    return is_array($decoded) ? $decoded : [];
}

function si_biller_gateway_save_from_post(int $billerId, int $domainId): void {
    if ($billerId < 1 || !checkTableExists(TB_PREFIX . 'biller_gateway')) {
        return;
    }
    foreach (si_payment_gateways() as $id => $gateway) {
        if (($gateway['storage'] ?? '') !== 'biller_gateway') {
            continue;
        }
        $posted = $_POST['gateway'][$id] ?? null;
        if (!is_array($posted)) {
            continue;
        }
        $existing = si_biller_gateway_get($billerId, $domainId, $id);
        $config = $existing;
        foreach ($gateway['fields'] as $field) {
            $name = $field['name'];
            if (!array_key_exists($name, $posted)) {
                continue;
            }
            $value = trim((string) $posted[$name]);
            if (($field['type'] ?? '') === 'password' && $value === '') {
                continue;
            }
            $config[$name] = $value;
        }
        $json = json_encode($config);
        dbQuery(
            'INSERT INTO ' . TB_PREFIX . 'biller_gateway (domain_id, biller_id, gateway, config_json)
             VALUES (:domain, :biller, :gateway, :config)
             ON DUPLICATE KEY UPDATE config_json = :config_update',
            ':domain', $domainId,
            ':biller', $billerId,
            ':gateway', $id,
            ':config', $json,
            ':config_update', $json
        );
    }
}

function si_gateway_checkout_url(string $gatewayId, int $invoiceId): string {
    global $siUrl;
    $gateway = si_payment_gateway($gatewayId);
    $view = $gateway['checkout_view'] ?? '';
    if ($view === '' || $invoiceId < 1) {
        return '';
    }
    return rtrim((string) $siUrl, '/') . '/index.php?module=api&view=' . rawurlencode($view) . '&invoice_id=' . $invoiceId;
}

function si_render_online_payment_links(array $params): string {
    global $LANG, $siUrl;
    $types = array_map('trim', explode(',', (string) ($params['type'] ?? '')));
    $invoiceId = (int) ($params['invoice'] ?? 0);
    $amount = (float) ($params['amount'] ?? 0);
    $items = [];
    foreach (si_payment_gateways() as $key => $gateway) {
        if (!in_array($key, $types, true)) {
            continue;
        }
        if ($key !== 'kofi' && ($invoiceId <= 0 || $amount <= 0)) {
            continue;
        }
        $href = si_gateway_checkout_url($key, $invoiceId);
        $label = (string) ($LANG['pay_with_' . $key] ?? ('Pay with ' . $gateway['label']));
        if (!isset($LANG['pay_with_' . $key]) && isset($LANG['pay_with_' . str_replace('_commerce', '', $key)])) {
            $label = (string) $LANG['pay_with_' . str_replace('_commerce', '', $key)];
        }
        $items[] = ['href' => $href, 'label' => $label];
    }
    if ($items === []) {
        return '';
    }
    $cells = '';
    $count = count($items);
    foreach ($items as $i => $item) {
        $border = $i === $count - 1 ? 'border-right: none;' : 'border-right: 1px solid #e2e8f0;';
        $cells .= '<td style="vertical-align: top; text-align: left; padding: 10px 14px; ' . $border . '">'
            . '<a href="' . htmlspecialchars($item['href'], ENT_QUOTES) . '">'
            . htmlspecialchars($item['label'], ENT_QUOTES) . '</a></td>';
    }
    return '<div class="si-payment-links"><div class="si-payment-links-heading">'
        . htmlspecialchars($LANG['pay_with'] ?? 'Pay with', ENT_QUOTES)
        . '</div><table width="100%" cellspacing="0" cellpadding="0" style="border-collapse: collapse; border: 1px solid #e2e8f0;"><tr>'
        . $cells . '</tr></table></div>';
}

function si_email_pay_block(int $invoiceId, int $domainId): string {
    if ($invoiceId < 1) {
        return '';
    }
    global $siUrl;
    $invoiceObj = new invoice();
    $invoice = $invoiceObj->select($invoiceId, $domainId);
    if (!$invoice) {
        return '';
    }
    $owing = (float) ($invoice['owing'] ?? $invoice['denorm_amount_owing'] ?? 0);
    if ($owing <= 0) {
        return '';
    }
    $base = rtrim((string) ($siUrl ?: si_public_base_url()), '/');
    $payUrl = $base . '/index.php?module=payment&view=pay&id=' . $invoiceId . '&domain_id=' . $domainId;
    $due = (string) ($invoice['due_date'] ?? '');
    $dueLine = $due !== '' ? '<br>Due ' . htmlspecialchars($due, ENT_QUOTES) : '';
    $amount = number_format($owing, 2);
    $currency = htmlspecialchars((string) ($invoice['currency_sign'] ?? $invoice['denorm_currency_code'] ?? ''), ENT_QUOTES);
    return '<br><br>'
        . '<strong>Amount due: ' . $currency . $amount . '</strong>'
        . $dueLine
        . '<br><br><a href="' . htmlspecialchars($payUrl, ENT_QUOTES) . '">View and pay this invoice</a>';
}

function si_public_base_url(): string {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    $host = $_SERVER['HTTP_HOST'] ?? 'invoices.test';
    return ($https ? 'https://' : 'http://') . $host;
}

function si_request_is_public_payment(string $module, ?string $view): bool {
    $view = (string) $view;
    if ($module === 'payment' && in_array($view, ['pay', 'success', 'cancel'], true)) {
        return true;
    }
    if ($module !== 'api') {
        return false;
    }
    if (in_array($view, ['cron', 'paypal'], true)) {
        return true;
    }
    return (bool) preg_match('/_(checkout|webhook|capture|return)$/', $view);
}
