<?php

namespace App\Entity;

use App\Entity\Trait\HasUuid;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'contact_message')]
#[ORM\Index(name: 'idx_contact_message_status', columns: ['status', 'created_at'])]
class ContactMessage
{
    use HasUuid;
    #[ORM\Column(length: 160)]
    private string $name;
    #[ORM\Column(length: 190)]
    private string $email;
    #[ORM\Column(length: 180)]
    private string $subject;
    #[ORM\Column(type: 'text')]
    private string $message;
    #[ORM\Column(length: 2)]
    private string $locale;
    #[ORM\Column(length: 30)]
    private string $status = 'new';
    #[ORM\Column]
    private \DateTimeImmutable $createdAt;
    public function __construct(string $name, string $email, string $subject, string $message, string $locale) { $this->initializeUuid(); $this->name = $name; $this->email = mb_strtolower(trim($email)); $this->subject = $subject; $this->message = $message; $this->locale = $locale; $this->createdAt = new \DateTimeImmutable(); }
    public function getStatus(): string { return $this->status; }
    public function setStatus(string $status): self { $this->status = $status; return $this; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getName(): string { return $this->name; }
    public function getEmail(): string { return $this->email; }
    public function getSubject(): string { return $this->subject; }
    public function getMessage(): string { return $this->message; }
    public function getLocale(): string { return $this->locale; }
}
