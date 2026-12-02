<?php

namespace App\Entity;

use App\Entity\Trait\HasUuid;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'newsletter_subscriber')]
#[ORM\UniqueConstraint(name: 'uniq_newsletter_email', columns: ['email'])]
class NewsletterSubscriber
{
    use HasUuid;
    #[Assert\Email]
    #[ORM\Column(length: 190)]
    private string $email;
    #[ORM\Column(length: 2)]
    private string $locale;
    #[ORM\Column]
    private \DateTimeImmutable $consentAt;
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $confirmedAt = null;
    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $unsubscribedAt = null;
    #[ORM\Column(name: 'unsubscribe_token_version', length: 64)]
    private string $unsubscribeTokenVersion;
    public function __construct(string $email, string $locale, \DateTimeImmutable $consentAt) { $this->initializeUuid(); $this->email = mb_strtolower(trim($email)); $this->locale = $locale; $this->consentAt = $consentAt; $this->unsubscribeTokenVersion = bin2hex(random_bytes(32)); }
    public function getEmail(): string { return $this->email; }
    public function getLocale(): string { return $this->locale; }
    public function getConsentAt(): \DateTimeImmutable { return $this->consentAt; }
    public function getConfirmedAt(): ?\DateTimeImmutable { return $this->confirmedAt; }
    public function getUnsubscribedAt(): ?\DateTimeImmutable { return $this->unsubscribedAt; }
    public function getUnsubscribeTokenVersion(): string { return $this->unsubscribeTokenVersion; }
    public function confirm(): self { $this->confirmedAt = new \DateTimeImmutable(); return $this; }
    public function unsubscribe(): self { $this->unsubscribedAt = new \DateTimeImmutable(); $this->rotateUnsubscribeTokenVersion(); return $this; }
    public function resubscribe(string $locale, \DateTimeImmutable $consentAt): self { $this->locale = $locale; $this->consentAt = $consentAt; $this->confirmedAt = null; $this->unsubscribedAt = null; $this->rotateUnsubscribeTokenVersion(); return $this; }
    private function rotateUnsubscribeTokenVersion(): void { $this->unsubscribeTokenVersion = bin2hex(random_bytes(32)); }
}
