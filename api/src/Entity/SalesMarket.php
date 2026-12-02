<?php

namespace App\Entity;

use App\Entity\Trait\HasUuid;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'sales_market')]
#[ORM\UniqueConstraint(name: 'uniq_sales_market_country', columns: ['country_code'])]
class SalesMarket
{
    use HasUuid;

    #[ORM\Column(length: 2)]
    private string $countryCode;

    #[ORM\Column(length: 3)]
    private string $currency;

    #[ORM\Column(options: ['default' => true])]
    private bool $active = true;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column]
    private \DateTimeImmutable $updatedAt;

    public function __construct(string $countryCode, string $currency, bool $active = true)
    {
        $this->initializeUuid();
        $this->countryCode = strtoupper($countryCode);
        $this->currency = strtoupper($currency);
        $this->active = $active;
        $this->createdAt = $this->updatedAt = new \DateTimeImmutable();
    }

    public function getCountryCode(): string { return $this->countryCode; }
    public function setCountryCode(string $countryCode): self { $this->countryCode = strtoupper($countryCode); $this->touch(); return $this; }
    public function getCurrency(): string { return $this->currency; }
    public function setCurrency(string $currency): self { $this->currency = strtoupper($currency); $this->touch(); return $this; }
    public function isActive(): bool { return $this->active; }
    public function setActive(bool $active): self { $this->active = $active; $this->touch(); return $this; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getUpdatedAt(): \DateTimeImmutable { return $this->updatedAt; }

    private function touch(): void { $this->updatedAt = new \DateTimeImmutable(); }
}
