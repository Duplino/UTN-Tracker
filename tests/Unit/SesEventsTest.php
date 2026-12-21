<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Mail\DeliveryOutcomes;
use App\Mail\SesEvents;
use App\Mail\SnsMessage;
use PHPUnit\Framework\TestCase;

final class SesEventsTest extends TestCase
{
    private function recorder(): DeliveryOutcomes
    {
        return new class implements DeliveryOutcomes {
            public array $calls = [];

            public function recordOutcome(int $campaignId, string $email, string $outcome, ?string $detail, string $atUtc): void
            {
                $this->calls[] = ['outcome', $campaignId, $email, $outcome, $detail, $atUtc];
            }

            public function suppress(string $email, string $reason, ?string $detail): void
            {
                $this->calls[] = ['suppress', $email, $reason];
            }

            public function unsubscribeEmail(string $email): void
            {
                $this->calls[] = ['unsubscribe', $email];
            }
        };
    }

    private static function mail(?string $campaign = '12'): array
    {
        $headers = [['name' => 'From', 'value' => 'x@y']];
        if ($campaign !== null) {
            $headers[] = ['name' => 'x-utn-campaign', 'value' => $campaign];
        }
        return ['timestamp' => '2026-12-21T20:00:00.000Z', 'destination' => ['a@test.com'], 'headers' => $headers];
    }

    public function testDelivery(): void
    {
        $repo = $this->recorder();
        (new SesEvents($repo))->apply([
            'eventType' => 'Delivery',
            'mail' => self::mail(),
            'delivery' => ['timestamp' => '2026-12-21T17:00:05.000-03:00', 'recipients' => ['a@test.com']],
        ]);
        $this->assertSame([['outcome', 12, 'a@test.com', 'delivered', null, '2026-12-21 20:00:05']], $repo->calls);
    }

    public function testPermanentBounceSuppressesButTransientDoesNot(): void
    {
        $repo = $this->recorder();
        $events = new SesEvents($repo);
        $events->apply([
            'eventType' => 'Bounce',
            'mail' => self::mail(),
            'bounce' => ['bounceType' => 'Permanent', 'bounceSubType' => 'General', 'timestamp' => '2026-12-21T20:01:00Z',
                'bouncedRecipients' => [['emailAddress' => 'a@test.com', 'diagnosticCode' => 'smtp; 550 no such user']]],
        ]);
        $events->apply([
            'eventType' => 'Bounce',
            'mail' => self::mail(),
            'bounce' => ['bounceType' => 'Transient', 'bounceSubType' => 'MailboxFull', 'bouncedRecipients' => [['emailAddress' => 'b@test.com']]],
        ]);
        $this->assertSame(['outcome', 12, 'a@test.com', 'bounced', 'Permanent General: smtp; 550 no such user', '2026-12-21 20:01:00'], $repo->calls[0]);
        $this->assertSame(['suppress', 'a@test.com', 'bounce'], $repo->calls[1]);
        $this->assertSame('b@test.com', $repo->calls[2][2]);
        $this->assertCount(3, $repo->calls);
    }

    public function testComplaintSuppressesAndUnsubscribes(): void
    {
        $repo = $this->recorder();
        (new SesEvents($repo))->apply([
            'eventType' => 'Complaint',
            'mail' => self::mail(),
            'complaint' => ['complaintFeedbackType' => 'abuse', 'complainedRecipients' => [['emailAddress' => 'a@test.com']]],
        ]);
        $this->assertSame('complained', $repo->calls[0][3]);
        $this->assertSame(['suppress', 'a@test.com', 'complaint'], $repo->calls[1]);
        $this->assertSame(['unsubscribe', 'a@test.com'], $repo->calls[2]);
    }

    public function testMailsFromOutsideThePanelOnlyAffectSuppressions(): void
    {
        $repo = $this->recorder();
        $events = new SesEvents($repo);
        $events->apply(['eventType' => 'Delivery', 'mail' => self::mail(null), 'delivery' => ['recipients' => ['a@test.com']]]);
        $events->apply(['eventType' => 'Bounce', 'mail' => self::mail(null),
            'bounce' => ['bounceType' => 'Permanent', 'bouncedRecipients' => [['emailAddress' => 'a@test.com']]]]);
        $this->assertSame([['suppress', 'a@test.com', 'bounce']], $repo->calls);
        $this->assertNull(SesEvents::campaignId(['headers' => [['name' => 'X-UTN-Campaign', 'value' => '1; drop']]]));
    }

    public function testDelayAndReject(): void
    {
        $repo = $this->recorder();
        $events = new SesEvents($repo);
        $events->apply(['eventType' => 'DeliveryDelay', 'mail' => self::mail(),
            'deliveryDelay' => ['delayType' => 'MailboxFull', 'delayedRecipients' => ['emailAddress' => 'a@test.com']]]);
        $events->apply(['eventType' => 'Reject', 'mail' => self::mail(), 'reject' => ['reason' => 'Bad content']]);
        $this->assertSame(['delayed', 'MailboxFull'], [$repo->calls[0][3], $repo->calls[0][4]]);
        $this->assertSame(['rejected', 'Bad content'], [$repo->calls[1][3], $repo->calls[1][4]]);
        $this->assertSame('ignored Open', $events->apply(['eventType' => 'Open', 'mail' => self::mail()]));
    }

    public function testSnsSignature(): void
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $csr = openssl_csr_new(['commonName' => 'sns.us-east-2.amazonaws.com'], $key);
        $cert = openssl_csr_sign($csr, null, $key, 1);
        openssl_x509_export($cert, $pem);

        $certUrl = 'https://sns.us-east-2.amazonaws.com/SimpleNotificationService-test-' . bin2hex(random_bytes(6)) . '.pem';
        $fetched = [];
        $sns = new SnsMessage(function (string $url) use ($pem, &$fetched) {
            $fetched[] = $url;
            return $pem;
        });

        $message = [
            'Type' => 'Notification',
            'MessageId' => 'abc',
            'TopicArn' => 'arn:aws:sns:us-east-2:1:t',
            'Message' => '{"eventType":"Delivery"}',
            'Timestamp' => '2026-12-21T20:00:00.000Z',
            'SignatureVersion' => '2',
            'SigningCertURL' => $certUrl,
        ];
        openssl_sign((string) SnsMessage::stringToSign($message), $signature, $key, OPENSSL_ALGO_SHA256);
        $message['Signature'] = base64_encode($signature);

        $this->assertTrue($sns->verify($message));
        $this->assertSame([$certUrl], $fetched);

        $tampered = $message;
        $tampered['Message'] = '{"eventType":"Complaint"}';
        $this->assertFalse($sns->verify($tampered));

        $otherHost = $message;
        $otherHost['SigningCertURL'] = 'https://evil.example.com/cert.pem';
        $this->assertFalse($sns->verify($otherHost));

        $this->assertFalse(SnsMessage::isSnsUrl('http://sns.us-east-2.amazonaws.com/x'));
        $this->assertFalse(SnsMessage::isSnsUrl('https://sns.us-east-2.amazonaws.com.evil.com/x'));
        $this->assertTrue(SnsMessage::isSnsUrl('https://sns.us-east-2.amazonaws.com/?Action=ConfirmSubscription'));
    }
}
