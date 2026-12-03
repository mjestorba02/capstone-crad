<?php
/*
|--------------------------------------------------------------------------
| SMTP MAILER (PHPMailer)
|--------------------------------------------------------------------------
| Credentials live in config/mail.php.
*/

require_once __DIR__ . '/../vendor/autoload.php';

use PHPMailer\PHPMailer\Exception as MailException;
use PHPMailer\PHPMailer\PHPMailer;

function crad_mail_config(): array
{
    static $config = null;
    if ($config === null) {
        $file = __DIR__ . '/../config/mail.php';
        $config = is_file($file) ? (array) require $file : [];
    }

    return $config;
}

function crad_mail_configured(): bool
{
    $config = crad_mail_config();

    return trim((string) ($config['host'] ?? '')) !== ''
        && trim((string) ($config['username'] ?? '')) !== ''
        && (string) ($config['password'] ?? '') !== '';
}

function crad_otp_enabled(): bool
{
    return !empty(crad_mail_config()['otp_enabled']) && crad_mail_configured();
}

/** @return array{0: bool, 1: string} [sent, error message] */
function crad_send_mail(string $toEmail, string $toName, string $subject, string $html, string $text): array
{
    if (!crad_mail_configured()) {
        return [false, 'SMTP credentials are not configured.'];
    }

    $config = crad_mail_config();
    $fromEmail = trim((string) ($config['from_email'] ?? '')) ?: trim((string) $config['username']);
    if (!filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
        return [false, 'Sender address "' . $fromEmail . '" is not a valid email. Set from_email in config/mail.php.'];
    }

    $mail = new PHPMailer(true);

    try {
        $mail->isSMTP();
        $mail->Host = (string) $config['host'];
        $mail->Port = (int) ($config['port'] ?? 587);
        $mail->SMTPAuth = true;
        $mail->Username = (string) $config['username'];
        $mail->Password = (string) $config['password'];
        $encryption = strtolower((string) ($config['encryption'] ?? 'tls'));
        if ($encryption === 'ssl') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
        } elseif ($encryption === 'tls') {
            $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        } else {
            $mail->SMTPSecure = '';
            $mail->SMTPAutoTLS = false;
        }
        $mail->Timeout = 15;
        $mail->CharSet = 'UTF-8';

        $mail->setFrom($fromEmail, (string) ($config['from_name'] ?? 'CRAD Research Management System'));
        $mail->addAddress($toEmail, $toName);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body = $html;
        $mail->AltBody = $text;
        $mail->send();

        return [true, ''];
    } catch (MailException $exception) {
        error_log('SMTP send failed: ' . $mail->ErrorInfo);

        return [false, $mail->ErrorInfo ?: $exception->getMessage()];
    }
}
