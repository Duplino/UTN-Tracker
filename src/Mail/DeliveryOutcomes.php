<?php

declare(strict_types=1);

namespace App\Mail;

// Lo que SesEvents necesita guardar (lo implementa EmailRepository; en los tests, uno falso).
interface DeliveryOutcomes
{
    public function recordOutcome(int $campaignId, string $email, string $outcome, ?string $detail, string $atUtc): void;

    public function suppress(string $email, string $reason, ?string $detail): void;

    public function unsubscribeEmail(string $email): void;
}
