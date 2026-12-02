<?php

namespace App\Entity;

use App\Entity\Trait\HasUuid;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'order_status_history')]
class OrderStatusHistory
{
    use HasUuid;

    #[ORM\ManyToOne(targetEntity: CustomerOrder::class, inversedBy: 'statusHistory')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private CustomerOrder $order;

    #[ORM\Column(length: 40)]
    private string $status;

    #[ORM\Column(length: 500, nullable: true)]
    private ?string $note;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(string $status, ?string $note = null)
    {
        $this->initializeUuid();
        $this->status = $status;
        $this->note = $note;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getOrder(): CustomerOrder { return $this->order; }
    public function setOrder(CustomerOrder $order): self { $this->order = $order; return $this; }
    public function getStatus(): string { return $this->status; }
    public function getNote(): ?string { return $this->note; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
}
