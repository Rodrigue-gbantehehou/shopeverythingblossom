<?php

namespace App\Entity\Trait;

use App\Util\UuidGenerator;
use Doctrine\ORM\Mapping as ORM;

trait HasUuid
{
    #[ORM\Id]
    #[ORM\Column(type: 'guid', unique: true)]
    private string $id;

    protected function initializeUuid(): void
    {
        $this->id = UuidGenerator::generate();
    }

    public function getId(): string
    {
        return $this->id;
    }
}
