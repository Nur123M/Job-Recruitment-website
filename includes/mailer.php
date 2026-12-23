<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/functions.php';

/**
 * Send an email. Always writes to email_log; if MAIL_ENABLED and PHPMailer
 * is available, actually sends via SMTP.
 *
 * @return bool  true if queued (logged) successfully — not necessarily "sent"
 */
function send_email(string $to, string $subject, string $body): bool
{
    $to      = trim($to);
    $subject = trim($subject);

    if (!is_valid_email($to)) {
        return false;
    }

    // 1) Log to email_log
    $logId = null;
    try {
        $pdo = db();
        $pdo->prepare("
            INSERT INTO email_log (to_email, subject, body, status, created_at)
            VALUES (:to, :s, :b, 'queued', NOW())
        ")->execute([':to' => $to, ':s' => $subject, ':b' => $body]);
        $logId = (int) $pdo->lastInsertId();
    } catch (Throwable $e) {
        error_log('send_email log failed: ' . $e->getMessage());
    }

    // 2) If mail disabled, stop here — logged only
    if (!MAIL_ENABLED) {
        if ($logId) {
            try {
                db()->prepare("UPDATE email_log SET status = 'sent', sent_at = NOW() WHERE email_id = :id")
                    ->execute([':id' => $logId]);
            } catch (Throwable $e) { /* ignore */ }
        }
        return true;
    }

    // 3) Real send via PHPMailer
    $autoload = __DIR__ . '/../vendor/autoload.php';
    if (!file_exists($autoload)) {
        if ($logId) {
            try {
                db()->prepare("UPDATE email_log SET status = 'failed', error_msg = :e WHERE email_id = :id")
                    ->execute([':e' => 'PHPMailer not installed', ':id' => $logId]);
            } catch (Throwable $ex) { /* ignore */ }
        }
        return false;
    }
    require_once $autoload;

    try {
        $mail = new PHPMailer\PHPMailer\PHPMailer(true);
        $mail->isSMTP();
        $mail->Host       = SMTP_HOST;
        $mail->SMTPAuth   = true;
        $mail->Username   = SMTP_USER;
        $mail->Password   = SMTP_PASS;
        $mail->SMTPSecure = SMTP_SECURE;
        $mail->Port       = SMTP_PORT;
        $mail->CharSet    = 'UTF-8';

        $mail->setFrom(MAIL_FROM_ADDRESS, MAIL_FROM_NAME);
        $mail->addAddress($to);
        $mail->isHTML(false);
        $mail->Subject = $subject;
        $mail->Body    = $body;

        $mail->send();

        if ($logId) {
            db()->prepare("UPDATE email_log SET status = 'sent', sent_at = NOW() WHERE email_id = :id")
                ->execute([':id' => $logId]);
        }
        return true;
    } catch (Throwable $e) {
        error_log('send_email failed: ' . $e->getMessage());
        if ($logId) {
            try {
                db()->prepare("UPDATE email_log SET status = 'failed', error_msg = :e WHERE email_id = :id")
                    ->execute([':e' => mb_substr($e->getMessage(), 0, 250), ':id' => $logId]);
            } catch (Throwable $ex) { /* ignore */ }
        }
        return false;
    }
}

/**
 * Look up the email address for a user id.
 */
function user_email_by_id(int $userId): ?string
{
    try {
        $stmt = db()->prepare("SELECT user_email FROM users WHERE user_id = :u LIMIT 1");
        $stmt->execute([':u' => $userId]);
        $email = $stmt->fetchColumn();
        return $email ?: null;
    } catch (Throwable $e) {
        return null;
    }
}