<?php

/**
 * Production mail goes through MailJinny.
 * POST {mailjinny_url}/emails/send with Authorization: Bearer {key}.
 * The API accepts to, from, subject, html, text, and reply_to. It does not
 * take attachments, so the message includes the pay link instead of a PDF.
 */
class MailjinnyTransport {

    public static function send(email $email, object $config): string {
        $key = trim((string) ($config->email->mailjinny_key ?? ''));
        $url = rtrim((string) ($config->email->mailjinny_url ?? 'https://app.mailjinny.com/api/v1'), '/');
        if ($key === '') {
            return 'MailJinny is selected, but the API key is empty. Set SI_EMAIL_MAILJINNY_KEY.';
        }

        $to = trim(explode(',', (string) $email->to)[0] ?? '');
        $from = trim((string) ($email->from_friendly ?? ''));
        $fromAddress = trim((string) ($email->from ?? ''));
        $fromHeader = $from !== '' && $fromAddress !== ''
            ? $from . ' <' . $fromAddress . '>'
            : $fromAddress;

        $payload = [
            'to' => $to,
            'subject' => (string) $email->subject,
            'html' => (string) $email->notes,
            'text' => trim(html_entity_decode(strip_tags((string) $email->notes))),
        ];
        if ($fromHeader !== '') {
            $payload['from'] = $fromHeader;
        }
        if ($fromAddress !== '') {
            $payload['reply_to'] = $fromAddress;
        }

        $ch = curl_init($url . '/emails/send');
        if ($ch === false) {
            return 'Could not contact MailJinny.';
        }
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $key,
                'Content-Type: application/json',
                'Accept: application/json',
            ],
            CURLOPT_TIMEOUT => 20,
        ]);
        $raw = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if ($raw === false) {
            return 'MailJinny request failed: ' . $error;
        }
        if ($status >= 400) {
            $decoded = json_decode($raw, true);
            $message = $decoded['error']['message'] ?? $raw;
            return 'MailJinny rejected the message (HTTP ' . $status . '): ' . $message;
        }
        return '';
    }
}
