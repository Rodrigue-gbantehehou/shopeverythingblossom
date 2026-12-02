<?php

namespace App\Entity;

use App\Util\UuidGenerator;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'user_role')]
#[ORM\UniqueConstraint(name: 'uniq_role_code', columns: ['code'])]
class Role
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid', unique: true)]
    private string $id;

    #[ORM\Column(length: 80)]
    private string $code;

    #[ORM\Column(length: 120)]
    private string $name;

    #[ORM\Column(options: ['default' => true])]
    private bool $active = true;

    /** @var Collection<int, User> */
    #[ORM\ManyToMany(targetEntity: User::class, mappedBy: 'assignedRoles')]
    private Collection $users;

    /** @var Collection<int, Permission> */
    #[ORM\ManyToMany(targetEntity: Permission::class, inversedBy: 'roles')]
    #[ORM\JoinTable(name: 'role_permission_assignment')]
    private Collection $permissions;

    public function __construct(string $code, string $name)
    {
        $this->id = UuidGenerator::generate();
        $this->code = $code;
        $this->name = $name;
        $this->users = new ArrayCollection();
        $this->permissions = new ArrayCollection();
    }

    public function getId(): string { return $this->id; }
    public function getCode(): string { return $this->code; }
    public function setCode(string $code): self { $this->code = $code; return $this; }
    public function getName(): string { return $this->name; }
    public function setName(string $name): self { $this->name = $name; return $this; }
    public function isActive(): bool { return $this->active; }
    public function setActive(bool $active): self { $this->active = $active; return $this; }

    /** @return Collection<int, User> */
    public function getUsers(): Collection { return $this->users; }

    public function addUser(User $user): self
    {
        if (!$this->users->contains($user)) {
            $this->users->add($user);
        }

        return $this;
    }

    public function removeUser(User $user): self
    {
        $this->users->removeElement($user);
        return $this;
    }

    /** @return Collection<int, Permission> */
    public function getPermissions(): Collection { return $this->permissions; }

    public function addPermission(Permission $permission): self
    {
        if (!$this->permissions->contains($permission)) {
            $this->permissions->add($permission);
            $permission->addRole($this);
        }

        return $this;
    }

    public function removePermission(Permission $permission): self
    {
        if ($this->permissions->removeElement($permission)) {
            $permission->removeRole($this);
        }
        return $this;
    }

    /** @param iterable<Permission> $permissions */
    public function replacePermissions(iterable $permissions): self
    {
        foreach ($this->permissions->toArray() as $permission) {
            $this->removePermission($permission);
        }
        foreach ($permissions as $permission) {
            $this->addPermission($permission);
        }
        return $this;
    }

    public function hasPermission(string $code): bool
    {
        foreach ($this->permissions as $permission) {
            if ($permission->isActive() && $permission->getCode() === $code) {
                return true;
            }
        }

        return false;
    }
}
