<?php

/**
 * PageDock Transactional Mailer
 *
 * Sends transactional notifications (form leads, new orders, collaborator invites)
 * via Resend HTTP API when RESEND_API_KEY is configured, or falls back safely.
 */
class Mailer {

    public static function isConfigured(): bool {
        return getenv('RESEND_API_KEY') !== false && trim((string)getenv('RESEND_API_KEY')) !== '';
    }

    public static function send(string $to, string $subject, string $htmlBody): bool {
        $to = trim($to);
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $from = getenv('MAIL_FROM') ?: 'PageDock <notifications@pagedock.app>';
        $apiKey = trim((string)(getenv('RESEND_API_KEY') ?: ''));

        if ($apiKey !== '') {
            $payload = json_encode([
                'from' => $from,
                'to' => [$to],
                'subject' => $subject,
                'html' => $htmlBody,
            ], JSON_UNESCAPED_UNICODE);

            $ctx = stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'header' => "Authorization: Bearer {$apiKey}\r\nContent-Type: application/json\r\n",
                    'content' => $payload,
                    'timeout' => 3.0,
                    'ignore_errors' => true,
                ],
            ]);
            $resp = @file_get_contents('https://api.resend.com/emails', false, $ctx);
            $statusLine = $http_response_header[0] ?? '';
            return str_contains($statusLine, ' 200 ') || str_contains($statusLine, ' 201 ');
        }

        // Local/dev fallback: no-op unless explicitly enabled
        return true;
    }

    public static function notifySiteOwner(int $siteId, string $subject, string $htmlBody): bool {
        $db = Database::getConnection();
        $stmt = $db->prepare("SELECT u.email FROM sites s JOIN users u ON u.id = s.user_id WHERE s.id = ?");
        $stmt->execute([$siteId]);
        $email = $stmt->fetchColumn();
        if (!$email) {
            return false;
        }
        return self::send((string)$email, $subject, $htmlBody);
    }
}
