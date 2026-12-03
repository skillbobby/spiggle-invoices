<?php

$invoiceId = (int) ($_GET['id'] ?? 0);
$domainId = (int) ($_GET['domain_id'] ?? 0);
$invoiceObj = new invoice();
$invoice = $domainId > 0 ? $invoiceObj->select($invoiceId, $domainId) : $invoiceObj->select($invoiceId);
$error = (string) ($_GET['payment_error'] ?? '');

$links = '';
if ($invoice && (float) ($invoice['owing'] ?? 0) > 0) {
    $preference = getPreference($invoice['preference_id'], $invoice['domain_id']);
    $links = si_render_online_payment_links([
        'type' => (string) ($preference['include_online_payment'] ?? ''),
        'invoice' => (int) $invoice['id'],
        'amount' => (float) $invoice['owing'],
        'domain_id' => (int) $invoice['domain_id'],
    ]);
}

$bladeView->assign('invoice', $invoice ?: null);
$bladeView->assign('payLinks', $links);
$bladeView->assign('paymentError', $error);
$bladeView->assign('pageActive', 'invoices');
$menu = false;
