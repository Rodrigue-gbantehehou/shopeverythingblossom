<?php

namespace App\Entity;

use App\Entity\Trait\HasUuid;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'refresh_token')]
#[ORM\UniqueConstraint(name: 'uniq_refresh_token_hash', columns: ['token_hash'])]
#[ORM\Index(name: 'idx_refresh_token_family', columns: ['family_id'])]
class RefreshToken
{
    use HasUuid;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\Column(name: 'token_hash', length: 64)]
    private string $tokenHash;

    #[ORM\Column(name: 'family_id', type: 'guid')]
    private string $familyId;

    #[ORM\Column]
    private \DateTimeImmutable $expiresAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $revokedAt = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $replacedByHash = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(User $user, string $tokenHash, string $familyId, \DateTimeImmutable $expiresAt)
    {
        $this->initializeUuid();
        $this->user = $user;
        $this->tokenHash = $tokenHash;
        $this->familyId = $familyId;
        $this->expiresAt = $expiresAt;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getUser(): User { return $this->user; }
    public function getTokenHash(): string { return $this->tokenHash; }
    public function getFamilyId(): string { return $this->familyId; }
    public function getExpiresAt(): \DateTimeImmutable { return $this->expiresAt; }
    public function getRevokedAt(): ?\DateTimeImmutable { return $this->revokedAt; }
    public function getReplacedByHash(): ?string { return $this->replacedByHash; }
    public function revoke(?string $replacedByHash = null): self { $this->revokedAt = new \DateTimeImmutable(); $this->replacedByHash = $replacedByHash; return $this; }
    public function isUsable(\DateTimeImmutable $now): bool { return $this->revokedAt === null && $this->expiresAt > $now; }
}
