<?php

namespace App\Entity;

use App\Entity\Trait\HasUuid;
use App\Repository\FaqTranslationRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: FaqTranslationRepository::class)]
#[ORM\Table(name: 'faq_translation')]
#[ORM\UniqueConstraint(name: 'uniq_faq_translation_locale', columns: ['faq_item_id', 'locale'])]
class FaqTranslation
{
    use HasUuid;

    #[ORM\ManyToOne(targetEntity: FaqItem::class, inversedBy: 'translations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private FaqItem $faqItem;

    #[ORM\Column(length: 2)]
    private string $locale;

    #[ORM\Column(length: 240)]
    private string $question;

    #[ORM\Column(type: 'text')]
    private string $answer;

    public function __construct(string $locale, string $question, string $answer)
    {
        $this->initializeUuid();
        $this->locale = $locale;
        $this->question = $question;
        $this->answer = $answer;
    }

    public function getId(): string { return $this->id; }
    public function copyFrom(self $other): void { [$this->question, $this->answer] = [$other->question, $other->answer]; }
    public function getLocale(): string { return $this->locale; }
    public function getQuestion(): string { return $this->question; }
    public function setQuestion(string $question): self { $this->question = $question; return $this; }
    public function getAnswer(): string { return $this->answer; }
    public function setAnswer(string $answer): self { $this->answer = $answer; return $this; }
    public function setFaqItem(FaqItem $faqItem): self { $this->faqItem = $faqItem; return $this; }
    public function getFaqItem(): FaqItem { return $this->faqItem; }
}
