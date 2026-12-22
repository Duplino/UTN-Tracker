<?php

declare(strict_types=1);

namespace App\Mail;

/**
 * Mensaje de Amazon SNS que llega por HTTPS (así manda SES sus avisos de entrega).
 * Antes de creerle se verifica la firma con el certificado de SNS, que tiene que
 * venir de un host sns.<región>.amazonaws.com. Ver
 * https://docs.aws.amazon.com/sns/latest/dg/sns-verify-signature-of-message.html
 */
final class SnsMessage
{
    private const HOST = '/^sns\.[a-z0-9-]+\.amazonaws\.com$/';

    // Campos firmados de cada tipo, en el orden en que se arma el texto a firmar.
    private const NOTIFICATION_FIELDS = ['Message', 'MessageId', 'Subject', 'Timestamp', 'TopicArn', 'Type'];
    private const SUBSCRIPTION_FIELDS = ['Message', 'MessageId', 'SubscribeURL', 'Timestamp', 'Token', 'TopicArn', 'Type'];

    /** @param callable(string): ?string $fetch baja una URL (el certificado). Se inyecta para los tests. */
    public function __construct(private $fetch = null)
    {
    }

    /** El texto que firma SNS para un mensaje, o null si el tipo no se conoce. */
    public static function stringToSign(array $message): ?string
    {
        $fields = match ($message['Type'] ?? null) {
            'Notification' => self::NOTIFICATION_FIELDS,
            'SubscriptionConfirmation', 'UnsubscribeConfirmation' => self::SUBSCRIPTION_FIELDS,
            default => null,
        };
        if ($fields === null) {
            return null;
        }
        $out = '';
        foreach ($fields as $field) {
            if (!isset($message[$field])) {
                if ($field === 'Subject') {
                    continue; // opcional
                }
                return null;
            }
            $out .= $field . "\n" . $message[$field] . "\n";
        }
        return $out;
    }

    /** URL https de un host de SNS (para el certificado y para confirmar la suscripción). */
    public static function isSnsUrl(?string $url): bool
    {
        if (!is_string($url) || !str_starts_with($url, 'https://')) {
            return false;
        }
        $host = parse_url($url, PHP_URL_HOST);
        return is_string($host) && preg_match(self::HOST, $host) === 1;
    }

    public function verify(array $message): bool
    {
        $text = self::stringToSign($message);
        $certUrl = $message['SigningCertURL'] ?? null;
        $signature = base64_decode((string) ($message['Signature'] ?? ''), true);
        if ($text === null || $signature === false || $signature === '' || !self::isSnsUrl($certUrl)) {
            return false;
        }
        $algorithm = match ((string) ($message['SignatureVersion'] ?? '')) {
            '1' => OPENSSL_ALGO_SHA1,
            '2' => OPENSSL_ALGO_SHA256,
            default => null,
        };
        if ($algorithm === null) {
            return false;
        }
        $pem = $this->certificate((string) $certUrl);
        if ($pem === null) {
            return false;
        }
        $key = openssl_pkey_get_public($pem);
        return $key !== false && openssl_verify($text, $signature, $key, $algorithm) === 1;
    }

    private function certificate(string $url): ?string
    {
        // Cache en disco: SNS usa el mismo certificado por meses.
        $cache = sys_get_temp_dir() . '/sns-cert-' . hash('sha256', $url) . '.pem';
        if (is_file($cache) && filemtime($cache) > time() - 86400) {
            $pem = file_get_contents($cache);
            return $pem !== false && $pem !== '' ? $pem : null;
        }
        $pem = $this->fetch !== null ? ($this->fetch)($url) : self::download($url);
        if ($pem === null || !str_contains($pem, 'BEGIN CERTIFICATE')) {
            return null;
        }
        @file_put_contents($cache, $pem);
        return $pem;
    }

    /** GET simple a un host de SNS. null si falla. */
    public static function download(string $url): ?string
    {
        if (!self::isSnsUrl($url)) {
            return null;
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
        ]);
        $body = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        return is_string($body) && $status === 200 ? $body : null;
    }
}
