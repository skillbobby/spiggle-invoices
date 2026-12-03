<?php

/**
 * Payment reminders for unpaid invoices.
 * Settings live in si_system_defaults for the current domain:
 *   reminder_enabled      1 or 0
 *   reminder_before_days  days before the due date (default 3)
 *   reminder_on_due       1 or 0 (default 1)
 *   reminder_after_days   days after the due date (default 7, 0 disables)
 * Each kind is sent once per invoice. The scheduler is the same cron hit
 * that creates recurring invoices: /index.php?module=api&view=cron
 */
class reminders {

    public static function run(): array {
        $sent = [];
        if (!checkTableExists(TB_PREFIX . 'invoice_reminder') || !checkTableExists(TB_PREFIX . 'invoices')) {
            return $sent;
        }
        $domains = dbQuery('SELECT id FROM ' . TB_PREFIX . 'user_domain');
        if (!$domains) {
            return $sent;
        }
        foreach ($domains->fetchAll(PDO::FETCH_COLUMN) as $domainId) {
            $sent = array_merge($sent, self::runDomain((int) $domainId));
        }
        return $sent;
    }

    private static function setting(int $domainId, string $name, string $fallback): string {
        $value = getDefaultGeneric($name, false, $domainId);
        if ($value === null || $value === '' || $value === ($GLOBALS['LANG']['disabled'] ?? 'disabled')) {
            return $fallback;
        }
        return (string) $value;
    }

    private static function runDomain(int $domainId): array {
        $sent = [];
        if (self::setting($domainId, 'reminder_enabled', '1') === '0') {
            return $sent;
        }
        $before = (int) self::setting($domainId, 'reminder_before_days', '3');
        $onDue = self::setting($domainId, 'reminder_on_due', '1') !== '0';
        $after = (int) self::setting($domainId, 'reminder_after_days', '7');
        $today = new DateTimeImmutable('today');

        $sth = dbQuery(
            'SELECT id, due_date, customer_id, biller_id, denorm_index_name, denorm_amount_owing
             FROM ' . TB_PREFIX . 'invoices
             WHERE domain_id = :domain
               AND denorm_preference_status = 1
               AND denorm_amount_owing > 0
               AND due_date IS NOT NULL',
            ':domain', $domainId
        );
        if (!$sth) {
            return $sent;
        }
        foreach ($sth->fetchAll(PDO::FETCH_ASSOC) as $invoice) {
            $due = DateTimeImmutable::createFromFormat('Y-m-d', substr((string) $invoice['due_date'], 0, 10));
            if (!$due) {
                continue;
            }
            $days = (int) $today->diff($due)->format('%r%a');
            $kind = null;
            if ($before > 0 && $days === $before) {
                $kind = 'before';
            } elseif ($onDue && $days === 0) {
                $kind = 'due';
            } elseif ($after > 0 && $days === -$after) {
                $kind = 'after';
            }
            if ($kind === null || self::alreadySent($domainId, (int) $invoice['id'], $kind)) {
                continue;
            }
            if (self::send($domainId, $invoice, $kind)) {
                self::markSent($domainId, (int) $invoice['id'], $kind);
                $sent[] = $invoice['denorm_index_name'] . ' ' . $kind;
            }
        }
        return $sent;
    }

    private static function alreadySent(int $domainId, int $invoiceId, string $kind): bool {
        $sth = dbQuery(
            'SELECT id FROM ' . TB_PREFIX . 'invoice_reminder WHERE domain_id = :domain AND invoice_id = :invoice AND kind = :kind LIMIT 1',
            ':domain', $domainId,
            ':invoice', $invoiceId,
            ':kind', $kind
        );
        return (bool) ($sth && $sth->fetch());
    }

    private static function markSent(int $domainId, int $invoiceId, string $kind): void {
        dbQuery(
            'INSERT INTO ' . TB_PREFIX . 'invoice_reminder (domain_id, invoice_id, kind, sent_on) VALUES (:domain, :invoice, :kind, :sent)',
            ':domain', $domainId,
            ':invoice', $invoiceId,
            ':kind', $kind,
            ':sent', date('Y-m-d')
        );
    }

    private static function send(int $domainId, array $invoice, string $kind): bool {
        $customer = getCustomer($invoice['customer_id'], $domainId);
        $biller = getBiller($invoice['biller_id'], $domainId);
        $to = trim((string) ($customer['email'] ?? ''));
        $from = trim((string) ($biller['email'] ?? ''));
        if ($to === '' || $from === '') {
            return false;
        }
        $when = [
            'before' => 'is coming due',
            'due' => 'is due today',
            'after' => 'is overdue',
        ][$kind];
        $name = (string) ($invoice['denorm_index_name'] ?: ('Invoice ' . $invoice['id']));
        $mail = new email();
        $mail->format = 'reminder';
        $mail->domain_id = $domainId;
        $mail->id = (int) $invoice['id'];
        $mail->from = $from;
        $mail->from_friendly = (string) ($biller['name'] ?? 'Spiggle Invoices');
        $mail->to = $to;
        $mail->subject = $name . ' ' . $when;
        $mail->notes = 'Hello ' . htmlspecialchars((string) ($customer['name'] ?? ''), ENT_QUOTES)
            . ',<br><br>' . htmlspecialchars($name, ENT_QUOTES) . ' ' . $when . '.';
        $result = $mail->send();
        return is_string($result)
            && !str_contains($result, 'MailJinny')
            && !str_contains($result, 'Mail Protocol');
    }
}
