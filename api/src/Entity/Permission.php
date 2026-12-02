<?php

namespace App\Entity;

use App\Util\UuidGenerator;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'permission')]
#[ORM\UniqueConstraint(name: 'uniq_permission_module_action', columns: ['module', 'action'])]
class Permission
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid', unique: true)]
    private string $id;

    #[ORM\Column(length: 80)]
    private string $module;

    #[ORM\Column(length: 80)]
    private string $action;

    #[ORM\Column(length: 160)]
    private string $label;

    #[ORM\Column(options: ['default' => true])]
    private bool $active = true;

    /** @var Collection<int, Role> */
    #[ORM\ManyToMany(targetEntity: Role::class, mappedBy: 'permissions')]
    private Collection $roles;

    public function __construct(string $module, string $action, string $label)
    {
        $this->id = UuidGenerator::generate();
        $this->module = $module;
        $this->action = $action;
        $this->label = $label;
        $this->roles = new ArrayCollection();
    }

    public function getId(): string { return $this->id; }
    public function getModule(): string { return $this->module; }
    public function getAction(): string { return $this->action; }
    public function getCode(): string { return $this->module . '.' . $this->action; }
    public function getLabel(): string { return $this->label; }
    public function setLabel(string $label): self { $this->label = $label; return $this; }
    public function isActive(): bool { return $this->active; }
    public function setActive(bool $active): self { $this->active = $active; return $this; }

    /** @return Collection<int, Role> */
    public function getRoles(): Collection { return $this->roles; }

    public function addRole(Role $role): self
    {
        if (!$this->roles->contains($role)) {
            $this->roles->add($role);
        }

        return $this;
    }

    public function removeRole(Role $role): self
    {
        $this->roles->removeElement($role);
        return $this;
    }
}
