<?php

namespace App\Entity;

use App\Entity\Trait\HasUuid;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'site_setting')]
#[ORM\UniqueConstraint(name: 'uniq_site_setting_key', columns: ['setting_key'])]
class SiteSetting
{
    use HasUuid;
    #[ORM\Column(name: 'setting_key', length: 120)]
    private string $key;
    #[ORM\Column(type: 'json')]
    private mixed $value;
    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;
    public function __construct(string $key, mixed $value) { $this->initializeUuid(); $this->key = $key; $this->value = $value; $this->updatedAt = new \DateTimeImmutable(); }
    public function getKey(): string { return $this->key; }
    public function getValue(): mixed { return $this->value; }
    public function setValue(mixed $value): self { $this->value = $value; $this->updatedAt = new \DateTimeImmutable(); return $this; }
}
