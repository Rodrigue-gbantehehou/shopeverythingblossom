<?php

namespace App\Entity;

use App\Entity\Trait\HasUuid;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'payment_webhook_receipt')]
#[ORM\UniqueConstraint(name: 'uniq_payment_webhook_provider_event', columns: ['provider', 'event_id'])]
class PaymentWebhookReceipt
{
    use HasUuid;

    #[ORM\Column(length: 80)]
    private string $provider;

    #[ORM\Column(name: 'event_id', length: 190)]
    private string $eventId;

    #[ORM\Column]
    private \DateTimeImmutable $receivedAt;

    public function __construct(string $provider, string $eventId)
    {
        $this->initializeUuid();
        $this->provider = $provider;
        $this->eventId = $eventId;
        $this->receivedAt = new \DateTimeImmutable();
    }
}
