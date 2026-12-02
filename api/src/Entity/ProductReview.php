<?php

namespace App\Entity;

use App\Entity\Trait\HasUuid;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'product_review')]
#[ORM\Index(name: 'idx_review_product_status', columns: ['product_id', 'status'])]
class ProductReview
{
    use HasUuid;
    #[ORM\ManyToOne(targetEntity: Product::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Product $product;
    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $author;
    #[ORM\Column]
    private int $rating;
    #[ORM\Column(length: 2)]
    private string $locale;
    #[ORM\Column(length: 180, nullable: true)]
    private ?string $title;
    #[ORM\Column(type: 'text')]
    private string $content;
    #[ORM\Column(length: 30)]
    private string $status = 'pending';
    #[ORM\Column]
    private \DateTimeImmutable $createdAt;
    public function __construct(Product $product, int $rating, string $locale, string $content, ?User $author = null, ?string $title = null) { $this->initializeUuid(); $this->product = $product; $this->rating = $rating; $this->locale = $locale; $this->content = $content; $this->author = $author; $this->title = $title; $this->createdAt = new \DateTimeImmutable(); }
    public function getProduct(): Product { return $this->product; }
    public function getAuthor(): ?User { return $this->author; }
    public function getTitle(): ?string { return $this->title; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }
    public function getRating(): int { return $this->rating; }
    public function getLocale(): string { return $this->locale; }
    public function getContent(): string { return $this->content; }
    public function getStatus(): string { return $this->status; }
    public function setStatus(string $status): self { $this->status = $status; return $this; }
}
