<?php
/**
 * Idempotent local sample: Harbor and Northline, each with a customer,
 * one invoice, and one monthly recurring invoice.
 *
 * Usage: php bin/seed-demo.php
 */

chdir(dirname(__DIR__));
define('BROWSE', 'browse');

require_once './vendor/autoload.php';
require_once './include/functions.php';
require_once './include/payment_gateways.php';
require_once './config/define.php';
require_once './include/class/ConfigLoader.php';

$config = is_file('./config/custom.config.php')
    ? ConfigLoader::load('./config/custom.config.php', $environment)
    : ConfigLoader::load('./config/config.php', $environment);
$db_server = substr($config->database->adapter, 4);
date_default_timezone_set($config->phpSettings->date->timezone ?? 'UTC');

require_once './include/class/db.php';
require_once './include/class/index.php';
require_once './include/class/domain/id.php';
require_once './include/class/LegacyAuthSession.php';
require_once './include/class/LegacyLogger.php';
spl_autoload_register(static function ($class_name) {
    $path = './include/class/' . $class_name . '.php';
    if (is_file($path)) {
        include $path;
    }
});

$auth_session = new LegacyAuthSession('SI_Auth');
$logger = new LegacyLogger('./tmp/log/si.log');
$db = db::getInstance();
require_once './include/sql_queries.php';
require_once './include/global_app_settings.php';
$config->extension = ConfigData::fromArray(['core' => ['enabled' => '0', 'name' => 'core', 'domain_id' => 0, 'id' => 0, 'description' => '']]);
require_once './include/language.php';
require_once './include/auth/password.php';
require_once './include/auth/create_domain_administrator.php';
require_once './include/install_workspace_bootstrap.php';

if (!checkTableExists(TB_PREFIX . 'biller') || !checkDataExists(1)) {
    fwrite(STDERR, "Install the database in the browser before seeding.\n");
    exit(1);
}

$auth_session->domain_id = '1';
dbQuery("UPDATE " . TB_PREFIX . "user_domain SET name = 'harbor' WHERE id = 1");
dbQuery(
    "UPDATE " . TB_PREFIX . "user SET name = 'Harbor Admin' WHERE id = 1"
);

$companies = [
    [
        'domain_name' => 'harbor',
        'domain_id' => 1,
        'biller' => 'Harbor Billing',
        'biller_email' => 'billing@harbor.test',
        'customer' => 'Pier Cafe',
        'customer_email' => 'orders@piercafe.test',
        'product' => 'Mooring and harbour dues',
        'price' => '180.00',
        'note' => 'March harbour services',
    ],
    [
        'domain_name' => 'northline',
        'admin_email' => 'admin@northline.test',
        'admin_name' => 'Northline Admin',
        'biller' => 'Northline Studio',
        'biller_email' => 'billing@northline.test',
        'customer' => 'Northwind Goods',
        'customer_email' => 'accounts@northwind.test',
        'product' => 'Design retainer',
        'price' => '450.00',
        'note' => 'Monthly design retainer',
    ],
];

foreach ($companies as &$company) {
    if (!isset($company['domain_id'])) {
        $existing = dbQuery(
            'SELECT id FROM ' . TB_PREFIX . 'user_domain WHERE name = :name LIMIT 1',
            ':name',
            $company['domain_name']
        );
        $row = $existing ? $existing->fetch(PDO::FETCH_ASSOC) : false;
        if ($row) {
            $company['domain_id'] = (int) $row['id'];
        } else {
            $created = auth_try_create_domain_with_administrator(
                $company['domain_name'],
                $company['admin_email'],
                $company['admin_name'],
                'password',
                'en_US'
            );
            if (empty($created['success'])) {
                fwrite(STDERR, $company['domain_name'] . ': ' . ($created['error'] ?? 'create failed') . "\n");
                exit(1);
            }
            $company['domain_id'] = (int) $created['domain_id'];
        }
        if (!install_bootstrap_new_domain_essentials($company['domain_id'], 'en_US')) {
            fwrite(STDERR, "Could not load essentials for {$company['domain_name']}.\n");
            exit(1);
        }
    }
    seedCompany($company);
}
unset($company);

echo "Seeded Harbor and Northline.\n";

function seedCompany(array $company): void
{
    global $auth_session;

    $domainId = (int) $company['domain_id'];
    $auth_session->domain_id = (string) $domainId;

    $billerId = findId(TB_PREFIX . 'biller', $domainId, 'name', $company['biller']);
    if ($billerId < 1) {
        $_POST = billerPost($company);
        insertBiller();
        $billerId = (int) lastInsertId();
    }
    if ($billerId < 1) {
        throw new RuntimeException('Biller was not created for ' . $company['domain_name']);
    }

    $customerId = findId(TB_PREFIX . 'customers', $domainId, 'name', $company['customer']);
    if ($customerId < 1) {
        $_POST = [
            'name' => $company['customer'],
            'email' => $company['customer_email'],
            'attention' => 'Accounts',
            'street_address' => '1 Sample Street',
            'city' => 'Auckland',
            'country' => 'New Zealand',
            'enabled' => '1',
        ];
        insertCustomer();
        $customerId = (int) lastInsertId();
    }

    $productId = findId(TB_PREFIX . 'products', $domainId, 'description', $company['product']);
    if ($productId < 1) {
        dbQuery(
            'INSERT INTO ' . TB_PREFIX . 'products (domain_id, description, unit_price, enabled, visible) VALUES (:domain, :description, :price, 1, 1)',
            ':domain', $domainId,
            ':description', $company['product'],
            ':price', $company['price']
        );
        $productId = (int) lastInsertId();
    }

    $pref = dbQuery(
        'SELECT pref_id FROM ' . TB_PREFIX . 'preferences WHERE domain_id = :domain AND status = 1 ORDER BY pref_id LIMIT 1',
        ':domain',
        $domainId
    );
    $prefRow = $pref ? $pref->fetch(PDO::FETCH_ASSOC) : false;
    $preferenceId = (int) ($prefRow['pref_id'] ?? 0);
    if ($preferenceId < 1 || $customerId < 1) {
        throw new RuntimeException('Missing preference or customer for ' . $company['domain_name']);
    }

    $regularNote = $company['note'];
    $regularId = findInvoice($domainId, $regularNote);
    if ($regularId < 1) {
        $regularId = makeInvoice($domainId, $billerId, $customerId, $preferenceId, $productId, $company, $regularNote);
        $due = (new DateTimeImmutable('today'))->modify('+3 days')->format('Y-m-d');
        dbQuery(
            'UPDATE ' . TB_PREFIX . 'invoices SET due_date = :due WHERE id = :id AND domain_id = :domain',
            ':due', $due,
            ':id', $regularId,
            ':domain', $domainId
        );
        invoice_denorm::refreshForInvoice($regularId, $domainId);
    }

    $templateId = findCronTemplate($domainId);
    if ($templateId < 1) {
        $templateId = makeInvoice($domainId, $billerId, $customerId, $preferenceId, $productId, $company, $regularNote);
    }
    $cron = dbQuery(
        'SELECT id FROM ' . TB_PREFIX . 'cron WHERE domain_id = :domain AND invoice_id = :invoice LIMIT 1',
        ':domain', $domainId,
        ':invoice', $templateId
    );
    if (!$cron || !$cron->fetch(PDO::FETCH_ASSOC)) {
        $job = new cron();
        $job->domain_id = $domainId;
        $job->invoice_id = $templateId;
        $job->start_date = date('Y-m-d');
        $job->end_date = (new DateTimeImmutable('today'))->modify('+1 year')->format('Y-m-d');
        $job->recurrence = 1;
        $job->recurrence_type = 'month';
        $job->email_biller = 0;
        $job->email_customer = 1;
        $job->insert();
    }

    echo $company['domain_name'] . " domain {$domainId}: biller {$billerId}, customer {$customerId}, invoice {$regularId}, recurring template {$templateId}\n";
}

function makeInvoice(int $domainId, int $billerId, int $customerId, int $preferenceId, int $productId, array $company, string $note): int
{
    $_POST = [
        'biller_id' => $billerId,
        'customer_id' => $customerId,
        'preference_id' => $preferenceId,
        'date' => date('Y-m-d'),
        'note' => $note,
        'customField1' => '',
        'customField2' => '',
        'customField3' => '',
        'customField4' => '',
    ];
    $saved = insertInvoice(2, $domainId);
    $invoiceId = (int) lastInsertId();
    if (!$saved || $invoiceId < 1) {
        throw new RuntimeException('Invoice was not created for ' . $company['domain_name']);
    }
    $item = insertInvoiceItem($invoiceId, 1, $productId, 1, '', $company['product'], $company['price'], '', $domainId);
    if ($item === null) {
        throw new RuntimeException('Invoice line was not created for ' . $company['domain_name']);
    }
    invoice_denorm::refreshForInvoice($invoiceId, $domainId);
    return $invoiceId;
}

function billerPost(array $company): array
{
    $blank = [
        'name', 'street_address', 'street_address2', 'city', 'state', 'zip_code', 'country',
        'phone', 'mobile_phone', 'fax', 'email', 'logo', 'footer', 'paymentsgateway_api_id',
        'notes', 'custom_field1', 'custom_field2', 'custom_field3', 'custom_field4',
        'paypal_client_id', 'kofi_username', 'adyen_merchant_account', 'adyen_live_prefix',
        'bank_account_name', 'bank_name', 'bank_swift_bic', 'bank_account_number',
        'bank_routing_sort_code', 'tax_id_name_1', 'tax_id_label_1', 'tax_id_name_2',
        'tax_id_label_2', 'biller_invoice_prefix',
    ];
    $post = array_fill_keys($blank, '');
    $post['name'] = $company['biller'];
    $post['email'] = $company['biller_email'];
    $post['street_address'] = '12 Wharf Road';
    $post['city'] = 'Auckland';
    $post['country'] = 'New Zealand';
    $post['enabled'] = '1';
    $post['footer'] = 'Thank you';
    return $post;
}

function findId(string $table, int $domainId, string $column, string $value): int
{
    $sth = dbQuery(
        "SELECT id FROM {$table} WHERE domain_id = :domain AND {$column} = :value LIMIT 1",
        ':domain', $domainId,
        ':value', $value
    );
    $row = $sth ? $sth->fetch(PDO::FETCH_ASSOC) : false;
    return (int) ($row['id'] ?? 0);
}

function findInvoice(int $domainId, string $note): int
{
    $sth = dbQuery(
        'SELECT iv.id FROM ' . TB_PREFIX . 'invoices iv
         LEFT JOIN ' . TB_PREFIX . 'cron cron ON cron.invoice_id = iv.id AND cron.domain_id = iv.domain_id
         WHERE iv.domain_id = :domain AND iv.note = :note AND cron.id IS NULL
         ORDER BY iv.id LIMIT 1',
        ':domain', $domainId,
        ':note', $note
    );
    $row = $sth ? $sth->fetch(PDO::FETCH_ASSOC) : false;
    return (int) ($row['id'] ?? 0);
}

function findCronTemplate(int $domainId): int
{
    $sth = dbQuery(
        'SELECT invoice_id FROM ' . TB_PREFIX . 'cron WHERE domain_id = :domain ORDER BY id LIMIT 1',
        ':domain', $domainId
    );
    $row = $sth ? $sth->fetch(PDO::FETCH_ASSOC) : false;
    return (int) ($row['invoice_id'] ?? 0);
}
