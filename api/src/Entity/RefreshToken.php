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

    /** Sign-in that opened this session; unknown for the sessions opened before the activity log. */
    #[ORM\Column(name: 'started_at', nullable: true)]
    private ?\DateTimeImmutable $startedAt = null;

    #[ORM\Column(length: 45, nullable: true)]
    private ?string $ip = null;

    #[ORM\Column(length: 190, nullable: true)]
    private ?string $device = null;

    #[ORM\Column(name: 'device_model', length: 80, nullable: true)]
    private ?string $deviceModel = null;

    public function __construct(User $user, string $tokenHash, string $familyId, \DateTimeImmutable $expiresAt)
    {
        $this->initializeUuid();
        $this->user = $user;
        $this->tokenHash = $tokenHash;
        $this->familyId = $familyId;
        $this->expiresAt = $expiresAt;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function openedFrom(?\DateTimeImmutable $startedAt, ?string $ip, ?string $device, ?string $deviceModel): self { $this->startedAt = $startedAt; $this->ip = $ip; $this->device = $device; $this->deviceModel = $deviceModel; return $this; }
    public function getStartedAt(): ?\DateTimeImmutable { return $this->startedAt; }
    public function getDeviceModel(): ?string { return $this->deviceModel; }
    public function getUser(): User { return $this->user; }
    public function getTokenHash(): string { return $this->tokenHash; }
    public function getFamilyId(): string { return $this->familyId; }
    public function getExpiresAt(): \DateTimeImmutable { return $this->expiresAt; }
    public function getRevokedAt(): ?\DateTimeImmutable { return $this->revokedAt; }
    public function getReplacedByHash(): ?string { return $this->replacedByHash; }
    public function revoke(?string $replacedByHash = null): self { $this->revokedAt = new \DateTimeImmutable(); $this->replacedByHash = $replacedByHash; return $this; }
    public function isUsable(\DateTimeImmutable $now): bool { return $this->revokedAt === null && $this->expiresAt > $now; }
}
