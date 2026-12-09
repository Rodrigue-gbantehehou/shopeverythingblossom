<?php

namespace App\Entity;

use App\Repository\UserRepository;
use App\Util\UuidGenerator;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'user_account')]
#[ORM\UniqueConstraint(name: 'uniq_user_email', columns: ['email'])]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid', unique: true)]
    private string $id;

    #[Assert\NotBlank]
    #[Assert\Email]
    #[ORM\Column(length: 190)]
    private string $email;

    #[Assert\Email]
    #[ORM\Column(name: 'pending_email', length: 190, nullable: true)]
    private ?string $pendingEmail = null;

    #[ORM\Column(length: 255)]
    private string $password = '';

    #[ORM\Column(options: ['default' => true])]
    private bool $active = true;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $emailVerifiedAt = null;

    #[ORM\Column(name: 'email_verification_token_hash', length: 64, nullable: true)]
    private ?string $emailVerificationTokenHash = null;

    #[ORM\Column(name: 'email_verification_expires_at', nullable: true)]
    private ?\DateTimeImmutable $emailVerificationExpiresAt = null;

    #[ORM\Column(name: 'password_reset_token_hash', length: 64, nullable: true)]
    private ?string $passwordResetTokenHash = null;

    #[ORM\Column(name: 'password_reset_expires_at', nullable: true)]
    private ?\DateTimeImmutable $passwordResetExpiresAt = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** @var Collection<int, Role> */
    #[ORM\ManyToMany(targetEntity: Role::class, inversedBy: 'users')]
    #[ORM\JoinTable(name: 'user_role_assignment')]
    private Collection $assignedRoles;

    public function __construct(string $email)
    {
        $this->id = UuidGenerator::generate();
        $this->setEmail($email);
        $this->createdAt = new \DateTimeImmutable();
        $this->assignedRoles = new ArrayCollection();
    }

    public function getId(): string { return $this->id; }
    public function getEmail(): string { return $this->email; }
    public function setEmail(string $email): self { $this->email = mb_strtolower(trim($email)); return $this; }
    public function getPendingEmail(): ?string { return $this->pendingEmail; }
    public function setPendingEmail(?string $email): self { $this->pendingEmail = $email === null ? null : mb_strtolower(trim($email)); return $this; }
    public function getUserIdentifier(): string { return $this->email; }
    public function getPassword(): string { return $this->password; }
    public function setPassword(string $password): self { $this->password = $password; return $this; }
    public function isActive(): bool { return $this->active; }
    public function setActive(bool $active): self { $this->active = $active; return $this; }
    public function getEmailVerifiedAt(): ?\DateTimeImmutable { return $this->emailVerifiedAt; }
    public function setEmailVerifiedAt(?\DateTimeImmutable $verifiedAt): self { $this->emailVerifiedAt = $verifiedAt; return $this; }
    public function getEmailVerificationTokenHash(): ?string { return $this->emailVerificationTokenHash; }
    public function getEmailVerificationExpiresAt(): ?\DateTimeImmutable { return $this->emailVerificationExpiresAt; }
    public function setEmailVerification(string $tokenHash, \DateTimeImmutable $expiresAt): self { $this->emailVerificationTokenHash = $tokenHash; $this->emailVerificationExpiresAt = $expiresAt; return $this; }
    public function clearEmailVerification(): self { $this->emailVerificationTokenHash = null; $this->emailVerificationExpiresAt = null; return $this; }
    public function getPasswordResetTokenHash(): ?string { return $this->passwordResetTokenHash; }
    public function getPasswordResetExpiresAt(): ?\DateTimeImmutable { return $this->passwordResetExpiresAt; }
    public function setPasswordReset(string $tokenHash, \DateTimeImmutable $expiresAt): self { $this->passwordResetTokenHash = $tokenHash; $this->passwordResetExpiresAt = $expiresAt; return $this; }
    public function clearPasswordReset(): self { $this->passwordResetTokenHash = null; $this->passwordResetExpiresAt = null; return $this; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }

    /** @return Collection<int, Role> */
    public function getAssignedRoles(): Collection { return $this->assignedRoles; }

    public function addRole(Role $role): self
    {
        if (!$this->assignedRoles->contains($role)) {
            $this->assignedRoles->add($role);
            $role->addUser($this);
        }

        return $this;
    }

    public function removeRole(Role $role): self
    {
        if ($this->assignedRoles->removeElement($role)) {
            $role->removeUser($this);
        }
        return $this;
    }

    /** @param iterable<Role> $roles */
    public function replaceRoles(iterable $roles): self
    {
        foreach ($this->assignedRoles->toArray() as $role) {
            $this->removeRole($role);
        }
        foreach ($roles as $role) {
            $this->addRole($role);
        }
        return $this;
    }

    /** @return list<string> Dynamic role codes assigned through administration. */
    public function getRoles(): array
    {
        $codes = [];
        foreach ($this->assignedRoles as $role) {
            if ($role->isActive()) {
                $codes[] = $role->getCode();
            }
        }

        return array_values(array_unique($codes));
    }

    public function hasPermission(string $permissionCode): bool
    {
        if (!$this->active) {
            return false;
        }

        foreach ($this->assignedRoles as $role) {
            if ($role->isActive() && $role->hasPermission($permissionCode)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> Active permission codes from active assigned roles. */
    public function getActivePermissionCodes(): array
    {
        if (!$this->active) {
            return [];
        }

        $codes = [];
        foreach ($this->assignedRoles as $role) {
            if (!$role->isActive()) {
                continue;
            }

            foreach ($role->getPermissions() as $permission) {
                if ($permission->isActive()) {
                    $codes[] = $permission->getCode();
                }
            }
        }

        $codes = array_values(array_unique($codes));
        sort($codes, SORT_STRING);

        return $codes;
    }

    public function eraseCredentials(): void
    {
    }
}
