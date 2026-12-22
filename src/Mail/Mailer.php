<?php

declare(strict_types=1);

namespace App\Mail;

use App\Config\Env;
use PHPMailer\PHPMailer\Exception as MailerException;
use PHPMailer\PHPMailer\PHPMailer;
use RuntimeException;

// Manda un mail por SMTP (Amazon SES en producción, ver las variables MAIL_* en
// .env.example). Con MAIL_ENABLED distinto de "true" no manda nada: lo escribe en el
// log y lo da por enviado, así desarrollo y los tests no necesitan un servidor de mail.
final class Mailer
{
    public function __construct(private array $config)
    {
    }

    public static function fromEnv(): self
    {
        return new self([
            'enabled' => Env::get('MAIL_ENABLED') === 'true',
            'host' => (string) Env::get('MAIL_HOST', ''),
            'port' => (int) Env::get('MAIL_PORT', '587'),
            'username' => (string) Env::get('MAIL_USERNAME', ''),
            'password' => (string) Env::get('MAIL_PASSWORD', ''),
            'from' => (string) Env::get('MAIL_FROM', 'notificaciones@utntracker.com.ar'),
            'fromName' => (string) Env::get('MAIL_FROM_NAME', EmailTemplate::BRAND),
            'replyTo' => (string) Env::get('MAIL_REPLY_TO', ''),
            'configurationSet' => (string) Env::get('MAIL_CONFIGURATION_SET', ''),
        ]);
    }

    public function isEnabled(): bool
    {
        return !empty($this->config['enabled']);
    }

    public function fromAddress(): string
    {
        return (string) $this->config['from'];
    }

    /**
     * @param array{html: string, text: string} $content
     * @param array<string, string> $headers headers extra (por ejemplo X-UTN-Campaign, ver SesEvents)
     * @throws RuntimeException si el servidor rechaza el mail.
     */
    public function send(string $to, ?string $toName, string $subject, array $content, ?string $unsubscribeUrl, array $headers = []): void
    {
        if (!$this->isEnabled()) {
            error_log("mail (MAIL_ENABLED apagado, no se manda): to={$to} subject={$subject}");
            return;
        }

        $mail = new PHPMailer(true);
        try {
            $mail->isSMTP();
            $mail->Host = (string) $this->config['host'];
            $mail->Port = (int) $this->config['port'];
            $mail->SMTPAuth = true;
            $mail->Username = (string) $this->config['username'];
            $mail->Password = (string) $this->config['password'];
            // 465 es TLS directo; cualquier otro puerto (587, 2587, 25) arranca en texto y sube con STARTTLS.
            $mail->SMTPSecure = $mail->Port === 465 ? PHPMailer::ENCRYPTION_SMTPS : PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Timeout = 20;
            $mail->CharSet = PHPMailer::CHARSET_UTF8;
            $mail->Encoding = PHPMailer::ENCODING_BASE64;

            $mail->setFrom((string) $this->config['from'], (string) $this->config['fromName']);
            if ($this->config['replyTo'] !== '') {
                $mail->addReplyTo((string) $this->config['replyTo']);
            }
            $mail->addAddress($to, (string) $toName);
            $mail->Subject = $subject;
            $mail->isHTML(true);
            $mail->Body = $content['html'];
            $mail->AltBody = $content['text'];

            // Botón "Desuscribirse" de Gmail y compañía (RFC 8058): hacen un POST a este link.
            if ($unsubscribeUrl !== null) {
                $mail->addCustomHeader('List-Unsubscribe', '<' . $unsubscribeUrl . '>');
                $mail->addCustomHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
            }
            foreach ($headers as $name => $value) {
                $mail->addCustomHeader($name, $value);
            }
            if ($this->config['configurationSet'] !== '') {
                $mail->addCustomHeader('X-SES-CONFIGURATION-SET', (string) $this->config['configurationSet']);
            }

            $mail->send();
        } catch (MailerException $e) {
            throw new RuntimeException(mb_substr($mail->ErrorInfo ?: $e->getMessage(), 0, 250), 0, $e);
        }
    }
}
